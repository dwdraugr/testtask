<?php

declare(strict_types=1);

namespace App\Payroll;

use InvalidArgumentException;

/**
 * Raised when the requested month cannot be turned into a period.
 *
 * Deliberately not silent: guessing at "2026-13" would produce a payroll for a
 * month nobody asked about, and the caller would have no way to tell.
 */
final class InvalidPeriodException extends InvalidArgumentException
{
}
