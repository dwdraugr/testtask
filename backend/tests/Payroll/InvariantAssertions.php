<?php

declare(strict_types=1);

namespace App\Tests\Payroll;

use App\Payroll\Exclusion\CommitExclusionReason;
use App\Payroll\Exclusion\TaskExclusionReason;
use App\Payroll\Period;
use App\Record\Dataset;
use App\Record\MalformedRecord;
use App\Record\RecordSource;
use App\Record\Task;
use App\Response\PayrollResult;

use function count;

use PHPUnit\Framework\Assert;

use function sprintf;

/**
 * Properties that must hold for any input at all.
 *
 * The catalogue tests prove the calculator implements the defects I thought of.
 * These prove something the catalogue cannot: that no record ever vanishes
 * quietly, whatever is wrong with it. A defect class nobody anticipated still
 * has to leave every one of its records either paid or reported — and if it does
 * not, conservation fails without anyone having had to predict the defect.
 *
 * Deliberately stated without reference to any particular rule, so that changing
 * a rule does not require changing these.
 */
trait InvariantAssertions
{
    private function assertPayrollHolds(Dataset $dataset, Period $period, PayrollResult $result): void
    {
        $this->assertTasksAreConserved($dataset, $result);
        $this->assertCommitsAreConserved($dataset, $result);
        $this->assertTotalsMatchTheRows($result);
        $this->assertArithmeticHolds($result);
        $this->assertNothingIsNegative($result);
        $this->assertActivityIsBounded($period, $result);
        $this->assertReasonsAreFromTheVocabulary($result);
        $this->assertGroupCountsAreHonest($result);
        $this->assertCompromisesAreSubsetsOfWhatWasPaid($result);
        $this->assertEveryoneOnTheRosterHasARow($dataset, $result);
        $this->assertPeriodExclusionsReallyFallOutside($dataset, $period, $result);
        $this->assertMoneyIsRoundedToCents($result);
    }

    /**
     * The load-bearing one. Every record that entered either counted or was
     * reported; none evaporated.
     */
    private function assertTasksAreConserved(Dataset $dataset, PayrollResult $result): void
    {
        $malformedTasks = count(array_filter(
            $dataset->malformed,
            static fn (MalformedRecord $record): bool => RecordSource::Tasks === $record->source,
        ));

        $excluded = 0;

        foreach ($result->excluded->taskGroups as $group) {
            $excluded += count($group->items);
        }

        Assert::assertSame(
            count($dataset->tasks) + $malformedTasks,
            $result->totals->tasks + $excluded,
            'every task must be either paid or excluded, exactly once',
        );
    }

    private function assertCommitsAreConserved(Dataset $dataset, PayrollResult $result): void
    {
        $malformedCommits = count(array_filter(
            $dataset->malformed,
            static fn (MalformedRecord $record): bool => RecordSource::Tasks !== $record->source,
        ));

        $counted = 0;

        foreach ($result->developers as $row) {
            $counted += $row->commits;
        }

        $excluded = 0;

        foreach ($result->excluded->commitGroups as $group) {
            $excluded += count($group->items);
        }

        Assert::assertSame(
            count($dataset->commits) + $malformedCommits,
            $counted + $excluded,
            'every commit must be either counted or excluded, exactly once',
        );
    }

    private function assertTotalsMatchTheRows(PayrollResult $result): void
    {
        $tasks = 0;
        $points = 0.0;
        $piece = 0.0;
        $fixed = 0.0;
        $total = 0.0;

        foreach ($result->developers as $row) {
            $tasks += $row->tasks;
            $points += $row->points;
            $piece += $row->piece;
            $fixed += $row->fixed;
            $total += $row->total;
        }

        Assert::assertSame($tasks, $result->totals->tasks, 'totals.tasks');
        Assert::assertEqualsWithDelta($points, $result->totals->points, 0.0001, 'totals.points');
        Assert::assertEqualsWithDelta($piece, $result->totals->piece, 0.0001, 'totals.piece');
        Assert::assertEqualsWithDelta($fixed, $result->totals->fixed, 0.0001, 'totals.fixed');
        Assert::assertEqualsWithDelta($total, $result->totals->total, 0.0001, 'totals.total');
    }

    private function assertArithmeticHolds(PayrollResult $result): void
    {
        foreach ($result->developers as $row) {
            Assert::assertEqualsWithDelta(round($row->points * 25.0, 2), $row->piece, 0.0001, $row->name.': piece');
            Assert::assertEqualsWithDelta(round($row->fixed + $row->piece, 2), $row->total, 0.0001, $row->name.': total');
        }
    }

    private function assertNothingIsNegative(PayrollResult $result): void
    {
        foreach ($result->developers as $row) {
            Assert::assertGreaterThanOrEqual(0, $row->tasks, $row->name.': tasks');
            Assert::assertGreaterThanOrEqual(0.0, $row->points, $row->name.': points');
            Assert::assertGreaterThanOrEqual(0.0, $row->piece, $row->name.': piece');
            Assert::assertGreaterThanOrEqual(0.0, $row->total, $row->name.': total');
            Assert::assertGreaterThanOrEqual(0, $row->commits, $row->name.': commits');
            Assert::assertGreaterThanOrEqual(0, $row->activeDays, $row->name.': active days');
        }
    }

    /**
     * You cannot be active on more days than you made commits, nor on more days
     * than the month has.
     */
    private function assertActivityIsBounded(Period $period, PayrollResult $result): void
    {
        foreach ($result->developers as $row) {
            Assert::assertLessThanOrEqual($row->commits, $row->activeDays, $row->name.': active days vs commits');
            Assert::assertLessThanOrEqual($period->dayCount(), $row->activeDays, $row->name.': active days vs month length');
        }
    }

    private function assertReasonsAreFromTheVocabulary(PayrollResult $result): void
    {
        $taskCodes = array_map(static fn (TaskExclusionReason $r): string => $r->value, TaskExclusionReason::cases());
        $commitCodes = array_map(static fn (CommitExclusionReason $r): string => $r->value, CommitExclusionReason::cases());

        foreach ($result->excluded->taskGroups as $group) {
            Assert::assertContains($group->code, $taskCodes, 'unknown task reason code');
        }

        foreach ($result->excluded->commitGroups as $group) {
            Assert::assertContains($group->code, $commitCodes, 'unknown commit reason code');
        }
    }

    private function assertGroupCountsAreHonest(PayrollResult $result): void
    {
        foreach ([...$result->excluded->taskGroups, ...$result->excluded->commitGroups] as $group) {
            Assert::assertNotEmpty($group->items, $group->code.': empty groups must be omitted');
        }
    }

    /**
     * An imputed estimate and a warning both describe a task that was paid, so
     * there can never be more of either than there are paid tasks.
     */
    private function assertCompromisesAreSubsetsOfWhatWasPaid(PayrollResult $result): void
    {
        Assert::assertLessThanOrEqual(
            $result->totals->tasks,
            count($result->excluded->imputed),
            'more imputations than paid tasks',
        );

        Assert::assertLessThanOrEqual(
            $result->totals->tasks,
            count($result->excluded->warnings),
            'more warnings than paid tasks',
        );
    }

    private function assertEveryoneOnTheRosterHasARow(Dataset $dataset, PayrollResult $result): void
    {
        Assert::assertCount(
            count($dataset->developers),
            $result->developers,
            'a developer with no activity is still on the payroll',
        );
    }

    /**
     * Re-derives the period predicate independently of the filter that produced
     * the exclusion. A filter agreeing with itself proves nothing.
     */
    private function assertPeriodExclusionsReallyFallOutside(Dataset $dataset, Period $period, PayrollResult $result): void
    {
        $byKey = [];

        foreach ($dataset->tasks as $task) {
            $byKey[$task->key][] = $task;
        }

        foreach ($result->excluded->taskGroups as $group) {
            if (TaskExclusionReason::ResolvedOutsidePeriod->value !== $group->code) {
                continue;
            }

            foreach ($group->items as $item) {
                $candidates = $byKey[$item->id] ?? [];

                // At least one, not all: a key can legitimately appear more than
                // once, and then only one of the records is the one this
                // exclusion is about.
                $outside = array_filter(
                    $candidates,
                    static fn (Task $task): bool => null === $task->resolvedAt || !$period->contains($task->resolvedAt),
                );

                Assert::assertNotEmpty(
                    $outside,
                    $item->id.' was excluded as outside the period, but every record under that key resolves inside it',
                );
            }
        }
    }

    private function assertMoneyIsRoundedToCents(PayrollResult $result): void
    {
        foreach ($result->developers as $row) {
            foreach (['piece' => $row->piece, 'fixed' => $row->fixed, 'total' => $row->total] as $label => $amount) {
                Assert::assertSame(
                    round($amount, 2),
                    $amount,
                    sprintf('%s: %s carries fractions of a cent', $row->name, $label),
                );
            }
        }
    }
}
