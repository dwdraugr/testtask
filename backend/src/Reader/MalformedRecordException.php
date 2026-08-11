<?php

declare(strict_types=1);

namespace App\Reader;

use RuntimeException;

/**
 * Raised while hydrating a single source record whose shape does not match what
 * the calculation needs.
 *
 * It never escapes the data source: JsonDataSource catches it and turns the
 * record into a reported exclusion. One malformed row must not deny an entire
 * team its payroll.
 */
final class MalformedRecordException extends RuntimeException
{
}
