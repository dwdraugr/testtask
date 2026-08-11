<?php

declare(strict_types=1);

namespace App\Audit;

use function count;

/**
 * Multibyte-safe edit distance, used only to suggest near-misses.
 *
 * PHP's levenshtein() counts bytes, so "Пётр" and "Петр" come out four edits
 * apart instead of one, and a Latin `a` swapped into a Cyrillic login — the
 * classic copy-paste defect this is meant to catch — scores as a completely
 * different string. Comparing characters is the whole point here.
 */
final class StringDistance
{
    /**
     * Returns the number of single-character edits between two strings, giving
     * up once the count exceeds $limit so that comparing every unmatched name
     * against every roster entry stays cheap.
     */
    public static function within(string $a, string $b, int $limit): ?int
    {
        $left = mb_str_split($a);
        $right = mb_str_split($b);

        if (abs(count($left) - count($right)) > $limit) {
            return null;
        }

        $distance = self::compute($left, $right);

        return $distance <= $limit ? $distance : null;
    }

    /**
     * @param list<string> $left
     * @param list<string> $right
     */
    private static function compute(array $left, array $right): int
    {
        $previous = range(0, count($right));

        foreach ($left as $i => $leftChar) {
            $current = [$i + 1];

            foreach ($right as $j => $rightChar) {
                $current[] = min(
                    $previous[$j + 1] + 1,
                    $current[$j] + 1,
                    $previous[$j] + ($leftChar === $rightChar ? 0 : 1),
                );
            }

            $previous = $current;
        }

        return $previous[count($right)];
    }
}
