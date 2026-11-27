<?php
declare(strict_types=1);

/**
 * Safe local environment checker.
 * It does not request Telegram login codes/passwords and does not read
 * or transmit session contents.
 */

function line(string $label, bool $ok, string $detail = ''): void
{
    echo ($ok ? "[OK] " : "[CHECK] ") . $label;
    if ($detail !== '') {
        echo " — " . $detail;
    }
    echo PHP_EOL;
}

echo "Madeline-Termux environment checker\n";
echo "===================================\n";

$phpOk = version_compare(PHP_VERSION, '8.2.0', '>=');
line('PHP version', $phpOk, PHP_VERSION . ($phpOk ? '' : ' (MadelineProto 8 needs PHP 8.2+)'));

$extensions = ['json', 'openssl', 'mbstring', 'xml', 'fileinfo', 'gmp', 'curl', 'sockets'];
foreach ($extensions as $extension) {
    line('PHP extension: ' . $extension, extension_loaded($extension),
        extension_loaded($extension) ? 'loaded' : 'not loaded');
}

$autoload = __DIR__ . '/vendor/autoload.php';
$autoloadOk = is_file($autoload);
line('Composer autoload', $autoloadOk, $autoloadOk ? 'found' : 'run ./install.sh');

if ($autoloadOk) {
    require_once $autoload;
    line('MadelineProto class', class_exists('danog\\MadelineProto\\API'),
        class_exists('danog\\MadelineProto\\API') ? 'available' : 'package not loaded');
}

$sessionDir = __DIR__ . '/session';
if (!is_dir($sessionDir)) {
    @mkdir($sessionDir, 0700, true);
}
$dirOk = is_dir($sessionDir) && is_readable($sessionDir) && is_writable($sessionDir);
line('Local session directory', $dirOk, $sessionDir);

if (DIRECTORY_SEPARATOR !== '\\') {
    @chmod($sessionDir, 0700);
}

echo PHP_EOL;
echo "Security: this checker never opens, parses, uploads, or prints session contents.\n";
echo "Do not commit session files or secrets to GitHub.\n";
