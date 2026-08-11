<?php

declare(strict_types=1);

namespace App\Audit;

/**
 * One observation about the dataset as a whole.
 *
 * Distinct from an exclusion: an exclusion says "this record did not count",
 * a finding says "this file may not mean what we think it means". The second
 * question has to be answered before the first one is worth reading.
 */
final readonly class Finding
{
    /**
     * @param list<string> $details concrete evidence — field names, counts, samples
     */
    public function __construct(
        public FindingLevel $level,
        public string $code,
        public string $message,
        public array $details = [],
    ) {
    }

    public static function info(string $code, string $message, string ...$details): self
    {
        return new self(FindingLevel::Info, $code, $message, array_values($details));
    }

    public static function warning(string $code, string $message, string ...$details): self
    {
        return new self(FindingLevel::Warning, $code, $message, array_values($details));
    }

    public static function error(string $code, string $message, string ...$details): self
    {
        return new self(FindingLevel::Error, $code, $message, array_values($details));
    }
}
