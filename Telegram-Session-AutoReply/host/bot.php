<?php
declare(strict_types=1);

/**
 * Private Telegram auto-reply account.
 * Run only from CLI. This is a user account session, not a BotFather bot.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

$autoload = __DIR__ . '/vendor/autoload.php';
$configFile = __DIR__ . '/config.php';

if (!is_file($autoload)) {
    fwrite(STDERR, "Dependencies missing. Run: composer install\n");
    exit(1);
}
if (!is_file($configFile)) {
    fwrite(STDERR, "config.php missing. Copy config.php.example and configure it.\n");
    exit(1);
}

require_once $autoload;

$config = require $configFile;
$apiId = (int) ($config['api_id'] ?? 0);
$apiHash = (string) ($config['api_hash'] ?? '');
$sessionPath = (string) ($config['session_path'] ?? '');
$cooldown = max(0, (int) ($config['cooldown_seconds'] ?? 86400));
$replyText = (string) ($config['reply_text'] ?? 'سلام، خوبید؟ بفرمایید');

if ($apiId <= 0 || $apiHash === '' || $sessionPath === '') {
    fwrite(STDERR, "Set TG_API_ID, TG_API_HASH and TG_SESSION_PATH in config.php/environment.\n");
    exit(1);
}
if ($sessionPath[0] !== '/' || !is_dir($sessionPath) || !is_readable($sessionPath)) {
    fwrite(STDERR, "Session path must be an existing absolute private directory.\n");
    exit(1);
}

use danog\MadelineProto\Settings;
use danog\MadelineProto\SimpleEventHandler;
use danog\MadelineProto\EventHandler\Attributes\Handler;
use danog\MadelineProto\EventHandler\Message;
use danog\MadelineProto\EventHandler\SimpleFilter\Incoming;
use danog\MadelineProto\EventHandler\SimpleFilter\PrivateMessage;

final class AutoReplyHandler extends SimpleEventHandler
{
    /** @var array<string, int> Last reply timestamp per private chat. */
    private array $lastReplyAt = [];

    public function __sleep(): array
    {
        return ['lastReplyAt'];
    }

    #[Handler]
    public function replyToPrivateMessage(Incoming&PrivateMessage $message): void
    {
        global $config;

        $chatKey = (string) $message->chatId;
        $now = time();
        $cooldown = max(0, (int) ($config['cooldown_seconds'] ?? 86400));
        $last = $this->lastReplyAt[$chatKey] ?? 0;

        // Avoid repeatedly sending the greeting in an active conversation.
        if ($cooldown > 0 && ($now - $last) < $cooldown) {
            return;
        }

        // Save before sending so reconnects do not cause duplicate replies.
        $this->lastReplyAt[$chatKey] = $now;
        $message->reply((string) ($config['reply_text'] ?? 'سلام، خوبید؟ بفرمایید'));
    }
}

$settings = new Settings;
$settings->getAppInfo()
    ->setApiId($apiId)
    ->setApiHash($apiHash);

@chmod($sessionPath, 0700);

fwrite(STDOUT, "Starting Telegram private-message auto-reply. Press Ctrl+C to stop.\n");
AutoReplyHandler::startAndLoop($sessionPath, $settings);
