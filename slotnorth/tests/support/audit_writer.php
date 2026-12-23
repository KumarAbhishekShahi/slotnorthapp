<?php

declare(strict_types=1);

// Writes audit rows from a separate process: some alone, some inside a transaction that stays open a moment.

namespace SlotNorth\Tests;

require dirname(__DIR__, 2) . '/bootstrap.php';
require __DIR__ . '/Harness.php';
require __DIR__ . '/Fixtures.php';

$app = app();
for ($i = 0; $i < 15; $i++) {
    if ($i % 2 === 0) {
        $app->audit()->write('system', 'test.alone');
        continue;
    }
    $app->db()->transaction(static function () use ($app): void {
        // Reading first fixes this transaction's snapshot before it waits for the lock.
        $app->db()->value('SELECT COUNT(*) FROM audit_log');
        $app->audit()->write('system', 'test.first');
        usleep(2000);
        $app->audit()->write('system', 'test.second');
    });
}
