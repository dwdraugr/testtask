<?php

declare(strict_types=1);

namespace App\Payroll;

use App\Record\Task;

use function count;

/**
 * Answers what a task's estimate is worth, and whether answering required a
 * substitution.
 *
 * Medians are taken over every task in the dataset carrying a usable estimate,
 * grouped by type, regardless of that task's status or resolution date — the
 * literal reading of rule 4. A narrower population would be defensible too;
 * the choice is recorded in the README because it changes what people are paid.
 *
 * Medians are computed once, from the whole dataset, and then only read: an
 * estimate that depended on which tasks happened to be filtered first would not
 * be reproducible.
 */
final readonly class EstimateResolver
{
    /** @var array<string, float> */
    private array $medians;

    /**
     * @param list<Task> $allTasks every hydrated task, not just the payable ones
     */
    public function __construct(array $allTasks)
    {
        $byType = [];

        foreach ($allTasks as $task) {
            if ($task->hasUsableEstimate() && null !== $task->estimate) {
                $byType[self::normaliseType($task->type)][] = $task->estimate;
            }
        }

        $medians = [];

        foreach ($byType as $type => $estimates) {
            $medians[$type] = self::median($estimates);
        }

        $this->medians = $medians;
    }

    /**
     * Returns null when the task has no estimate and its type offers no median —
     * the one case where there is nothing defensible to pay.
     */
    public function resolve(Task $task): ?ResolvedEstimate
    {
        if ($task->hasUsableEstimate() && null !== $task->estimate) {
            return new ResolvedEstimate($task->estimate, false);
        }

        $median = $this->medians[self::normaliseType($task->type)] ?? null;

        return null === $median ? null : new ResolvedEstimate($median, true);
    }

    /**
     * "Bug" and "bug" are one type. Left unnormalised they split the population
     * in two, which shifts one median and can leave the other with nothing to
     * impute from at all — the same folding already applied to statuses.
     */
    private static function normaliseType(string $type): string
    {
        return mb_strtolower(trim($type));
    }

    /**
     * For an even population this is the mean of the two central values, and it
     * is deliberately not rounded: 2.5 points is $62.50, and rounding points
     * instead of money would quietly lose half a point per task.
     *
     * @param non-empty-list<float> $estimates
     */
    private static function median(array $estimates): float
    {
        sort($estimates);

        $count = count($estimates);
        $middle = intdiv($count, 2);

        if (0 !== $count % 2) {
            return $estimates[$middle];
        }

        return ($estimates[$middle - 1] + $estimates[$middle]) / 2;
    }
}
