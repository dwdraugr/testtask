<?php

declare(strict_types=1);

namespace App\Response;

use function sprintf;

/**
 * How a figure is written down, wherever it is written down.
 *
 * The API, the terminal table, the audit and GROUND_TRUTH.md all print the same
 * numbers, and three of them had grown their own byte-identical copy of these
 * two rules. One copy means a column of money cannot line up in one place and
 * not in another.
 */
final class Amount
{
    /**
     * Always two decimals, even when they are zeros: a column mixing $4,000 and
     * $4,062.50 is harder to scan than one where every decimal point sits in the
     * same place.
     */
    public static function money(float $value): string
    {
        return '$'.number_format($value, 2, '.', ',');
    }

    /**
     * Points drop their decimals when there are none — "5.00" would imply a
     * precision the estimates do not have — but 2.5 has to survive, because half
     * a point is fifty cents.
     */
    public static function points(float $value): string
    {
        if ($value === floor($value)) {
            return sprintf('%d', (int) $value);
        }

        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
