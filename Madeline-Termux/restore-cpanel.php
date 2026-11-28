<?php
declare(strict_types=1);

/**
 * CLI-only restore of a Madeline-Termux encrypted JSON backup.
 * Run on the user's own cPanel account via SSH/Terminal, never through a web request.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only. Do not expose this script through the web.\n");
}
umask(0077);

function askLine(string $label): string {
    fwrite(STDOUT, $label);
    $v = fgets(STDIN);
    return trim($v === false ? '' : $v);
}
function askSecret(string $label): string {
    fwrite(STDOUT, $label);
    $tty = function_exists('stream_isatty') && @stream_isatty(STDIN);
    if ($tty) { @shell_exec('stty -echo'); }
    try { $v = fgets(STDIN); }
    finally {
        if ($tty) { @shell_exec('stty echo'); fwrite(STDOUT, PHP_EOL); }
    }
    return trim($v === false ? '' : $v);
}
function decodeB64(array $doc, string $key): string {
    if (!isset($doc[$key]) || !is_string($doc[$key])) {
        throw new RuntimeException("Backup field '{$key}' is missing.");
    }
    $v = base64_decode($doc[$key], true);
    if ($v === false) { throw new RuntimeException("Backup field '{$key}' is not valid Base64."); }
    return $v;
}
function removeTree(string $path): void {
    if (!is_dir($path)) { return; }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($path);
}

try {
    if (!extension_loaded('openssl') || !class_exists(PharData::class)) {
        throw new RuntimeException('PHP OpenSSL and PharData extensions are required.');
    }

    $backupPath = askLine('Absolute path to the uploaded .json backup: ');
    if ($backupPath === '' || !is_file($backupPath) || !is_readable($backupPath)) {
        throw new RuntimeException('Backup file not found or not readable.');
    }
    $json = file_get_contents($backupPath);
    $doc = json_decode((string) $json, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($doc) || ($doc['format'] ?? '') !== 'MadelineTermuxBackup'
        || ($doc['version'] ?? null) !== 1 || ($doc['encryption'] ?? '') !== 'AES-256-GCM'
        || ($doc['kdf'] ?? '') !== 'PBKDF2-HMAC-SHA256' || ($doc['archive'] ?? '') !== 'tar.gz') {
        throw new RuntimeException('Unsupported backup format.');
    }
    $iterations = filter_var($doc['iterations'] ?? null, FILTER_VALIDATE_INT);
    if (!$iterations || $iterations < 100000 || $iterations > 1000000) {
        throw new RuntimeException('Invalid KDF parameters.');
    }

    $password = askSecret('Backup password: ');
    $salt = decodeB64($doc, 'salt');
    $nonce = decodeB64($doc, 'nonce');
    $tag = decodeB64($doc, 'tag');
    $ciphertext = decodeB64($doc, 'ciphertext');
    if (strlen($salt) !== 16 || strlen($nonce) !== 12 || strlen($tag) !== 16 || $ciphertext === '') {
        throw new RuntimeException('Backup cryptographic fields have invalid lengths.');
    }
    $key = hash_pbkdf2('sha256', $password, $salt, $iterations, 32, true);
    $plain = openssl_decrypt($ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, 'MadelineTermuxJSONv1');
    if ($plain === false) { throw new RuntimeException('Wrong password or backup integrity check failed.'); }

    $target = askLine('Absolute destination session path (e.g. /home/USER/private/telegram.madeline): ');
    if ($target === '' || $target[0] !== '/' || str_contains($target, "\0")) {
        throw new RuntimeException('Destination must be an absolute filesystem path.');
    }
    $parent = dirname($target);
    if (!is_dir($parent) || !is_writable($parent)) {
        throw new RuntimeException('Destination parent directory must exist and be writable.');
    }
    if (file_exists($target)) {
        throw new RuntimeException('Destination already exists. Restore to a new path; do not overwrite an active session.');
    }

    $tmpBase = sys_get_temp_dir() . '/madeline-restore-' . bin2hex(random_bytes(8));
    $gz = $tmpBase . '.tar.gz';
    $tar = $tmpBase . '.tar';
    $extractDir = $tmpBase . '-extract';
    try {
        if (file_put_contents($gz, $plain, LOCK_EX) !== strlen($plain)) {
            throw new RuntimeException('Could not write temporary archive.');
        }
        unset($plain);
        (new PharData($gz))->decompress();
        $archive = new PharData($tar);

        // Validate every member before extraction: only telegram.madeline/ is allowed.
        $prefix = 'phar://' . $tar . '/';
        foreach (new RecursiveIteratorIterator($archive) as $entry) {
            $full = $entry->getPathName();
            if (!str_starts_with($full, $prefix)) {
                throw new RuntimeException('Unexpected archive entry; restore aborted.');
            }
            $relative = substr($full, strlen($prefix));
            $parts = explode('/', str_replace('\\', '/', $relative));
            if ($relative === '' || $relative[0] === '/' || in_array('..', $parts, true)
                || ($parts[0] ?? '') !== 'telegram.madeline' || $entry->isLink()) {
                throw new RuntimeException('Unsafe archive path or link detected; restore aborted.');
            }
        }

        if (!mkdir($extractDir, 0700, true)) {
            throw new RuntimeException('Could not create temporary extraction directory.');
        }
        $archive->extractTo($extractDir, null, false);
        $restored = $extractDir . '/telegram.madeline';
        if (!is_dir($restored) || count(array_diff(scandir($restored) ?: [], ['.','..'])) === 0) {
            throw new RuntimeException('Archive does not contain a valid session directory.');
        }

        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($restored, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        @chmod($restored, 0700);
        foreach ($it as $item) {
            if ($item->isLink()) { throw new RuntimeException('Symbolic links are not allowed in a session backup.'); }
            @chmod($item->getPathname(), $item->isDir() ? 0700 : 0600);
        }
        if (!@rename($restored, $target)) {
            throw new RuntimeException('Could not move restored session into the destination path.');
        }
        @chmod($target, 0700);
        fwrite(STDOUT, "\n[OK] Session directory restored to: {$target}\n");
        fwrite(STDOUT, "[NEXT] Configure your own MadelineProto bot to use this exact session path.\n");
        fwrite(STDOUT, "[IMPORTANT] Use a compatible MadelineProto version and keep the directory private.\n");
        fwrite(STDOUT, "[SECURITY] Delete the uploaded JSON backup from public_html after restoration.\n");
    } finally {
        foreach ([$gz, $tar] as $tmp) { if (is_file($tmp)) { @unlink($tmp); } }
        removeTree($extractDir);
    }
} catch (Throwable $e) {
    fwrite(STDERR, "[ERROR] " . $e->getMessage() . PHP_EOL);
    exit(1);
}
