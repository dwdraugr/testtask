<?php

declare(strict_types=1);

namespace App\Fixtures;

/**
 * What the generator intends a planted record to become once the calculation
 * has seen it.
 *
 * This is the generator's own claim, written from the catalogue rather than read
 * back from the calculator. Agreement between the two is evidence; agreement
 * with itself would be nothing at all.
 */
enum Outcome: string
{
    /** Counted towards somebody's pay or activity. */
    case Counted = 'counted';

    /** Kept out of the calculation and reported under a reason code. */
    case Excluded = 'excluded';

    /** Rejected during hydration, before any rule applied. */
    case Malformed = 'malformed';
}
