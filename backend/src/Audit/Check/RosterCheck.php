<?php

declare(strict_types=1);

namespace App\Audit\Check;

use App\Audit\DatasetCheck;
use App\Audit\Finding;
use App\Audit\StringDistance;
use App\Model\Dataset;
use App\Payroll\DeveloperDirectory;

use function array_slice;
use function count;

use const PHP_INT_MAX;

use function sprintf;

/**
 * Do the names in the data line up with the people we are paying?
 *
 * Unmatched names are reported with their nearest roster entry, because that is
 * the difference between "this person left the company" and "somebody typed a
 * Cyrillic letter into a Latin login" — and only one of those is a bug.
 */
final readonly class RosterCheck implements DatasetCheck
{
    private const int NEAR_MISS_DISTANCE = 2;

    private const int SAMPLE_LIMIT = 8;

    public function run(Dataset $dataset, DeveloperDirectory $directory, ?string $month): array
    {
        return [
            ...$this->assignees($dataset, $directory),
            ...$this->commitAuthors($dataset, $directory),
        ];
    }

    /**
     * @return list<Finding>
     */
    private function assignees(Dataset $dataset, DeveloperDirectory $directory): array
    {
        $unmatched = [];

        foreach ($dataset->tasks as $task) {
            if (null !== $task->assignee && null === $directory->findByTrackerName($task->assignee)) {
                $unmatched[$task->assignee] = ($unmatched[$task->assignee] ?? 0) + 1;
            }
        }

        if ([] === $unmatched) {
            return [];
        }

        return [Finding::warning(
            'unmatched_assignee',
            sprintf('%d assignee name(s) match nobody on the roster, so their tasks are not paid.', count($unmatched)),
            ...$this->describe($unmatched, $directory->normalisedNames(), DeveloperDirectory::normaliseName(...)),
        )];
    }

    /**
     * @return list<Finding>
     */
    private function commitAuthors(Dataset $dataset, DeveloperDirectory $directory): array
    {
        $unmatched = [];
        $matched = 0;

        foreach ($dataset->commits as $commit) {
            if (null === $directory->findByGitLogin($commit->author)) {
                $unmatched[$commit->author] = ($unmatched[$commit->author] ?? 0) + 1;
            } else {
                ++$matched;
            }
        }

        // Nothing matching at all is not a roster gap, it is a field mismatch:
        // whatever we are reading as the login is not the login.
        if ([] !== $dataset->commits && 0 === $matched) {
            return [Finding::error(
                'no_commit_matched',
                'Not one commit author matches a roster login. The login field almost certainly is not what we are reading.',
                'roster logins: '.implode(', ', $directory->normalisedLogins()),
                'commit authors seen: '.implode(', ', array_slice(array_keys($unmatched), 0, self::SAMPLE_LIMIT)),
            )];
        }

        if ([] === $unmatched) {
            return [];
        }

        return [Finding::info(
            'unmatched_commit_author',
            sprintf('%d commit author(s) are not on the roster. Their commits do not count towards anyone.', count($unmatched)),
            ...$this->describe($unmatched, $directory->normalisedLogins(), DeveloperDirectory::normaliseLogin(...)),
        )];
    }

    /**
     * @param array<string, int>       $unmatched raw value => occurrences
     * @param list<string>             $roster    normalised roster entries
     * @param callable(string): string $normalise
     *
     * @return list<string>
     */
    private function describe(array $unmatched, array $roster, callable $normalise): array
    {
        $details = [];

        foreach (array_slice($unmatched, 0, self::SAMPLE_LIMIT, true) as $value => $count) {
            $suggestion = $this->nearest($normalise($value), $roster);

            $details[] = null === $suggestion
                ? sprintf('"%s" — %d records', $value, $count)
                : sprintf('"%s" — %d records, close to roster entry "%s"', $value, $count, $suggestion);
        }

        return $details;
    }

    /**
     * @param list<string> $roster
     */
    private function nearest(string $value, array $roster): ?string
    {
        $best = null;
        $bestDistance = PHP_INT_MAX;

        foreach ($roster as $candidate) {
            $distance = StringDistance::within($value, $candidate, self::NEAR_MISS_DISTANCE);

            if (null !== $distance && $distance < $bestDistance) {
                $best = $candidate;
                $bestDistance = $distance;
            }
        }

        return $best;
    }
}
