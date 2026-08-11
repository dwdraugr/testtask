<?php

declare(strict_types=1);

namespace App\Payroll;

use App\Payroll\Exclusion\TaskExclusionReason;
use App\Record\Task;

use function in_array;

/**
 * Decides whether a task is payable, and if not, why.
 *
 * A task can break several rules at once and is reported under the first that
 * matches, so group counts sum to the number of exclusions with nothing counted
 * twice. That makes the order below part of the contract. Status is checked
 * before assignee deliberately: an unassigned task that is still Open is more
 * usefully reported as unfinished than as unassigned.
 */
final class TaskFilter
{
    /** @var list<string> */
    private const array PAYABLE_STATUSES = ['done', 'closed'];

    /** @var list<string> */
    private const array NEVER_PAID_STATUSES = ['rejected', 'duplicate'];

    /**
     * @param array<int, true> $duplicates positions that lost their key to another record
     */
    public function __construct(
        private readonly Period $period,
        private readonly DeveloperDirectory $directory,
        private readonly EstimateResolver $estimates,
        private readonly array $duplicates = [],
    ) {
    }

    public function decide(Task $task, int $index): TaskDecision
    {
        $status = mb_strtolower(trim($task->status));

        if (isset($this->duplicates[$index])) {
            return $this->reject($task, TaskExclusionReason::DuplicateKey);
        }

        if (in_array($status, self::NEVER_PAID_STATUSES, true)) {
            return $this->reject($task, TaskExclusionReason::StatusRejectedOrDuplicate);
        }

        if (!in_array($status, self::PAYABLE_STATUSES, true)) {
            return $this->reject($task, TaskExclusionReason::StatusNotClosed);
        }

        if (null === $task->resolvedAt) {
            return $this->reject($task, TaskExclusionReason::ResolvedAtMissing);
        }

        if (!$this->period->contains($task->resolvedAt)) {
            return $this->reject($task, TaskExclusionReason::ResolvedOutsidePeriod);
        }

        if (null === $task->assignee) {
            return $this->reject($task, TaskExclusionReason::AssigneeMissing);
        }

        $developer = $this->directory->findByTrackerName($task->assignee);

        if (null === $developer) {
            return $this->reject($task, TaskExclusionReason::AssigneeUnknown);
        }

        $estimate = $this->estimates->resolve($task);

        if (null === $estimate) {
            return TaskDecision::excluded(TaskExclusionReason::NoMedianForType);
        }

        return TaskDecision::paid(
            $developer,
            $estimate->points,
            $estimate->imputed,
            $task->hasInconsistentDates() ? 'resolved_before_started' : null,
        );
    }

    /**
     * Decides which record owns each key, before anything is paid.
     *
     * First-occurrence-wins quietly underpays: a task closed in June, reopened
     * and closed again in July exports as two records, and taking the first pays
     * nothing. So the payable record wins and file order only breaks ties.
     *
     * Keys are compared normalised — `PAY-1` and `pay-1` are one task, and
     * treating them as two pays for it twice with nothing excluded to show for it.
     *
     * @param list<Task> $tasks
     *
     * @return array<int, true> positions to reject as duplicates
     */
    public static function findDuplicates(array $tasks, Period $period): array
    {
        $winners = [];

        foreach ($tasks as $index => $task) {
            $key = mb_strtolower(trim($task->key));
            $incumbent = $winners[$key] ?? null;

            if (null === $incumbent || (!self::isPayable($tasks[$incumbent], $period) && self::isPayable($task, $period))) {
                $winners[$key] = $index;
            }
        }

        $duplicates = [];

        foreach (array_keys($tasks) as $index) {
            if (!in_array($index, $winners, true)) {
                $duplicates[$index] = true;
            }
        }

        return $duplicates;
    }

    /**
     * Status and period only. A record naming nobody is still a better candidate
     * than one closed in another month, and it reports its own reason once it wins.
     */
    private static function isPayable(Task $task, Period $period): bool
    {
        return in_array(mb_strtolower(trim($task->status)), self::PAYABLE_STATUSES, true)
            && null !== $task->resolvedAt
            && $period->contains($task->resolvedAt);
    }

    /**
     * Carries what the task would have been paid, so the report can say what the
     * exclusion cost.
     */
    private function reject(Task $task, TaskExclusionReason $reason): TaskDecision
    {
        $estimate = $this->estimates->resolve($task);

        return TaskDecision::excluded($reason, null === $estimate ? 0.0 : $estimate->points);
    }
}
