<?php

declare(strict_types=1);

namespace App\Payroll;

use App\Model\Developer;

/**
 * What the rules concluded about one commit.
 */
final readonly class CommitDecision
{
    private function __construct(
        public ?CommitExclusionReason $reason,
        public ?Developer $developer,
        public ?string $day,
    ) {
    }

    public static function excluded(CommitExclusionReason $reason): self
    {
        return new self($reason, null, null);
    }

    public static function counted(Developer $developer, string $day): self
    {
        return new self(null, $developer, $day);
    }

    public function isCounted(): bool
    {
        return null === $this->reason;
    }
}
