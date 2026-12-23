<?php

declare(strict_types=1);

// Opens a page, waits for a shared moment, posts to it and prints the status. Arguments: address, when to go

namespace SlotNorth\Tests;

require dirname(__DIR__, 2) . '/bootstrap.php';
require __DIR__ . '/Harness.php';
require __DIR__ . '/Fixtures.php';

$browser = new Browser();
$browser->get(str_replace('/accept', '', $argv[1]));
time_sleep_until((float) $argv[2]);
echo $browser->post($argv[1])->status;
