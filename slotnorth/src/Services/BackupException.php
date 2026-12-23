<?php

declare(strict_types=1);

namespace SlotNorth\Services;

use RuntimeException;

/** Its message is safe to show: it never holds data from the backup. */
final class BackupException extends RuntimeException
{
}
