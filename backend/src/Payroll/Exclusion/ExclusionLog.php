<?php

declare(strict_types=1);

namespace App\Payroll\Exclusion;

use App\Record\Commit;
use App\Record\MalformedRecord;
use App\Record\RecordSource;
use App\Record\Task;

use function sprintf;

/**
 * Everything the calculation decided not to count, plus the two things it did
 * count but had to compromise on.
 *
 * Three separate stores, because they answer three different questions. Folding
 * them into one list with a severity flag would put paid records inside a field
 * whose name says they were not counted, and the reader who checks `excluded`
 * first would need a caveat before trusting it.
 *
 * Mutable by design: filters write here as they go, and the report is assembled
 * once at the end.
 */
final class ExclusionLog
{
    /** @var list<ExcludedRecord> */
    private array $tasks = [];

    /** @var list<ExcludedRecord> */
    private array $commits = [];

    /** @var list<array{id: string, type: string, median: float}> */
    private array $imputed = [];

    /** @var list<array{id: string, code: string, detail: string}> */
    private array $warnings = [];

    public function excludeTask(Task $task, TaskExclusionReason $reason, float $points = 0.0): void
    {
        $this->tasks[] = new ExcludedRecord(
            $task->key,
            $reason->value,
            $task->assignee,
            $this->taskDetail($task, $reason),
            $points,
        );
    }

    public function excludeCommit(Commit $commit, CommitExclusionReason $reason): void
    {
        $this->commits[] = new ExcludedRecord(
            $commit->sha,
            $reason->value,
            $commit->author,
            $this->commitDetail($commit, $reason),
        );
    }

    /**
     * A record that never became a task or a commit. Reported under the
     * vocabulary of its own kind so the counts stay comparable.
     */
    public function excludeMalformed(MalformedRecord $record): void
    {
        $entry = new ExcludedRecord(
            $record->id,
            TaskExclusionReason::MalformedRecord->value,
            null,
            $record->detail,
        );

        match ($record->source) {
            RecordSource::Tasks => $this->tasks[] = $entry,
            RecordSource::Commits, RecordSource::Developers => $this->commits[] = $entry,
        };
    }

    /**
     * A task that was paid on a substituted estimate. Never an exclusion — it
     * counted — but never silent either.
     */
    public function impute(Task $task, float $median): void
    {
        $this->imputed[] = ['id' => $task->key, 'type' => $task->type, 'median' => $median];
    }

    /**
     * A task that was paid despite looking wrong. Refusing to pay over a bad
     * timestamp underpays a real person; paying without saying so hides it.
     */
    public function warn(Task $task, string $code, string $detail): void
    {
        $this->warnings[] = ['id' => $task->key, 'code' => $code, 'detail' => $detail];
    }

    /**
     * @return list<ExcludedRecord>
     */
    public function excludedTasks(): array
    {
        return $this->tasks;
    }

    /**
     * @return list<ExcludedRecord>
     */
    public function excludedCommits(): array
    {
        return $this->commits;
    }

    /**
     * @return list<array{id: string, type: string, median: float}>
     */
    public function imputations(): array
    {
        return $this->imputed;
    }

    /**
     * @return list<array{id: string, code: string, detail: string}>
     */
    public function warnings(): array
    {
        return $this->warnings;
    }

    private function taskDetail(Task $task, TaskExclusionReason $reason): string
    {
        return match ($reason) {
            TaskExclusionReason::DuplicateKey => sprintf('key "%s" already appeared earlier in the file', $task->key),
            TaskExclusionReason::StatusRejectedOrDuplicate,
            TaskExclusionReason::StatusNotClosed => sprintf('status = "%s"', $task->status),
            TaskExclusionReason::ResolvedAtMissing => sprintf('status = "%s" but resolvedAt is empty', $task->status),
            TaskExclusionReason::ResolvedOutsidePeriod => sprintf('resolvedAt = %s', $task->resolvedAt?->format('c') ?? '?'),
            TaskExclusionReason::AssigneeMissing => 'assignee is empty',
            TaskExclusionReason::AssigneeUnknown => sprintf('assignee = "%s" matches nobody on the roster', $task->assignee ?? '?'),
            TaskExclusionReason::NoMedianForType => sprintf('no estimate, and no task of type "%s" has one', $task->type),
            TaskExclusionReason::MalformedRecord => 'could not be read',
        };
    }

    private function commitDetail(Commit $commit, CommitExclusionReason $reason): string
    {
        return match ($reason) {
            CommitExclusionReason::DuplicateSha => sprintf('hash %s already counted', $commit->sha),
            CommitExclusionReason::MergeCommit => sprintf('message = "%s"', $this->shorten($commit->message)),
            CommitExclusionReason::BotAuthor => sprintf('author = "%s" looks like automation', $commit->author),
            CommitExclusionReason::AuthorUnknown => sprintf('author = "%s" matches nobody on the roster', $commit->author),
            CommitExclusionReason::OutsidePeriod => sprintf('date = %s', $commit->date->format('c')),
            CommitExclusionReason::MalformedRecord => 'could not be read',
        };
    }

    private function shorten(string $message): string
    {
        return mb_strlen($message) > 60 ? mb_substr($message, 0, 57).'...' : $message;
    }
}
