<?php

declare(strict_types=1);

namespace App\Reader;

use RuntimeException;

/**
 * Raised when a whole source file is unusable — missing, unreadable, or not a
 * JSON array.
 *
 * Unlike MalformedRecordException this is not recoverable: a payroll computed
 * from a file that failed to load would silently under-report every developer,
 * which is precisely the class of error this project exists to prevent.
 */
final class SourceFileException extends RuntimeException
{
}
