<?php

declare(strict_types=1);

// Loaded first by public_html/index.php and cron/cli.php.

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('zend.exception_ignore_args', '1');
date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');
umask(0077);

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'SlotNorth\\')) {
        $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, 10)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

if (is_file(__DIR__ . '/vendor/autoload.php')) {
    require __DIR__ . '/vendor/autoload.php';
}

// Warnings become exceptions, so nothing fails quietly. A leading @ still silences on purpose.
set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
    if ((error_reporting() & $level) === 0) {
        return false;
    }
    // Libraries are tested by their authors on other PHP versions; their notices must not stop a page.
    if (str_starts_with($file, __DIR__ . '/vendor/') || ($level & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0) {
        return true;
    }
    throw new ErrorException($message, 0, $level, $file, $line);
});
