<?php

declare(strict_types=1);

namespace App\Payroll\Exclusion;

/**
 * One record kept out of the calculation.
 *
 * Carries enough to check the decision without opening the source files: what it
 * was, who it belonged to as the source spelled it, the value that triggered the
 * exclusion, and what it would have been worth. A misspelling in the roster is
 * only visible if the assignee is quoted exactly as written.
 */
final readonly class ExcludedRecord
{
    public function __construct(
        public string $id,
        public string $reason,
        public ?string $subject,
        public string $detail,
        public float $points = 0.0,
    ) {
    }
}
