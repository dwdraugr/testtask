<?php

declare(strict_types=1);

namespace App\Record;

use DateTimeImmutable;

/**
 * One git commit, as the source recorded it.
 *
 * Commits never affect pay — they only produce the activity columns — but they
 * carry the same class of noise as tasks: automation accounts, merges, repeated
 * hashes. CommitFilter decides; this only records.
 *
 * The date arrives already normalised to UTC by RecordReader.
 */
final readonly class Commit
{
    public function __construct(
        public string $sha,
        public string $author,
        public string $repo,
        public string $branch,
        public DateTimeImmutable $date,
        public string $message,
    ) {
    }

    /**
     * The UTC calendar day this commit lands on, which is the unit `activeDays`
     * counts.
     */
    public function day(): string
    {
        return $this->date->format('Y-m-d');
    }
}
