<?php
declare(strict_types=1);

/**
 * Termux phone-code login using MadelineProto's official interactive CLI start().
 * Separate recovery path; does not modify manager.php.
 * Run: php phone-login.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

umask(0077);

$base = __DIR__;
$autoload = $base . '/vendor/autoload.php';
$sessionDir = $base . '/session';
$activePath = $sessionDir . '/telegram.madeline';
$tty = @fopen('/dev/tty', 'r');
if ($tty === false) {
    $tty = STDIN;
}

function prompt(string $label): string {
    global $tty;
    fwrite(STDOUT, $label);
    $line = fgets($tty);
    if ($line === false) {
        throw new RuntimeException('Could not read from Termux terminal.');
    }
    return trim($line);
}

function promptHidden(string $label): string {
    global $tty;
    fwrite(STDOUT, $label);
    $isTty = function_exists('stream_isatty') && @stream_isatty($tty);
    if ($isTty) {
        @shell_exec('stty -echo');
    }
    try {
        $line = fgets($tty);
    } finally {
        if ($isTty) {
            @shell_exec('stty echo');
            fwrite(STDOUT, PHP_EOL);
        }
    }
    if ($line === false) {
        throw new RuntimeException('Could not read hidden input from Termux terminal.');
    }
    return trim($line);
}

function secureTree(string $path): void {
    if (!is_dir($path)) {
        return;
    }
    @chmod($path, 0700);
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($it as $item) {
        @chmod($item->getPathname(), $item->isDir() ? 0700 : 0600);
    }
}

if (!is_file($autoload)) {
    fwrite(STDERR, "Dependencies missing. Run: bash install.sh\n");
    exit(1);
}

require $autoload;

if (!is_dir($sessionDir) && !mkdir($sessionDir, 0700, true) && !is_dir($sessionDir)) {
    throw new RuntimeException('Could not create session directory.');
}

if (is_dir($activePath) && count(array_diff(scandir($activePath) ?: [], ['.', '..'])) > 0) {
    fwrite(STDERR, "An active session folder already exists. This script will not overwrite it.\n");
    fwrite(STDERR, "Use manager.php to manage or back up the existing session first.\n");
    exit(1);
}

$apiId = prompt('API ID: ');
$apiHash = promptHidden('API Hash (hidden): ');

if (!ctype_digit($apiId) || $apiHash === '') {
    fwrite(STDERR, "Invalid API ID or API Hash.\n");
    exit(1);
}

$candidate = $sessionDir . '/telegram.madeline.phone-' . bin2hex(random_bytes(5));
$settings = new danog\MadelineProto\Settings;
$settings->getAppInfo()->setApiId((int) $apiId)->setApiHash($apiHash);

$api = null;

try {
    fwrite(STDOUT, "\nStarting MadelineProto's interactive CLI login.\n");
    fwrite(STDOUT, "Choose user login, then enter your phone number, Telegram code, and 2FA password if requested.\n\n");

    $api = new danog\MadelineProto\API($candidate, $settings);
    $api->start();

    $self = $api->getSelf();
    if (!is_array($self) || empty($self['id']) || !empty($self['bot'])) {
        throw new RuntimeException('Telegram did not confirm an authorized personal user session.');
    }

    unset($api);
    $api = null;

    if (!is_dir($candidate)) {
        throw new RuntimeException('MadelineProto did not create the expected session folder.');
    }

    if (is_dir($activePath)) {
        $previous = $sessionDir . '/telegram.madeline.previous-' . date('Ymd-His');
        if (!rename($activePath, $previous)) {
            throw new RuntimeException('Could not preserve the previous session folder.');
        }
    }

    if (!rename($candidate, $activePath)) {
        throw new RuntimeException('Could not activate the new session folder.');
    }

    secureTree($activePath);
    fwrite(STDOUT, "\n[OK] Phone login verified. Session saved locally.\n");
    fwrite(STDOUT, "Next: php transfer.php (only after confirming the login).\n");
} catch (Throwable $e) {
    fwrite(STDERR, "\n[ERROR] Login was not confirmed: " . $e->getMessage() . "\n");
    if ($api !== null) {
        unset($api);
    }
    fwrite(STDERR, "Candidate session was kept at: " . basename($candidate) . "\n");
    fwrite(STDERR, "Do not delete it until checking whether a MadelineProto worker is still running.\n");
    exit(1);
}
