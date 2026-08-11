<?php

declare(strict_types=1);

namespace App\Record;

use App\Reader\SourceObservations;

/**
 * Everything the calculation reads, hydrated and checked.
 *
 * Malformed records travel alongside the usable ones instead of being discarded
 * at the boundary: they are part of the answer to "what did we not count, and
 * why", which is the report the reviewer reads first.
 *
 * The observations travel with them for the same reason one step earlier: they
 * are the answer to "did we even read this file the way its author meant it".
 */
final readonly class Dataset
{
    /**
     * @param list<Developer>       $developers
     * @param list<Task>            $tasks
     * @param list<Commit>          $commits
     * @param list<MalformedRecord> $malformed
     */
    public function __construct(
        public array $developers,
        public array $tasks,
        public array $commits,
        public array $malformed,
        public SourceObservations $observations,
    ) {
    }
}
