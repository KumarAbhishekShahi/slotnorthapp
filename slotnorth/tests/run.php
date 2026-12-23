<?php

declare(strict_types=1);

// Test runner without dependencies.
//
//   php tests/run.php              every test
//   php tests/run.php T-19         tests whose ID starts with T-19
//
// Database tests need an empty database whose name ends in _test. It is wiped on every run.
//   TEST_DB_HOST, TEST_DB_NAME, TEST_DB_USER, TEST_DB_PASSWORD
//
// Tests against a real web server need its address, for example https://localhost
//   TEST_BASE_URL, and TEST_INSECURE=1 to accept a self-signed certificate

require dirname(__DIR__) . '/bootstrap.php';
require __DIR__ . '/support/Harness.php';
require __DIR__ . '/support/Fixtures.php';

use SlotNorth\Tests\Harness;

foreach (glob(__DIR__ . '/*Test.php') ?: [] as $file) {
    require $file;
}

exit(Harness::run($argv[1] ?? ''));
