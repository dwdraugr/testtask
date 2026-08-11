<?php

declare(strict_types=1);

namespace App\Payroll;

use App\Model\Task;

use function in_array;

/**
 * Decides whether a task is payable, and if not, why.
 *
 * A task can break several rules at once. It is reported under the first one
 * that matches, so the counts across reason groups sum to the number of excluded
 * records with nothing double-counted. That makes the evaluation order part of
 * the contract rather than an accident:
 *
 *   1. a repeated key is not a second task at all
 *   2. Rejected and Duplicate are never paid, whatever else is true of them
 *   3. unfinished work is not payable
 *   4. finished work with no date cannot be placed in a month
 *   5. finished work in another month is not this month's cost
 *   6. only then does it matter who to pay
 *   7. and only then whether there is an estimate to pay on
 *
 * Status before assignee is deliberate: an unassigned task that is still Open is
 * more usefully reported as unfinished than as unassigned.
 *
 * Stateful for the duration of one calculation, because "already seen" is the
 * whole of the duplicate rule.
 */
final class TaskFilter
{
    /** @var array<string, true> */
    private array $seenKeys = [];

    /** @var list<string> */
    private const array PAYABLE_STATUSES = ['done', 'closed'];

    /** @var list<string> */
    private const array NEVER_PAID_STATUSES = ['rejected', 'duplicate'];

    public function __construct(
        private readonly Period $period,
        private readonly DeveloperDirectory $directory,
        private readonly EstimateResolver $estimates,
    ) {
    }

    public function decide(Task $task): TaskDecision
    {
        $status = mb_strtolower(trim($task->status));

        if (isset($this->seenKeys[$task->key])) {
            return $this->reject($task, TaskExclusionReason::DuplicateKey);
        }

        $this->seenKeys[$task->key] = true;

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

        return TaskDecision::paid($developer, $estimate, $this->warningFor($task));
    }

    /**
     * Excluding a task withholds an amount, and the report exists to say how
     * much. The figure is what the task would have been paid — including a
     * median substitution, since that is what the rules would have done with it.
     */
    private function reject(Task $task, TaskExclusionReason $reason): TaskDecision
    {
        $estimate = $this->estimates->resolve($task);

        return TaskDecision::excluded($reason, null === $estimate ? 0.0 : $estimate->points);
    }

    /**
     * Dates that cannot both be true. The task is still paid: refusing to pay
     * over a bad timestamp underpays a real person for work that was done, which
     * is the more expensive mistake.
     */
    private function warningFor(Task $task): ?string
    {
        return $task->hasInconsistentDates() ? 'resolved_before_started' : null;
    }
}
