<?php
declare(strict_types=1);

/**
 * Local-only session manager for MadelineProto on Termux.
 * Never uploads session data. New backups use the OpenSSL Salted__ AES-256-CBC format with PBKDF2.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}
umask(0077);

$base = __DIR__;
$sessionDir = $base . '/session';
$sessionPath = $sessionDir . '/telegram.madeline';
$autoload = $base . '/vendor/autoload.php';
// Prefer the controlling terminal instead of STDIN: MadelineProto workers may
// consume/close the inherited STDIN stream after an API operation.
$terminalInput = @fopen('/dev/tty', 'r');
if ($terminalInput === false) { $terminalInput = STDIN; }

function say(string $s): void { fwrite(STDOUT, $s . PHP_EOL); }
function ask(string $s): string {
    global $terminalInput;
    fwrite(STDOUT, $s);
    $v = fgets($terminalInput);
    if ($v === false) {
        throw new RuntimeException('Cannot read from the Termux terminal. Run php manager.php directly in the Termux app.');
    }
    return trim($v);
}
function askHidden(string $s): string {
    global $terminalInput;
    fwrite(STDOUT, $s);
    $tty = function_exists('stream_isatty') && @stream_isatty($terminalInput);
    if ($tty) { @shell_exec('stty -echo'); }
    try { $v = fgets($terminalInput); }
    finally {
        if ($tty) { @shell_exec('stty echo'); fwrite(STDOUT, PHP_EOL); }
    }
    return trim($v === false ? '' : $v);
}
function pauseMenu(): void {
    ask("Press Enter to return to the main menu...");
}
function requireApi(string $autoload): void {
    if (!is_file($autoload)) { throw new RuntimeException('Dependencies missing. Run ./install.sh'); }
    require_once $autoload;
    if (!class_exists(\danog\MadelineProto\API::class)) {
        throw new RuntimeException('MadelineProto class not found. Run ./install.sh');
    }
}
function securePermissions(string $path): void {
    if (is_dir($path)) { @chmod($path, 0700); }
    if (is_file($path)) { @chmod($path, 0600); }
    foreach (glob($path . '/*') ?: [] as $item) {
        if (is_dir($item)) { securePermissions($item); }
        elseif (is_file($item)) { @chmod($item, 0600); }
    }
}
function sessionExists(string $path): bool {
    return is_dir($path) && count(array_diff(scandir($path) ?: [], ['.','..'])) > 0;
}
function createCandidateSessionPath(string $sessionDir): string {
    return $sessionDir . '/telegram.madeline.pending-' . bin2hex(random_bytes(5));
}
function removeDirectoryTree(string $path): void {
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
function activateCandidateSession(string $candidate, string $target, string $sessionDir): void {
    if (!is_dir($candidate)) { throw new RuntimeException('New session directory was not created.'); }
    securePermissions($candidate);
    $previous = null;
    if (is_dir($target)) {
        $previous = $sessionDir . '/telegram.madeline.previous-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3));
        if (!@rename($target, $previous)) {
            throw new RuntimeException('Could not preserve the previous session. Check file permissions; no session was replaced.');
        }
    }
    if (!@rename($candidate, $target)) {
        if ($previous !== null && is_dir($previous)) { @rename($previous, $target); }
        throw new RuntimeException('Could not activate the new session. The previous session was restored.');
    }
    @chmod($target, 0700);
    say('[OK] New session is now active locally.');
    if ($previous !== null) {
        say('[SECURITY] Previous local session was preserved in: ' . basename($previous));
        say('It remains an authorized Telegram device until you log it out from Telegram > Settings > Devices.');
    }
}
function copySessionDirectory(string $source, string $destination): void {
    if (!is_dir($source) || file_exists($destination)) {
        throw new RuntimeException('Source session is missing or destination already exists.');
    }
    if (!mkdir($destination, 0700, true)) {
        throw new RuntimeException('Could not create export directory.');
    }
    try {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $item) {
            $relative = substr($item->getPathname(), strlen($source) + 1);
            $target = $destination . DIRECTORY_SEPARATOR . $relative;
            if ($item->isDir()) {
                if (!is_dir($target) && !mkdir($target, 0700, true)) {
                    throw new RuntimeException('Could not create a session subdirectory.');
                }
            } elseif ($item->isFile()) {
                if (!copy($item->getPathname(), $target)) {
                    throw new RuntimeException('Could not copy a session file.');
                }
                @chmod($target, 0600);
            }
        }
        securePermissions($destination);
    } catch (Throwable $e) {
        removeDirectoryTree($destination);
        throw $e;
    }
}


function createPremiumZip(string $sourceDir, string $outputFile): void {
    if (!class_exists(PharData::class)) {
        throw new RuntimeException('PHP PharData is unavailable; ZIP export cannot be created.');
    }
    if (!is_dir($sourceDir) || file_exists($outputFile)) {
        throw new RuntimeException('Source session is missing or the ZIP filename already exists.');
    }

    $sessionFolder = 'telegram.madeline.pending-' . bin2hex(random_bytes(5));
    $archive = null;
    try {
        $archive = new PharData($outputFile, 0, null, Phar::ZIP);
        $archive->addEmptyDir('premium');
        $archive->addEmptyDir('premium/' . $sessionFolder);

        $exportInfo = [
            'format' => 'premium-session-zip',
            'created_at' => date(DATE_ATOM),
            'source' => 'Madeline-Termux option 8',
            'session_directory' => $sessionFolder,
            'contains_active_session_authorization' => true,
            'note' => 'Login credentials and proxy secrets are intentionally not included in this metadata.'
        ];
        $archive->addFromString(
            'premium/login_request.json',
            json_encode($exportInfo, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL
        );
        $archive->addFromString('premium/login_status.txt', "exported
");
        $archive->addFromString('premium/waiter_spawn.log', "ZIP export created by Madeline-Termux option 8 at " . date(DATE_ATOM) . PHP_EOL);
        $archive->addFromString('premium/waiter.pid', "0
");
        $archive->addFromString('premium/login_debug.log', "Session files copied from the local authorized session directory. No login request was started by this export." . PHP_EOL);

        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourceDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $item) {
            $relative = substr($item->getPathname(), strlen($sourceDir) + 1);
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', $relative);
            $entry = 'premium/' . $sessionFolder . '/' . $relative;
            if ($item->isDir()) {
                $archive->addEmptyDir($entry);
            } elseif ($item->isFile()) {
                $archive->addFile($item->getPathname(), $entry);
            }
        }
        unset($archive);
        if (!is_file($outputFile) || filesize($outputFile) === 0) {
            throw new RuntimeException('ZIP archive was not written correctly.');
        }
        @chmod($outputFile, 0600);
    } catch (Throwable $e) {
        unset($archive);
        if (is_file($outputFile)) { @unlink($outputFile); }
        throw $e;
    }
}

function makeApi(string $sessionPath): \danog\MadelineProto\API {
    return new \danog\MadelineProto\API($sessionPath);
}

function parseMtProxyLink(string $link): array {
    $parts = parse_url(trim($link));
    if (!is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https'
        || !in_array(strtolower($parts['host'] ?? ''), ['t.me', 'telegram.me'], true)
        || ($parts['path'] ?? '') !== '/proxy') {
        throw new RuntimeException('Paste a Telegram MTProxy link in the form https://t.me/proxy?server=HOST&port=PORT&secret=SECRET');
    }
    parse_str($parts['query'] ?? '', $q);
    $host = (string) ($q['server'] ?? '');
    $port = filter_var($q['port'] ?? null, FILTER_VALIDATE_INT);
    $secret = (string) ($q['secret'] ?? '');
    if ($host === '' || strlen($host) > 253
        || !preg_match('/^(?=.{1,253}$)[A-Za-z0-9.-]+$/', $host)
        || !$port || $port < 1 || $port > 65535 || $secret === '') {
        throw new RuntimeException('The proxy link is missing a valid server, port, or secret.');
    }
    \danog\MadelineProto\Stream\MTProtoTransport\ObfuscatedStream::decodeSecret($secret);
    return ['address' => $host, 'port' => $port, 'secret' => $secret];
}
function applyMtProxy(string $sessionPath, ?array $proxy): void {
    $api = makeApi($sessionPath);
    $connection = new \danog\MadelineProto\Settings\Connection();
    if ($proxy === null) {
        $connection->clearProxies();
    } else {
        $connection->addProxy(\danog\MadelineProto\Stream\MTProtoTransport\ObfuscatedStream::class, $proxy);
    }
    $api->updateSettings($connection);
    unset($api);
}

/**
 * OpenSSL enc-compatible key material:
 * PBKDF2-HMAC-SHA256, 200,000 iterations, 8-byte salt,
 * AES-256-CBC (32-byte key + 16-byte IV).
 * The serialized file is: "Salted__" + salt + raw ciphertext.
 */
function deriveOpenSslKeyIv(string $password, string $salt): array {
    $material = hash_pbkdf2('sha256', $password, $salt, 200000, 48, true);
    return [substr($material, 0, 32), substr($material, 32, 16)];
}
function encryptedBackup(string $sourceDir, string $outputFile, string $password): void {
    if (!extension_loaded('openssl')) { throw new RuntimeException('PHP OpenSSL extension is required.'); }
    if (!class_exists(PharData::class)) { throw new RuntimeException('PHP PharData is unavailable.'); }
    $tmp = sys_get_temp_dir() . '/mp-' . bin2hex(random_bytes(8));
    $tar = $tmp . '.tar';
    $gz = $tmp . '.tar.gz';
    try {
        $phar = new PharData($tar);
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourceDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($it as $file) {
            if (!$file->isFile()) { continue; }
            $relative = substr($file->getPathname(), strlen($sourceDir) + 1);
            $phar->addFile($file->getPathname(), 'telegram.madeline/' . $relative);
        }
        unset($phar);
        (new PharData($tar))->compress(Phar::GZ);
        $plain = file_get_contents($gz);
        if ($plain === false) { throw new RuntimeException('Could not read temporary archive.'); }

        $salt = random_bytes(8);
        [$key, $iv] = deriveOpenSslKeyIv($password, $salt);
        $cipher = openssl_encrypt($plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) { throw new RuntimeException('OpenSSL AES-256-CBC encryption failed.'); }

        // Exact OpenSSL "enc" salted envelope, recognized by Salted__ readers.
        $payload = "Salted__" . $salt . $cipher;
        $written = file_put_contents($outputFile, $payload);
        if ($written === false || $written !== strlen($payload)) {
            if (is_file($outputFile)) { @unlink($outputFile); }
            throw new RuntimeException('Could not write the complete backup file. Check Downloads permission and free space.');
        }
        @chmod($outputFile, 0600);
    } finally {
        foreach ([$tar, $gz] as $f) { if (is_file($f)) { @unlink($f); } }
    }
}
function restoreBackup(string $backupFile, string $targetDir, string $password): void {
    $payload = file_get_contents($backupFile);
    if ($payload === false || strlen($payload) < 32) {
        throw new RuntimeException('Unsupported or damaged backup file.');
    }

    // New backups use the OpenSSL enc-compatible Salted__ AES-256-CBC format.
    if (substr($payload, 0, 8) === "Salted__") {
        $salt = substr($payload, 8, 8);
        $cipher = substr($payload, 16);
        [$key, $iv] = deriveOpenSslKeyIv($password, $salt);
        $plain = openssl_decrypt($cipher, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    } elseif (substr($payload, 0, 4) === 'MTB1' && strlen($payload) >= 48) {
        // Backward compatibility with backups created by earlier manager versions.
        $salt = substr($payload, 4, 16);
        $iv = substr($payload, 20, 12);
        $tag = substr($payload, 32, 16);
        $cipher = substr($payload, 48);
        $legacyKey = hash_pbkdf2('sha256', $password, $salt, 310000, 32, true);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', $legacyKey, OPENSSL_RAW_DATA, $iv, $tag, 'MadelineTermuxBackupV1');
    } else {
        throw new RuntimeException('Unsupported backup format. Expected an OpenSSL Salted__ file.');
    }
    if ($plain === false) { throw new RuntimeException('Wrong password or backup integrity/decryption check failed.'); }

    $tmpGz = sys_get_temp_dir() . '/mp-restore-' . bin2hex(random_bytes(8)) . '.tar.gz';
    $tmpTar = substr($tmpGz, 0, -3);
    try {
        $written = file_put_contents($tmpGz, $plain, LOCK_EX);
        unset($plain);
        if ($written === false) { throw new RuntimeException('Could not write temporary restore archive.'); }
        (new PharData($tmpGz))->decompress();
        $archive = new PharData($tmpTar);
        foreach (new RecursiveIteratorIterator($archive) as $entry) {
            $name = str_replace('\\\\', '/', $entry->getPathName());
            if (strpos($name, 'telegram.madeline/') === false && !str_ends_with($name, 'telegram.madeline')) {
                throw new RuntimeException('Unexpected archive entry; restore aborted.');
            }
        }
        if (file_exists($targetDir)) { throw new RuntimeException('A session already exists. Move it aside or remove it first.'); }
        $archive->extractTo(dirname($targetDir), null, false);
        if (!is_dir($targetDir)) { throw new RuntimeException('Archive did not contain the expected session folder.'); }
        securePermissions($targetDir);
    } finally {
        foreach ([$tmpGz, $tmpTar] as $f) { if (is_file($f)) { @unlink($f); } }
    }
}

try {
    requireApi($autoload);
    if (!is_dir($sessionDir)) { mkdir($sessionDir, 0700, true); }
    @chmod($sessionDir, 0700);

    while (true) {
        echo "\n========== Madeline-Termux ==========" . PHP_EOL;
        echo "1) Login with QR code" . PHP_EOL;
        echo "2) Login with phone number + code" . PHP_EOL;
        echo "3) Logout current session and remove local session" . PHP_EOL;
        echo "4) Create password-protected session backup" . PHP_EOL;
        echo "5) Restore encrypted session backup" . PHP_EOL;
        echo "6) Set MTProto proxy for current session" . PHP_EOL;
        echo "7) Disable proxy and use Termux network directly" . PHP_EOL;
        echo "8) Save session as premium-compatible ZIP archive" . PHP_EOL;
        echo "0) Exit" . PHP_EOL;
        $choice = ask("Select (0-8): ");
        if ($choice === '') {
            say("No selection received. Please enter a menu number from 0 to 8.");
            continue;
        }

        if ($choice === '0') { break; }

        if ($choice === '1') {
            if (sessionExists($sessionPath)) {
                $replace = ask("A session already exists. Create a new login and keep the old local session as backup? (y/n): ");
                if (strtolower($replace) !== 'y') { say("Cancelled. Existing session was not changed."); pauseMenu(); continue; }
            }
            $apiId = ask("API ID: ");
            $apiHash = askHidden("API Hash (hidden): ");
            if (!ctype_digit($apiId) || $apiHash === '') { say("Invalid API ID/API Hash."); continue; }
            $settings = new \danog\MadelineProto\Settings;
            $settings->getAppInfo()->setApiId((int) $apiId)->setApiHash($apiHash);
            $candidatePath = createCandidateSessionPath($sessionDir);
            $api = new \danog\MadelineProto\API($candidatePath, $settings);
            say("QR login flow starting. Scan from Telegram > Settings > Devices > Link Desktop Device.");
            $api->start();
            $self = $api->getSelf();
            if (empty($self['id'])) { throw new RuntimeException('Login could not be verified.'); }
            unset($api);
            activateCandidateSession($candidatePath, $sessionPath, $sessionDir);
            say("[OK] QR login verified; session saved locally.");
            pauseMenu();
            continue;
        }

        if ($choice === '2') {
            if (sessionExists($sessionPath)) {
                $replace = ask("A session already exists. Create a new login and keep the old local session as backup? (y/n): ");
                if (strtolower($replace) !== 'y') { say("Cancelled. Existing session was not changed."); pauseMenu(); continue; }
            }
            $apiId = ask("API ID: ");
            $apiHash = askHidden("API Hash (hidden): ");
            $phone = ask("Phone number with country code (e.g. +98...): ");
            if (!ctype_digit($apiId) || $apiHash === '' || !preg_match('/^\+[1-9][0-9]{5,14}$/', $phone)) {
                say("Invalid API ID, API Hash, or phone format.");
                pauseMenu();
                continue;
            }

            $settings = new \danog\MadelineProto\Settings;
            $settings->getAppInfo()->setApiId((int) $apiId)->setApiHash($apiHash);
            $api = null;
            $candidatePath = createCandidateSessionPath($sessionDir);
            try {
                $api = new \danog\MadelineProto\API($candidatePath, $settings);
                $sentCode = $api->phoneLogin($phone);
                if (!is_array($sentCode) || empty($sentCode['phone_code_hash'])) {
                    throw new RuntimeException('Telegram did not return a valid login-code request.');
                }

                $code = askHidden("Enter the Telegram login code: ");
                if ($code === '') { throw new RuntimeException('The login code cannot be empty.'); }

                $loginResult = null;
                try {
                    $loginResult = $api->completePhoneLogin($code);
                } catch (\danog\MadelineProto\RPCErrorException $e) {
                    if (!str_contains(strtoupper($e->getMessage()), 'SESSION_PASSWORD_NEEDED')) {
                        throw $e;
                    }
                    $loginResult = ['_' => 'account.password'];
                }

                // Some MadelineProto versions return account.password instead
                // of throwing SESSION_PASSWORD_NEEDED.
                $resultType = is_array($loginResult) ? (string) ($loginResult['_'] ?? '') : '';
                if ($resultType === 'account.password') {
                    $password = askHidden("Two-step verification password: ");
                    if ($password === '') { throw new RuntimeException('The two-step verification password cannot be empty.'); }
                    $loginResult = $api->complete2faLogin($password);
                    $resultType = is_array($loginResult) ? (string) ($loginResult['_'] ?? '') : '';
                }

                if ($resultType === 'account.needSignup') {
                    throw new RuntimeException('This number is not registered as a Telegram account.');
                }

                $self = $api->getSelf();
                if (!is_array($self) || empty($self['id'])) {
                    throw new RuntimeException('Telegram did not confirm an authorized user session. No success was reported.');
                }

                unset($api);
                $api = null;
                activateCandidateSession($candidatePath, $sessionPath, $sessionDir);
                say("[OK] Phone login verified; session saved locally.");
            } catch (\Throwable $e) {
                say("[ERROR] Phone login failed: " . $e->getMessage());
                say("No successful login was confirmed. The previous session, if any, was kept.");
                if ($api !== null) { unset($api); $api = null; }
                removeDirectoryTree($candidatePath);
            } finally {
                if ($api !== null) { unset($api); }
            }
            pauseMenu();
            continue;
        }

        if ($choice === '3') {
            if (!sessionExists($sessionPath)) { say("No local session found."); continue; }
            $confirm = ask("Log out this Telegram session and delete its local files? (y = yes, any other key = cancel): ");
            if (strtolower($confirm) !== 'y') {
                say("Cancelled. The session was not deleted.");
                pauseMenu();
                continue;
            }
            $api = makeApi($sessionPath);
            try { $api->logout(); } catch (Throwable $e) {
                say("Telegram logout reported: " . $e->getMessage());
                say("Local files were kept for safety. Check Telegram > Settings > Devices.");
                pauseMenu();
                continue;
            }
            unset($api);
            if (is_dir($sessionPath)) {
                $it = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($sessionPath, FilesystemIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::CHILD_FIRST
                );
                foreach ($it as $item) {
                    $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
                }
                @rmdir($sessionPath);
            }
            say("[OK] Logged out and removed local session files.");
            pauseMenu();
            continue;
        }

        if ($choice === '4') {
            if (!sessionExists($sessionPath)) { say("No local session found to back up."); continue; }
            $storage = getenv('HOME') . '/storage/downloads';
            if (!is_dir($storage) || !is_writable($storage)) {
                say("Downloads is not accessible. Run termux-setup-storage and allow access, then retry.");
                continue;
            }
            $name = ask("Backup filename (without extension): ");
            if (!preg_match('/^[A-Za-z0-9_-]{1,48}$/', $name)) { say("Use 1-48 English letters, numbers, _ or -."); continue; }
            $p1 = askHidden("Choose backup password (12+ characters): ");
            $p2 = askHidden("Repeat backup password: ");
            if (strlen($p1) < 12 || !hash_equals($p1, $p2)) { say("Password too short or passwords do not match."); continue; }
            $out = $storage . '/' . $name . '.enc';
            if (file_exists($out)) { say("That filename already exists; choose another name."); continue; }
            encryptedBackup($sessionPath, $out, $p1);
            say("[OK] OpenSSL Salted__ AES-256-CBC encrypted backup created: " . $out);
            say("Keep the password separately. Never send the backup or password to anyone.");
            continue;
        }

        if ($choice === '5') {
            $storage = getenv('HOME') . '/storage/downloads';
            $file = ask("Backup filename in Downloads (e.g. my-session.enc): ");
            if (!preg_match('/^[A-Za-z0-9_-]{1,48}\\.enc$/', $file)) { say("Invalid filename."); continue; }
            $backup = $storage . '/' . $file;
            if (!is_file($backup)) { say("Backup file not found."); continue; }
            if (sessionExists($sessionPath)) { say("A session already exists. Do not overwrite it; use option 3 only if you intend to log out that session."); continue; }
            $password = askHidden("Backup password: ");
            restoreBackup($backup, $sessionPath, $password);
            say("[OK] Session backup decrypted and restored locally.");
            say("Open Telegram > Settings > Devices to review active devices.");
            continue;
        }



        if ($choice === '8') {
            if (!sessionExists($sessionPath)) { say("No local session found to export."); continue; }
            $storage = getenv('HOME') . '/storage/downloads';
            if (!is_dir($storage) || !is_writable($storage)) {
                say("Downloads is not accessible. Run termux-setup-storage and allow access, then retry.");
                continue;
            }
            say("[WARNING] The ZIP contains your active Telegram session authorization files.");
            say("Anyone who obtains the ZIP may be able to access the Telegram account.");
            say("API hash, phone number, proxy password, and proxy secret are not added to the metadata.");
            $confirm = ask("Continue only for your own account and a private destination? (y/n): ");
            if (strtolower($confirm) !== 'y') { say("Cancelled."); pauseMenu(); continue; }
            $name = ask("ZIP filename (without extension): ");
            if (!preg_match('/^[A-Za-z0-9_-]{1,48}$/', $name)) { say("Use 1-48 English letters, numbers, _ or -."); continue; }
            $out = $storage . '/' . $name . '.zip';
            if (file_exists($out)) { say("That filename already exists; choose another name."); continue; }
            createPremiumZip($sessionPath, $out);
            say("[OK] ZIP archive created: " . $out);
            say("Archive structure: premium/ with login metadata and telegram.madeline.pending-XXXXXXXXXX/ session files.");
            say("Keep the ZIP private. Do not upload it to public storage or share it with anyone.");
            pauseMenu();
            continue;
        }

        if ($choice === '6') {
            if (!sessionExists($sessionPath)) { say("No local session found. Log in first."); continue; }
            $link = ask("Paste MTProxy link: ");
            $proxy = parseMtProxyLink($link);
            applyMtProxy($sessionPath, $proxy);
            say("[OK] MTProxy settings saved to the local MadelineProto session.");
            say("New Telegram connections will use the proxy. Restart this manager if the connection was already open.");
            say("Telegram may show the proxy server's approximate location, or still show Unknown.");
            pauseMenu();
            continue;
        }

        if ($choice === '7') {
            if (!sessionExists($sessionPath)) { say("No local session found."); continue; }
            $confirm = ask("Disable proxy and use the direct Termux connection? Enter 1 to confirm, 0 to cancel: ");
            if ($confirm !== '1') {
                say("Cancelled. Proxy settings were not changed.");
                pauseMenu();
                continue;
            }
            applyMtProxy($sessionPath, null);
            say("[OK] Proxy list cleared. New connections will use the normal Termux network.");
            pauseMenu();
            continue;
        }

        say("Unknown option.");
    }
} catch (Throwable $e) {
    fwrite(STDERR, "[ERROR] " . $e->getMessage() . PHP_EOL);
    exit(1);
}
