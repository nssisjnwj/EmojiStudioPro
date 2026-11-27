<?php
declare(strict_types=1);

/**
 * Local-only Telegram login using MadelineProto.
 * Session data is kept inside Termux's private app storage.
 * Never upload this directory or share the generated session file.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run this script only from Termux CLI.\n");
}

umask(0077);

$autoload = __DIR__ . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "Dependencies missing. Run ./install.sh first.\n");
    exit(1);
}
require_once $autoload;

if (!class_exists(\danog\MadelineProto\API::class)) {
    fwrite(STDERR, "MadelineProto is not installed correctly. Run ./install.sh again.\n");
    exit(1);
}

$sessionDir = __DIR__ . '/session';
if (!is_dir($sessionDir) && !mkdir($sessionDir, 0700, true) && !is_dir($sessionDir)) {
    fwrite(STDERR, "Cannot create private session directory.\n");
    exit(1);
}
@chmod($sessionDir, 0700);

function prompt(string $label): string
{
    fwrite(STDOUT, $label);
    $value = fgets(STDIN);
    return trim($value === false ? '' : $value);
}

function promptHidden(string $label): string
{
    fwrite(STDOUT, $label);
    $canHide = function_exists('shell_exec') && DIRECTORY_SEPARATOR === '/'
        && function_exists('stream_isatty') && @stream_isatty(STDIN);

    if ($canHide) {
        @shell_exec('stty -echo');
    }
    try {
        $value = fgets(STDIN);
    } finally {
        if ($canHide) {
            @shell_exec('stty echo');
            fwrite(STDOUT, PHP_EOL);
        }
    }
    return trim($value === false ? '' : $value);
}

echo "Madeline-Termux — secure local login\n";
echo "Session will stay in Termux private storage; it will not be uploaded or exported.\n\n";

$apiIdInput = prompt('API ID: ');
$apiHash = promptHidden('API Hash (input hidden): ');

if ($apiIdInput === '' || !ctype_digit($apiIdInput) || $apiHash === '') {
    fwrite(STDERR, "API ID or API Hash is invalid/empty.\n");
    exit(1);
}

$sessionPath = $sessionDir . '/telegram.madeline';

try {
    $settings = new \danog\MadelineProto\Settings;
    $settings->getAppInfo()
        ->setApiId((int) $apiIdInput)
        ->setApiHash($apiHash);

    $MadelineProto = new \danog\MadelineProto\API($sessionPath, $settings);

    echo "\nStarting Telegram authorization. Follow MadelineProto's prompts below.\n";
    echo "Enter your own phone number and the code sent by Telegram.\n\n";

    $MadelineProto->start();

    // Confirm authorization without displaying private session contents.
    $self = $MadelineProto->getSelf();
    if (!is_array($self) || empty($self['id'])) {
        throw new RuntimeException('Telegram authorization could not be verified.');
    }

    @chmod($sessionPath, 0600);
    foreach (glob($sessionPath . '*') ?: [] as $generatedFile) {
        if (is_file($generatedFile)) {
            @chmod($generatedFile, 0600);
        }
    }

    echo "\n[OK] Telegram login verified.\n";
    echo "[OK] Local session saved in: " . $sessionPath . "\n";
    echo "[SECURITY] The session was not copied to Downloads or sent to GitHub.\n";
    echo "[SECURITY] Do not share the session file; it can grant access to your account.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "\n[ERROR] Login did not complete: " . $e->getMessage() . "\n");
    fwrite(STDERR, "No session export was performed. Check your connection and try again.\n");
    exit(1);
}
