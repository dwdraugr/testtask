<?php

declare(strict_types=1);

namespace App\Fixtures;

/**
 * One task in the generated dataset, together with what it is supposed to
 * become.
 *
 * Every record carries its expectation, so GROUND_TRUTH.md is assembled from
 * intent rather than from running the calculator over the data and writing down
 * whatever came out. A ground truth derived from the implementation would agree
 * with any implementation, including a broken one.
 */
final readonly class PlantedTask
{
    /**
     * @param array<string, mixed> $record      the raw JSON record
     * @param string|null          $reason      exclusion reason code, when excluded
     * @param float|null           $points      points it should contribute, when counted;
     *                                          null means "imputed from the type median",
     *                                          resolved once the whole dataset exists
     * @param string|null          $owner       tracker name of the developer it should pay
     * @param string|null          $warning     warning code it should also raise
     * @param string               $expectation why, in one line, for the reader of GROUND_TRUTH.md
     */
    public function __construct(
        public string $defectId,
        public string $key,
        public array $record,
        public Outcome $outcome,
        public ?string $reason = null,
        public ?float $points = null,
        public ?string $owner = null,
        public bool $imputed = false,
        public ?string $warning = null,
        public string $expectation = '',
        public ?string $observedId = null,
    ) {
    }

    /**
     * How the record will be named in the report.
     *
     * Usually the key, but a record with no key at all cannot be named by one —
     * it surfaces as "(unidentified)", and the catalogue has to say so rather
     * than pretend the exclusion will be labelled with a key the file does not
     * contain.
     */
    public function reportedAs(): string
    {
        return $this->observedId ?? $this->key;
    }
}
