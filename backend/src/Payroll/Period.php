<?php

declare(strict_types=1);

namespace App\Payroll;

use DateTimeImmutable;
use DateTimeZone;

use function sprintf;

/**
 * The reporting month, as a half-open interval in UTC.
 *
 * Half-open removes the argument entirely. "Is the last second included?" has no
 * answer that survives contact with milliseconds, leap seconds, or a timestamp
 * written with an offset; "is it before the first instant of next month?" has
 * exactly one. The boundary that decides whether somebody is paid should not
 * depend on how many decimal places the tracker exported.
 *
 * Derived from the requested month rather than hard-coded, so the same code path
 * proves that 1 July is inside and 1 August is not.
 */
final readonly class Period
{
    private function __construct(
        public string $month,
        public DateTimeImmutable $start,
        public DateTimeImmutable $end,
    ) {
    }

    /**
     * @throws InvalidPeriodException when the month is not a well-formed YYYY-MM
     */
    public static function fromMonth(string $month): self
    {
        if (1 !== preg_match('/^(\d{4})-(\d{2})$/', trim($month), $matches)) {
            throw new InvalidPeriodException(sprintf('Month must be written as YYYY-MM, got "%s".', $month));
        }

        $year = (int) $matches[1];
        $monthNumber = (int) $matches[2];

        if ($monthNumber < 1 || $monthNumber > 12) {
            throw new InvalidPeriodException(sprintf('There is no month %d.', $monthNumber));
        }

        $utc = new DateTimeZone('UTC');
        $start = new DateTimeImmutable(sprintf('%04d-%02d-01 00:00:00', $year, $monthNumber), $utc);

        return new self($start->format('Y-m'), $start, $start->modify('+1 month'));
    }

    /**
     * Inclusive of the first instant, exclusive of the last.
     */
    public function contains(DateTimeImmutable $moment): bool
    {
        $utc = $moment->setTimezone(new DateTimeZone('UTC'));

        return $utc >= $this->start && $utc < $this->end;
    }

    /**
     * Calendar days in the month, which is the ceiling on anybody's active days.
     */
    public function dayCount(): int
    {
        return (int) $this->start->format('t');
    }
}
