<?php

declare(strict_types=1);

namespace App\Tests\Payroll;

use App\Payroll\Exclusion\TaskExclusionReason;
use App\Payroll\PayrollCalculator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Rule 4: a task with no estimate is paid the median estimate of tasks of its
 * type.
 *
 * Every median below is worked out by hand from the records in the test.
 */
#[CoversClass(PayrollCalculator::class)]
final class MedianEstimateTest extends TestCase
{
    public function testAMissingEstimateTakesTheMedianOfAnOddPopulation(): void
    {
        // Bug estimates: 1, 3, 8 → median 3. The unestimated Bug is paid 3.
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withTask('PAY-1', 'Иван Петров', 1.0, type: 'Bug')
            ->withTask('PAY-2', 'Иван Петров', 3.0, type: 'Bug')
            ->withTask('PAY-3', 'Иван Петров', 8.0, type: 'Bug')
            ->withTask('PAY-4', 'Иван Петров', null, type: 'Bug')
            ->calculate();

        // 1 + 3 + 8 + 3 = 15 points.
        self::assertSame(15.0, $result->developers[0]->points);
        self::assertSame(375.0, $result->developers[0]->piece);
    }

    public function testAnEvenPopulationTakesTheMeanOfTheTwoMiddleValues(): void
    {
        // Task estimates: 2, 3, 5, 8 → median (3 + 5) / 2 = 4.
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withTask('PAY-1', 'Иван Петров', 2.0)
            ->withTask('PAY-2', 'Иван Петров', 3.0)
            ->withTask('PAY-3', 'Иван Петров', 5.0)
            ->withTask('PAY-4', 'Иван Петров', 8.0)
            ->withTask('PAY-5', 'Иван Петров', null)
            ->calculate();

        // 2 + 3 + 5 + 8 + 4 = 22 points.
        self::assertSame(22.0, $result->developers[0]->points);
    }

    /**
     * The case where rounding the median would quietly cost somebody money.
     */
    public function testAFractionalMedianIsPaidWithoutRounding(): void
    {
        // Bug estimates: 2, 3 → median 2.5, which is $62.50.
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withTask('PAY-1', 'Иван Петров', 2.0, type: 'Bug')
            ->withTask('PAY-2', 'Иван Петров', 3.0, type: 'Bug')
            ->withTask('PAY-3', 'Иван Петров', null, type: 'Bug')
            ->calculate();

        // 2 + 3 + 2.5 = 7.5 points → $187.50.
        self::assertSame(7.5, $result->developers[0]->points);
        self::assertSame(187.5, $result->developers[0]->piece);
    }

    public function testTheMedianIsTakenPerTypeNotAcrossTheWholeDataset(): void
    {
        // Bug: 10, 10, 10 → 10. Task: 1, 1, 1 → 1. The unestimated Task must
        // take 1, not the 10 that a dataset-wide median would give it.
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withTask('PAY-1', 'Иван Петров', 10.0, type: 'Bug')
            ->withTask('PAY-2', 'Иван Петров', 10.0, type: 'Bug')
            ->withTask('PAY-3', 'Иван Петров', 10.0, type: 'Bug')
            ->withTask('PAY-4', 'Иван Петров', 1.0)
            ->withTask('PAY-5', 'Иван Петров', 1.0)
            ->withTask('PAY-6', 'Иван Петров', 1.0)
            ->withTask('PAY-7', 'Иван Петров', null)
            ->calculate();

        // 30 + 3 + 1 = 34 points.
        self::assertSame(34.0, $result->developers[0]->points);
    }

    /**
     * The assignment says the median is taken over "all estimated tasks", not
     * over the paid ones — so a task that will not be paid still contributes its
     * estimate.
     */
    public function testUnpaidTasksStillContributeTheirEstimatesToTheMedian(): void
    {
        // Estimates 1, 3, 8 come from a Rejected task, one outside the period,
        // and one paid task. Median 3.
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withTask('PAY-1', 'Иван Петров', 1.0, status: 'Rejected')
            ->withTask('PAY-2', 'Иван Петров', 3.0, resolvedAt: '2026-06-15T12:00:00Z')
            ->withTask('PAY-3', 'Иван Петров', 8.0)
            ->withTask('PAY-4', 'Иван Петров', null)
            ->calculate();

        // Only PAY-3 (8) and PAY-4 (imputed 3) are paid: 11 points.
        self::assertSame(11.0, $result->developers[0]->points);
    }

    public function testZeroAndNegativeEstimatesAreTreatedAsMissing(): void
    {
        // Usable estimates: 4, 6 → median 5. Both defective tasks take 5.
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withTask('PAY-1', 'Иван Петров', 4.0)
            ->withTask('PAY-2', 'Иван Петров', 6.0)
            ->withTask('PAY-3', 'Иван Петров', 0.0)
            ->withTask('PAY-4', 'Иван Петров', -3.0)
            ->calculate();

        // 4 + 6 + 5 + 5 = 20 points.
        self::assertSame(20.0, $result->developers[0]->points);
        self::assertCount(2, $result->excluded->imputed);
    }

    public function testAnImputedEstimateIsReportedRatherThanSilent(): void
    {
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withTask('PAY-1', 'Иван Петров', 6.0)
            ->withTask('PAY-2', 'Иван Петров', null)
            ->calculate();

        self::assertCount(1, $result->excluded->imputed);
        self::assertSame('PAY-2', $result->excluded->imputed[0]['id']);
        self::assertSame(6.0, $result->excluded->imputed[0]['median']);

        // Imputed means paid, so it must not also appear among the exclusions.
        foreach ($result->excluded->taskGroups as $group) {
            foreach ($group->items as $item) {
                self::assertNotSame('PAY-2', $item->id);
            }
        }
    }

    public function testATypeWithNoEstimateAnywhereIsNotPayable(): void
    {
        // No Chore carries an estimate, so there is nothing to impute from.
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withTask('PAY-1', 'Иван Петров', 5.0)
            ->withTask('PAY-2', 'Иван Петров', null, type: 'Chore')
            ->calculate();

        self::assertSame(5.0, $result->developers[0]->points);

        $group = $result->excluded->taskGroups[0];

        self::assertSame(TaskExclusionReason::NoMedianForType->value, $group->code);
        self::assertSame('PAY-2', $group->items[0]->id);

        // Nothing defensible to claim it would have been worth.
        self::assertSame(0.0, $group->amount);
    }
}
