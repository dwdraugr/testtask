<?php

declare(strict_types=1);

namespace App\Reader;

use function count;
use function in_array;

/**
 * What the reader noticed while hydrating, beyond the records themselves.
 *
 * Hydration makes small accommodations — reading `story_points` as the estimate,
 * treating a garbled number as absent — and each one is defensible on its own.
 * Together, unrecorded, they are how a payroll comes out quietly wrong. So every
 * accommodation leaves a trace here, and DatasetAudit turns the traces into
 * something a person can read before trusting the figures.
 *
 * Mutable by design: one instance accumulates across a whole file.
 */
final class ReadObservations
{
    /** @var array<string, array<string, int>> canonical field => actual name => records */
    private array $aliasUsage = [];

    /** @var list<array{field: string, names: list<string>, record: string}> */
    private array $ambiguities = [];

    /** @var list<array{field: string, detail: string, record: string}> */
    private array $coercions = [];

    /** @var array<string, array{count: int, samples: list<string>}> */
    private array $unrecognised = [];

    public function aliasResolved(string $canonical, string $actualName): void
    {
        $this->aliasUsage[$canonical][$actualName] ??= 0;
        ++$this->aliasUsage[$canonical][$actualName];
    }

    /**
     * @param list<string> $names
     */
    public function ambiguousField(string $canonical, array $names, string $record): void
    {
        $this->ambiguities[] = ['field' => $canonical, 'names' => $names, 'record' => $record];
    }

    /**
     * A value the reader chose to soften rather than reject — the estimate that
     * was not a number, say. Never silent: withholding pay and inventing a
     * figure are both wrong, so the third option is to say what happened.
     */
    public function coerced(string $canonical, string $detail, string $record): void
    {
        $this->coercions[] = ['field' => $canonical, 'detail' => $detail, 'record' => $record];
    }

    /**
     * A key present in the source that no field of ours consumes.
     *
     * This is the signal that matters most on unfamiliar data: a file carrying
     * `effort` where we expect `estimate` produces no error anywhere else, only
     * a payroll with the piece rate quietly zeroed.
     */
    public function unrecognisedField(string $name, string $sample): void
    {
        $entry = $this->unrecognised[$name] ?? ['count' => 0, 'samples' => []];

        ++$entry['count'];

        if (count($entry['samples']) < 3 && !in_array($sample, $entry['samples'], true)) {
            $entry['samples'][] = $sample;
        }

        $this->unrecognised[$name] = $entry;
    }

    /**
     * @return array<string, array<string, int>>
     */
    public function aliasUsage(): array
    {
        return $this->aliasUsage;
    }

    /**
     * Fields that resolved under a name other than the canonical one. These are
     * the accommodations worth announcing.
     *
     * @return array<string, array<string, int>>
     */
    public function nonCanonicalUsage(): array
    {
        $result = [];

        foreach ($this->aliasUsage as $canonical => $names) {
            $others = array_diff_key($names, [$canonical => 0]);

            if ([] !== $others) {
                $result[$canonical] = $others;
            }
        }

        return $result;
    }

    /**
     * @return list<array{field: string, names: list<string>, record: string}>
     */
    public function ambiguities(): array
    {
        return $this->ambiguities;
    }

    /**
     * @return list<array{field: string, detail: string, record: string}>
     */
    public function coercions(): array
    {
        return $this->coercions;
    }

    /**
     * @return array<string, array{count: int, samples: list<string>}>
     */
    public function unrecognisedFields(): array
    {
        return $this->unrecognised;
    }
}
