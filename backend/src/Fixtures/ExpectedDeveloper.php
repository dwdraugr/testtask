<?php

declare(strict_types=1);

namespace App\Fixtures;

/**
 * What one developer's row should say, derived from the catalogue rather than
 * from running the calculator.
 */
final readonly class ExpectedDeveloper
{
    public function __construct(
        public string $name,
        public int $tasks,
        public float $points,
        public float $piece,
        public float $fixed,
        public float $total,
        public int $activeDays,
        public int $commits,
    ) {
    }
}
