<?php
declare(strict_types=1);

/**
 * Create a password-encrypted JSON backup of the local MadelineProto session.
 * CLI only. The session is never uploaded or transmitted.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}
umask(0077);

$sessionDir = __DIR__ . '/session/telegram.madeline';
$downloads = rtrim((string) getenv('HOME'), '/') . '/storage/downloads';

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

try {
    if (!extension_loaded('openssl') || !class_exists(PharData::class)) {
        throw new RuntimeException('PHP OpenSSL and PharData extensions are required.');
    }
    if (!is_dir($sessionDir) || count(array_diff(scandir($sessionDir) ?: [], ['.','..'])) === 0) {
        throw new RuntimeException('No local session found. Log in first with php manager.php.');
    }
    if (!is_dir($downloads) || !is_writable($downloads)) {
        throw new RuntimeException('Downloads is unavailable. Run termux-setup-storage and allow access.');
    }

    $name = askLine('Backup filename (without extension): ');
    if (!preg_match('/^[A-Za-z0-9_-]{1,48}$/', $name)) {
        throw new RuntimeException('Use 1-48 English letters, numbers, _ or -.');
    }
    $output = $downloads . '/' . $name . '.json';
    if (file_exists($output)) {
        throw new RuntimeException('That filename already exists; choose another name.');
    }

    $password = askSecret('Backup password (minimum 14 characters): ');
    $repeat = askSecret('Repeat backup password: ');
    if (strlen($password) < 14 || !hash_equals($password, $repeat)) {
        throw new RuntimeException('Password is too short or the passwords do not match.');
    }

    $tmpBase = sys_get_temp_dir() . '/madeline-backup-' . bin2hex(random_bytes(8));
    $tar = $tmpBase . '.tar';
    $gz = $tar . '.gz';
    try {
        $phar = new PharData($tar);
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sessionDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($it as $file) {
            if (!$file->isFile() || $file->isLink()) { continue; }
            $relative = substr($file->getPathname(), strlen($sessionDir) + 1);
            $phar->addFile($file->getPathname(), 'telegram.madeline/' . str_replace(DIRECTORY_SEPARATOR, '/', $relative));
        }
        unset($phar);
        (new PharData($tar))->compress(Phar::GZ);
        $plain = file_get_contents($gz);
        if ($plain === false || $plain === '') {
            throw new RuntimeException('Could not read the temporary archive.');
        }

        $iterations = 310000;
        $salt = random_bytes(16);
        $nonce = random_bytes(12);
        $key = hash_pbkdf2('sha256', $password, $salt, $iterations, 32, true);
        $tag = '';
        $ciphertext = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, 'MadelineTermuxJSONv1', 16);
        if ($ciphertext === false || strlen($tag) !== 16) {
            throw new RuntimeException('AES-256-GCM encryption failed.');
        }

        $document = [
            'format' => 'MadelineTermuxBackup',
            'version' => 1,
            'created_utc' => gmdate('c'),
            'archive' => 'tar.gz',
            'encryption' => 'AES-256-GCM',
            'kdf' => 'PBKDF2-HMAC-SHA256',
            'iterations' => $iterations,
            'salt' => base64_encode($salt),
            'nonce' => base64_encode($nonce),
            'tag' => base64_encode($tag),
            'ciphertext' => base64_encode($ciphertext),
        ];
        $json = json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
        if (file_put_contents($output, $json, LOCK_EX) !== strlen($json)) {
            @unlink($output);
            throw new RuntimeException('Could not write the complete JSON backup.');
        }
        @chmod($output, 0600);
        fwrite(STDOUT, "\n[OK] Encrypted JSON backup created: {$output}\n");
        fwrite(STDOUT, "[SECURITY] The JSON contains an encrypted session archive. Keep its password separately.\n");
        fwrite(STDOUT, "[SECURITY] Transfer it only through a private, trusted channel; never commit it to GitHub.\n");
        fwrite(STDOUT, "[NOTE] This is a backup container, not a raw .madeline session file. Restore it on your own cPanel host using restore-cpanel.php.\n");
    } finally {
        foreach ([$tar, $gz] as $tmp) { if (is_file($tmp)) { @unlink($tmp); } }
    }
} catch (Throwable $e) {
    fwrite(STDERR, "[ERROR] " . $e->getMessage() . PHP_EOL);
    exit(1);
}
