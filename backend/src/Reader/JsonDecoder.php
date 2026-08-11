<?php

declare(strict_types=1);

namespace App\Reader;

use function is_array;

use const JSON_THROW_ON_ERROR;

use JsonException;

use function sprintf;

/**
 * The only place in the project allowed to call json_decode.
 *
 * Everything downstream of here works with checked types, which is what keeps
 * `mixed` from spreading through the calculation. phpstan.neon enforces the
 * restriction rather than leaving it to discipline.
 */
final class JsonDecoder
{
    /**
     * Reads a JSON file expected to hold a list of objects.
     *
     * @return list<array<array-key, mixed>>
     *
     * @throws SourceFileException when the file cannot be read or is not a list of objects
     */
    public function decodeRecords(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new SourceFileException(sprintf('Data file "%s" is missing or unreadable.', $path));
        }

        $contents = file_get_contents($path);

        if (false === $contents) {
            throw new SourceFileException(sprintf('Data file "%s" could not be read.', $path));
        }

        try {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new SourceFileException(sprintf('Data file "%s" is not valid JSON: %s', $path, $e->getMessage()), previous: $e);
        }

        if (!is_array($decoded) || !array_is_list($decoded)) {
            throw new SourceFileException(sprintf('Data file "%s" must contain a JSON array at the top level.', $path));
        }

        $records = [];

        foreach ($decoded as $index => $record) {
            if (!is_array($record)) {
                throw new SourceFileException(sprintf('Data file "%s" holds a non-object at position %d.', $path, $index));
            }

            $records[] = $record;
        }

        return $records;
    }
}
