<?php

declare(strict_types=1);

namespace App\Payroll;

use App\Dto\DeveloperRow;
use App\Dto\ExclusionReport;
use App\Dto\PayrollResult;
use App\Dto\Totals;
use App\Model\Dataset;
use App\Model\Developer;

use function sprintf;

/**
 * Turns a dataset and a month into a payroll.
 *
 * Deliberately free of framework dependencies: the rules that decide what people
 * are paid should be testable against a handful of records without booting
 * anything. The controller's whole job is to pick a month and serialise the
 * answer.
 */
final readonly class PayrollCalculator
{
    public function __construct(private float $ratePerPoint)
    {
    }

    public function calculate(Dataset $dataset, Period $period): PayrollResult
    {
        $directory = new DeveloperDirectory($dataset->developers);
        $estimates = new EstimateResolver($dataset->tasks);
        $log = new ExclusionLog();

        foreach ($dataset->malformed as $record) {
            $log->excludeMalformed($record);
        }

        $tally = new PayrollTally();

        $this->applyTasks($dataset, $period, $directory, $estimates, $log, $tally);
        $this->applyCommits($dataset, $period, $directory, $log, $tally);

        $rows = $this->rows($directory->all(), $tally);

        return new PayrollResult(
            $period->month,
            Totals::of($rows),
            $rows,
            ExclusionReport::of($log, $this->ratePerPoint),
        );
    }

    private function applyTasks(
        Dataset $dataset,
        Period $period,
        DeveloperDirectory $directory,
        EstimateResolver $estimates,
        ExclusionLog $log,
        PayrollTally $tally,
    ): void {
        $filter = new TaskFilter($period, $directory, $estimates);

        foreach ($dataset->tasks as $task) {
            $decision = $filter->decide($task);

            if (null !== $decision->reason) {
                $log->excludeTask($task, $decision->reason, $decision->points);

                continue;
            }

            // A paid decision always carries the developer it pays; the null
            // check is for the type system, not for a case that can happen.
            if (null === $decision->developer) {
                continue;
            }

            $tally->addTask($decision->developer, $decision->points);

            if ($decision->imputed) {
                $log->impute($task, $decision->points);
            }

            if (null !== $decision->warning) {
                $log->warn($task, $decision->warning, sprintf(
                    'inProgressAt = %s, resolvedAt = %s',
                    $task->inProgressAt?->format('c') ?? '?',
                    $task->resolvedAt?->format('c') ?? '?',
                ));
            }
        }
    }

    private function applyCommits(
        Dataset $dataset,
        Period $period,
        DeveloperDirectory $directory,
        ExclusionLog $log,
        PayrollTally $tally,
    ): void {
        $filter = new CommitFilter($period, $directory);

        foreach ($dataset->commits as $commit) {
            $decision = $filter->decide($commit);

            if (null !== $decision->reason) {
                $log->excludeCommit($commit, $decision->reason);

                continue;
            }

            if (null === $decision->developer || null === $decision->day) {
                continue;
            }

            $tally->addCommit($decision->developer, $decision->day);
        }
    }

    /**
     * Every developer on the roster gets a row, including one who closed nothing
     * and committed nothing. They are still owed their salary, and a report that
     * dropped them would be wrong in the most expensive direction.
     *
     * @param list<Developer> $developers
     *
     * @return list<DeveloperRow>
     */
    private function rows(array $developers, PayrollTally $tally): array
    {
        $rows = [];

        foreach ($developers as $developer) {
            $points = $tally->pointsFor($developer);
            $piece = round($points * $this->ratePerPoint, 2);

            $rows[] = new DeveloperRow(
                $developer->name,
                $tally->taskCountFor($developer),
                round($points, 4),
                $piece,
                $developer->fixedSalary,
                round($developer->fixedSalary + $piece, 2),
                $tally->activeDaysFor($developer),
                $tally->commitCountFor($developer),
            );
        }

        return $rows;
    }
}
