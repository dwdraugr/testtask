<?php

declare(strict_types=1);

namespace App\Tests\Payroll;

use App\Payroll\Exclusion\TaskExclusionReason;
use App\Payroll\InvalidPeriodException;
use App\Payroll\Period;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Rule 2 and the period: July 2026, the 1st to the 31st inclusive.
 *
 * These are the records that cost money if the boundary is off by an instant,
 * which is why the period is a half-open interval and every timestamp is
 * normalised to UTC before it is compared.
 */
#[CoversClass(Period::class)]
final class PeriodBoundaryTest extends TestCase
{
    public function testTheFirstInstantOfTheMonthIsInside(): void
    {
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withTask('PAY-1', 'Иван Петров', 3.0, resolvedAt: '2026-07-01T00:00:00Z', inProgressAt: '2026-06-20T09:00:00Z')
            ->calculate();

        self::assertSame(1, $result->developers[0]->tasks);
        self::assertSame(75.0, $result->developers[0]->piece);
    }

    public function testTheLastSecondOfTheMonthIsInside(): void
    {
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withTask('PAY-1', 'Иван Петров', 3.0, resolvedAt: '2026-07-31T23:59:59Z')
            ->calculate();

        self::assertSame(1, $result->developers[0]->tasks);
    }

    public function testTheFirstInstantOfTheNextMonthIsOutside(): void
    {
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withTask('PAY-1', 'Иван Петров', 3.0, resolvedAt: '2026-08-01T00:00:00Z')
            ->calculate();

        self::assertSame(0, $result->developers[0]->tasks);
        self::assertSame(TaskExclusionReason::ResolvedOutsidePeriod->value, $result->excluded->taskGroups[0]->code);
    }

    public function testTheSecondBeforeTheMonthStartsIsOutside(): void
    {
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withTask('PAY-1', 'Иван Петров', 3.0, resolvedAt: '2026-06-30T23:59:59Z', inProgressAt: '2026-06-01T09:00:00Z')
            ->calculate();

        self::assertSame(0, $result->developers[0]->tasks);
    }

    /**
     * Written as August in the tracker's timezone, but 22:30 on 31 July in UTC.
     * Reading the date as written would refuse a payment that is owed.
     */
    public function testAnOffsetThatPullsATaskIntoTheMonthCounts(): void
    {
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withTask('PAY-1', 'Иван Петров', 8.0, resolvedAt: '2026-08-01T01:30:00+03:00')
            ->calculate();

        self::assertSame(1, $result->developers[0]->tasks);
        self::assertSame(200.0, $result->developers[0]->piece);
    }

    /**
     * And the mirror image: written as July, but 02:00 on 1 August in UTC.
     */
    public function testAnOffsetThatPushesATaskOutOfTheMonthDoesNotCount(): void
    {
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withTask('PAY-1', 'Иван Петров', 8.0, resolvedAt: '2026-07-31T21:00:00-05:00')
            ->calculate();

        self::assertSame(0, $result->developers[0]->tasks);
    }

    public function testAClosedTaskWithNoResolutionDateIsNotPaid(): void
    {
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withTask('PAY-1', 'Иван Петров', 5.0, resolvedAt: null)
            ->calculate();

        self::assertSame(0, $result->developers[0]->tasks);
        self::assertSame(TaskExclusionReason::ResolvedAtMissing->value, $result->excluded->taskGroups[0]->code);
    }

    public function testRejectedAndDuplicateAreNeverPaid(): void
    {
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withTask('PAY-1', 'Иван Петров', 5.0, status: 'Rejected')
            ->withTask('PAY-2', 'Иван Петров', 5.0, status: 'Duplicate')
            ->calculate();

        self::assertSame(0, $result->developers[0]->tasks);
        self::assertSame(TaskExclusionReason::StatusRejectedOrDuplicate->value, $result->excluded->taskGroups[0]->code);
        self::assertCount(2, $result->excluded->taskGroups[0]->items);
    }

    public function testClosedIsPayableAndCaseDoesNotMatter(): void
    {
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withTask('PAY-1', 'Иван Петров', 2.0, status: 'Closed')
            ->withTask('PAY-2', 'Иван Петров', 2.0, status: 'done')
            ->withTask('PAY-3', 'Иван Петров', 2.0, status: 'Done ')
            ->calculate();

        self::assertSame(3, $result->developers[0]->tasks);
        self::assertSame(150.0, $result->developers[0]->piece);
    }

    public function testAMonthWithNoClosedTaskStillPaysTheSalary(): void
    {
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withTask('PAY-1', 'Иван Петров', 5.0, resolvedAt: '2026-06-15T12:00:00Z')
            ->calculate();

        self::assertSame(0, $result->totals->tasks);
        self::assertSame(0.0, $result->totals->piece);
        self::assertSame(4000.0, $result->totals->total);
    }

    public function testAMonthOutsideTheDataIsAValidQuestion(): void
    {
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withTask('PAY-1', 'Иван Петров', 5.0)
            ->calculate('2026-09');

        self::assertSame('2026-09', $result->month);
        self::assertSame(0, $result->totals->tasks);
        self::assertSame(4000.0, $result->totals->total);
    }

    public function testAMonthThatDoesNotExistIsRefused(): void
    {
        $this->expectException(InvalidPeriodException::class);

        Period::fromMonth('2026-13');
    }

    public function testTheIntervalIsHalfOpenAndInUtc(): void
    {
        $july = Period::fromMonth('2026-07');

        self::assertSame('2026-07-01T00:00:00+00:00', $july->start->format('c'));
        self::assertSame('2026-08-01T00:00:00+00:00', $july->end->format('c'));
        self::assertSame(31, $july->dayCount());

        self::assertTrue($july->contains(new DateTimeImmutable('2026-07-01T00:00:00Z')));
        self::assertFalse($july->contains(new DateTimeImmutable('2026-08-01T00:00:00Z')));
    }

    public function testFebruaryKnowsHowManyDaysItHas(): void
    {
        // 2028 is a leap year; a hard-coded 30 or 31 would show up here.
        self::assertSame(29, Period::fromMonth('2028-02')->dayCount());
        self::assertSame(28, Period::fromMonth('2026-02')->dayCount());
    }
}
