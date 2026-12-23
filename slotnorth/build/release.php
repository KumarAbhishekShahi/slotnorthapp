<?php

declare(strict_types=1);

// Makes the ZIP that is uploaded to the server. Run on your own computer: php build/release.php
// It holds slotnorth/ (with vendor/) and slotnorth-public/, and never tests, secrets or stored files.

use SlotNorth\Core\App;
use SlotNorth\Core\Console;

$root = dirname(__DIR__);
require $root . '/bootstrap.php';

$public = dirname($root) . '/public_html';
if (!is_file($root . '/vendor/autoload.php') || !is_file($public . '/index.php')) {
    fwrite(STDERR, "Run \"composer install --no-dev --optimize-autoloader\" first, and keep public_html/ beside slotnorth/.\n");
    exit(1);
}
if ((new Console($root))->run(['lang:check']) !== 0) {
    exit(1);
}

$target = dirname($root) . '/slotnorth-' . App::VERSION . '.zip';
$zip = new ZipArchive();
if ($zip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "Cannot write {$target}\n");
    exit(1);
}
$folder = static function (string $name, int $mode = 0755) use ($zip): void {
    $zip->addEmptyDir($name);
    $zip->setExternalAttributesName($name . '/', ZipArchive::OPSYS_UNIX, (040000 | $mode) << 16);
};
$add = static function (string $from, string $to, array $skip = []) use ($zip, $folder): void {
    $folder($to);
    $files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS),
        static function (SplFileInfo $file) use ($from, $skip): bool {
            $path = substr($file->getPathname(), strlen($from) + 1);

            return !in_array($path, $skip, true) && preg_match('~(^|/)(\.git|\.github|\.DS_Store|Thumbs\.db|error_log)$|\.(log|bak|old|orig|swp)$~', $path) !== 1;
        },
    ), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($files as $file) {
        $name = $to . '/' . str_replace('\\', '/', substr($file->getPathname(), strlen($from) + 1));
        if ($file->isDir()) {
            $folder($name);
        } else {
            $zip->addFile($file->getPathname(), $name);
            $zip->setExternalAttributesName($name, ZipArchive::OPSYS_UNIX, 0100644 << 16);
        }
    }
};
$add($root, 'slotnorth', ['tests', 'storage', 'build', 'config/config.php', '.gitignore', '.env']);
$folder('slotnorth/storage', 0700);
foreach (['logs', 'exports', 'logos', 'cache', 'sessions', 'backups'] as $name) {
    $folder('slotnorth/storage/' . $name, 0700);
}
$add($public, 'slotnorth-public');
$zip->close();

// Look inside before anyone uploads it.
$zip->open($target);
for ($i = 0; $i < $zip->numFiles; $i++) {
    $name = (string) $zip->getNameIndex($i);
    if (preg_match('~^slotnorth/(tests/|config/config\.php$|storage/[^/]+/.|\.env)~', $name) === 1) {
        $zip->close();
        unlink($target);
        fwrite(STDERR, "Refused: {$name} must not be in a release.\n");
        exit(1);
    }
}
echo basename($target), ': ', $zip->numFiles, ' entries, ', round(filesize($target) / 1e6, 1), " MB\nSHA-256 ", hash_file('sha256', $target), "\n";
