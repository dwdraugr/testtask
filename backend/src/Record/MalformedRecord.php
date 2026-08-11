<?php

declare(strict_types=1);

namespace App\Record;

/**
 * A source record that could not be hydrated.
 *
 * Kept as data rather than raised as an error so that a single broken row is
 * reported alongside every other exclusion instead of failing the whole
 * request.
 */
final readonly class MalformedRecord
{
    public function __construct(
        public RecordSource $source,
        public string $id,
        public string $detail,
    ) {
    }
}
