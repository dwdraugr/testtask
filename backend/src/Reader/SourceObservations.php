<?php

declare(strict_types=1);

namespace App\Reader;

use App\Record\RecordSource;

/**
 * What the reader noticed in each of the three files.
 *
 * Kept apart per file because the questions differ: an unrecognised key in
 * devs.json says something about the roster, the same key in commits.json says
 * something about the git export, and merging them would blur which file needs
 * attention.
 */
final readonly class SourceObservations
{
    public function __construct(
        public ReadObservations $developers,
        public ReadObservations $tasks,
        public ReadObservations $commits,
    ) {
    }

    public function for(RecordSource $source): ReadObservations
    {
        return match ($source) {
            RecordSource::Developers => $this->developers,
            RecordSource::Tasks => $this->tasks,
            RecordSource::Commits => $this->commits,
        };
    }
}
