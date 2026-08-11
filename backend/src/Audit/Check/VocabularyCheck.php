<?php

declare(strict_types=1);

namespace App\Audit\Check;

use App\Audit\Finding;
use App\Payroll\DeveloperDirectory;
use App\Record\Dataset;

use function in_array;
use function sprintf;

/**
 * Are the values familiar?
 *
 * A status nobody anticipated is not an error — it falls through to "not
 * closed" and goes unpaid, which may well be right. But that is a decision
 * nobody made, and the difference between a considered rule and an accident
 * should not be invisible.
 */
final readonly class VocabularyCheck
{
    private const array KNOWN_STATUSES = [
        'done', 'closed', 'resolved', 'complete', 'completed',
        'rejected', 'duplicate', 'declined', 'cancelled', 'canceled',
        'open', 'to do', 'todo', 'backlog', 'new',
        'in progress', 'in review', 'review', 'testing', 'blocked', 'reopened',
    ];

    /**
     * @return list<Finding>
     */
    public function run(Dataset $dataset, DeveloperDirectory $directory, ?string $month): array
    {
        $unknown = [];

        foreach ($dataset->tasks as $task) {
            $normalised = mb_strtolower(trim($task->status));

            if (!in_array($normalised, self::KNOWN_STATUSES, true)) {
                $unknown[$task->status] = ($unknown[$task->status] ?? 0) + 1;
            }
        }

        if ([] === $unknown) {
            return [];
        }

        $details = [];

        foreach ($unknown as $status => $count) {
            $details[] = sprintf('"%s" — %d tasks, currently unpaid', $status, $count);
        }

        return [Finding::warning(
            'unknown_status',
            'Some tasks carry a status the rules do not recognise. They fall through to "not closed" and are therefore not paid.',
            ...$details,
        )];
    }
}
