<?php

declare(strict_types=1);

namespace App\Record;

use DateTimeImmutable;

/**
 * One tracker task, as the source recorded it.
 *
 * Nothing here is judged yet: the status is whatever the tracker wrote, the
 * estimate may be absent or implausible, and the assignee may match nobody.
 * Deciding whether the task is payable belongs to TaskFilter, so that the
 * reasons for rejecting it live in one place and can all be reported.
 *
 * Timestamps arrive already normalised to UTC by RecordReader.
 */
final readonly class Task
{
    public function __construct(
        public string $key,
        public string $project,
        public string $type,
        public string $status,
        public ?float $estimate,
        public ?string $assignee,
        public ?DateTimeImmutable $inProgressAt,
        public ?DateTimeImmutable $resolvedAt,
    ) {
    }

    /**
     * An estimate is usable only if it is a positive number. Zero and negatives
     * are treated as missing rather than as facts: they are data-entry defects,
     * and paying the type's median beats refusing to pay at all.
     */
    public function hasUsableEstimate(): bool
    {
        return null !== $this->estimate && $this->estimate > 0.0;
    }

    /**
     * True when the task claims to have been resolved before it was started.
     * Reported as a warning; the task is still paid.
     */
    public function hasInconsistentDates(): bool
    {
        return null !== $this->inProgressAt
            && null !== $this->resolvedAt
            && $this->resolvedAt < $this->inProgressAt;
    }
}
