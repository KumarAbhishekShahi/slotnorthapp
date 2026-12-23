<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/bootstrap.php';

exit((new SlotNorth\Core\Console(dirname(__DIR__)))->run(array_slice($argv, 1)));
