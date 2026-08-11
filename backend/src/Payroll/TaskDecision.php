<?php

declare(strict_types=1);

namespace App\Payroll;

use App\Model\Developer;

/**
 * What the rules concluded about one task.
 *
 * A decision rather than a side effect: the filter answers, the calculator
 * records. That keeps the rules testable without an accumulator, and makes it
 * structurally impossible for one record to be classified twice — there is
 * exactly one decision per task, and the filter returns at the first rule that
 * matches.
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
     * @param float $withheldPoints what the task would have been worth, so the
     *                              report can say what the exclusion cost; zero
     *                              when no estimate could be resolved at all
     */
    public static function excluded(TaskExclusionReason $reason, float $withheldPoints = 0.0): self
    {
        return new self($reason, null, $withheldPoints, false, null);
    }

    public static function paid(Developer $developer, ResolvedEstimate $estimate, ?string $warning): self
    {
        return new self(null, $developer, $estimate->points, $estimate->imputed, $warning);
    }

    public function isPaid(): bool
    {
        return null === $this->reason;
    }
}
