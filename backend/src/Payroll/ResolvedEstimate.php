<?php

declare(strict_types=1);

namespace App\Payroll;

/**
 * A task's story points, and whether they came from the task or from its type's
 * median.
 *
 * The flag travels with the number so the caller cannot pay an imputed estimate
 * without also being in a position to report it.
 */
final readonly class ResolvedEstimate
{
    public function __construct(
        public float $points,
        public bool $imputed,
    ) {
    }
}
