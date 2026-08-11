<?php

declare(strict_types=1);

namespace App\Audit\Check;

use App\Audit\DatasetCheck;
use App\Audit\Finding;
use App\Model\Dataset;
use App\Model\MalformedRecord;
use App\Payroll\DeveloperDirectory;

use function array_slice;
use function count;
use function sprintf;

/**
 * Is the dataset plausible as a whole?
 *
 * Individually defensible facts — a few unreadable rows, some tasks without
 * estimates — stop being defensible past a certain share. These are the
 * thresholds that turn "the numbers look low" into "do not pay this out yet".
 */
final readonly class ShapeCheck implements DatasetCheck
{
    /** Past this share of unreadable records, the format itself is suspect. */
    private const float MALFORMED_SHARE_LIMIT = 0.25;

    public function run(Dataset $dataset, DeveloperDirectory $directory, ?string $month): array
    {
        return [
            ...$this->malformed($dataset),
            ...$this->coverage($dataset, $directory),
            ...$this->dateRange($dataset, $month),
        ];
    }

    /**
     * @return list<Finding>
     */
    private function malformed(Dataset $dataset): array
    {
        if ([] === $dataset->malformed) {
            return [];
        }

        $details = array_map(
            static fn (MalformedRecord $record): string => sprintf('%s %s: %s', $record->source->value, $record->id, $record->detail),
            array_slice($dataset->malformed, 0, 5),
        );

        $total = count($dataset->tasks) + count($dataset->commits) + count($dataset->malformed);
        $message = sprintf('%d record(s) could not be read and were excluded.', count($dataset->malformed));

        if (count($dataset->malformed) / $total > self::MALFORMED_SHARE_LIMIT) {
            return [Finding::error(
                'malformed_records',
                $message.' That is over a quarter of the data — the format is probably not what we expect.',
                ...$details,
            )];
        }

        return [Finding::warning('malformed_records', $message, ...$details)];
    }

    /**
     * @return list<Finding>
     */
    private function coverage(Dataset $dataset, DeveloperDirectory $directory): array
    {
        $total = count($dataset->tasks);

        if (0 === $total) {
            return [Finding::warning('no_tasks', 'tasks.json holds no usable tasks at all.')];
        }

        $estimated = 0;
        $assigned = 0;

        foreach ($dataset->tasks as $task) {
            if ($task->hasUsableEstimate()) {
                ++$estimated;
            }

            if (null !== $directory->findByTrackerName($task->assignee)) {
                ++$assigned;
            }
        }

        // No estimates anywhere means no median for any type, so every task is
        // excluded and the piece rate is zero for the whole team. The screen
        // shows that loudly on its own; this explains why.
        if (0 === $estimated) {
            return [Finding::error(
                'no_estimates',
                'No task carries a usable estimate. There is no median to impute from, so every task will be unpaid and the piece rate will be zero for everyone.',
            )];
        }

        return [Finding::info(
            'coverage',
            'Dataset coverage.',
            sprintf('%d tasks, %d with a usable estimate (%d%%)', $total, $estimated, $this->percent($estimated, $total)),
            sprintf('%d assigned to somebody on the roster (%d%%)', $assigned, $this->percent($assigned, $total)),
            sprintf('%d developers, %d commits', count($dataset->developers), count($dataset->commits)),
        )];
    }

    /**
     * @return list<Finding>
     */
    private function dateRange(Dataset $dataset, ?string $month): array
    {
        $days = [];

        foreach ($dataset->tasks as $task) {
            if (null !== $task->resolvedAt) {
                $days[] = $task->resolvedAt->format('Y-m-d');
            }
        }

        if ([] === $days) {
            return [Finding::warning('no_resolution_dates', 'No task carries a resolution date, so nothing can fall inside any period.')];
        }

        sort($days);
        $first = $days[0];
        $last = $days[count($days) - 1];
        $range = Finding::info('date_range', sprintf('Tasks resolve between %s and %s.', $first, $last));

        if (null === $month) {
            return [$range];
        }

        // A prefix match on the UTC-normalised day, not the real period rule:
        // this only answers "does the data overlap the month at all", and
        // duplicating Period here would be a second place to get boundaries
        // wrong.
        $inMonth = count(array_filter($days, static fn (string $day): bool => str_starts_with($day, $month)));

        if (0 === $inMonth) {
            return [Finding::warning(
                'period_outside_data',
                sprintf('No task resolves in %s. Every developer will be paid their fixed salary and nothing else.', $month),
                sprintf('data covers %s to %s', $first, $last),
            )];
        }

        return [$range, Finding::info('period_coverage', sprintf('%d tasks resolve in %s.', $inMonth, $month))];
    }

    private function percent(int $part, int $whole): int
    {
        return (int) round(100 * $part / $whole);
    }
}
