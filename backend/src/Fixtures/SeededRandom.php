<?php

declare(strict_types=1);

namespace App\Fixtures;

use function count;

/**
 * A deterministic pseudo-random source.
 *
 * Deliberately not mt_rand or random_int: the generated dataset is committed, so
 * regenerating it must not produce a diff. Anything seeded from the clock or
 * from PHP's global state would make "did the data change?" unanswerable, and
 * the whole point of GROUND_TRUTH.md is that the expected figures stay pinned to
 * the file they describe.
 *
 * A plain linear congruential generator. The constants are the ANSI C ones and
 * the modulus keeps every intermediate inside a 64-bit integer, so the sequence
 * is identical on any platform PHP runs on.
 */
final class SeededRandom
{
    private const int MULTIPLIER = 1103515245;
    private const int INCREMENT = 12345;
    private const int MODULUS = 2147483648;

    private int $state;

    public function __construct(int $seed)
    {
        $this->state = abs($seed) % self::MODULUS;
    }

    /**
     * Inclusive on both ends.
     */
    public function between(int $min, int $max): int
    {
        if ($min >= $max) {
            return $min;
        }

        return $min + $this->next() % ($max - $min + 1);
    }

    /**
     * @template T
     *
     * @param non-empty-list<T> $items
     *
     * @return T
     */
    public function pick(array $items): mixed
    {
        return $items[$this->between(0, count($items) - 1)];
    }

    /**
     * True with the given probability, expressed in percent.
     */
    public function chance(int $percent): bool
    {
        return $this->between(1, 100) <= $percent;
    }

    private function next(): int
    {
        $this->state = ($this->state * self::MULTIPLIER + self::INCREMENT) % self::MODULUS;

        return $this->state;
    }
}
