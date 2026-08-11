<?php

declare(strict_types=1);

namespace App\Payroll;

use App\Payroll\Exclusion\TaskExclusionReason;
use App\Record\Developer;

/**
 * What the rules concluded about one task.
 *
 * A decision rather than a side effect: the filter answers, the calculator
 * records. One decision per task, returned at the first rule that matches, so a
 * record cannot be classified twice and the group counts stay summable.
 */
final readonly class TaskDecision
{
    private function __construct(
        public ?TaskExclusionReason $reason,
        public ?Developer $developer,
        public float $points,
        public bool $imputed,
        public ?string $warning,
    ) {
    }

    /**
     * @param float $withheldPoints what the task would have been worth; zero when
     *                              no estimate could be resolved at all
     */
    public static function excluded(TaskExclusionReason $reason, float $withheldPoints = 0.0): self
    {
        return new self($reason, null, $withheldPoints, false, null);
    }

    public static function paid(Developer $developer, float $points, bool $imputed, ?string $warning): self
    {
        return new self(null, $developer, $points, $imputed, $warning);
    }
}
