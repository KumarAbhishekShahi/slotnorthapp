<?php

declare(strict_types=1);

namespace SlotNorth\Core;

use RuntimeException;

/** Startup problem. The message names settings only, never their values, so it is safe to log. */
final class ConfigException extends RuntimeException
{
}
