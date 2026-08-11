<?php

declare(strict_types=1);

namespace App\Fixtures;

/**
 * One commit in the generated dataset, together with what it is supposed to
 * become.
 *
 * Commits never affect pay, only the activity columns, but they carry the same
 * classes of noise as tasks and the same risk of a filter that is too eager —
 * which is why several planted commits exist purely to be counted.
 */
final readonly class PlantedCommit
{
    /**
     * @param array<string, mixed> $record the raw JSON record
     * @param string|null          $reason exclusion reason code, when excluded
     * @param string|null          $owner  git login of the developer it should count towards
     * @param string|null          $day    UTC calendar day it should register as, when counted
     */
    public function __construct(
        public string $defectId,
        public string $sha,
        public array $record,
        public Outcome $outcome,
        public ?string $reason = null,
        public ?string $owner = null,
        public ?string $day = null,
        public string $expectation = '',
    ) {
    }
}
