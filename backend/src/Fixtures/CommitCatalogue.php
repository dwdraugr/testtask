<?php

declare(strict_types=1);

namespace App\Fixtures;

use function sprintf;

/**
 * Every commit defect the dataset deliberately contains, as data.
 *
 * Commits do not affect pay, so the risk here is the opposite one: a filter
 * written to catch bots and merges is easy to write too broadly, and a developer
 * then loses their activity for having the wrong name. Several entries exist
 * only to be counted.
 */
final class CommitCatalogue
{
    public const string ABSENT = TaskCatalogue::ABSENT;

    /**
     * @return list<PlantedCommit>
     */
    public static function all(): array
    {
        return [
            ...self::sameDay(),
            ...self::duplicates(),
            ...self::merges(),
            ...self::bots(),
            ...self::authors(),
            ...self::periodBoundaries(),
            ...self::falsePositiveGuards(),
        ];
    }

    /**
     * Four commits by one person on one day: four commits, one active day.
     *
     * @return list<PlantedCommit>
     */
    private static function sameDay(): array
    {
        $commits = [];

        foreach (['09:15:00', '11:40:00', '14:05:00', '18:30:00'] as $index => $time) {
            $commits[] = self::counted(
                sprintf('C-SAME-DAY-%d', $index + 1),
                sprintf('5a11eda%d', $index + 1),
                ['author' => 'msokolova', 'date' => '2026-07-09T'.$time.'Z'],
                'msokolova',
                '2026-07-09',
                0 === $index ? 'four commits on one day count as four commits and one active day' : 'same day as the one above',
            );
        }

        return $commits;
    }

    /**
     * @return list<PlantedCommit>
     */
    private static function duplicates(): array
    {
        return [
            self::counted('C-DUPLICATE-FIRST', 'dup10a1', ['author' => 'ipetrov', 'date' => '2026-07-13T10:00:00Z'], 'ipetrov', '2026-07-13', 'first appearance of this hash'),
            self::excluded('C-DUPLICATE-REPEAT', 'dup10a1', ['author' => 'ipetrov', 'date' => '2026-07-13T10:00:00Z'], 'duplicate_sha', 'the identical record again — counting it twice would inflate the commit column'),
            self::excluded('C-DUPLICATE-OTHER-REPO', 'dup10a1', ['author' => 'ipetrov', 'repo' => 'payroll-web', 'date' => '2026-07-13T10:00:00Z'], 'duplicate_sha', 'the same hash exported from a second repository'),
        ];
    }

    /**
     * @return list<PlantedCommit>
     */
    private static function merges(): array
    {
        return [
            self::excluded('C-MERGE-BRANCH', 'merge001', ['author' => 'ipetrov', 'message' => "Merge branch 'feature/report' into main"], 'merge_commit', 'a merge is not authored work'),
            self::excluded('C-MERGE-PULL-REQUEST', 'merge002', ['author' => 'msokolova', 'message' => 'Merge pull request #142 from payroll/exclusions'], 'merge_commit', 'the GitHub form of the same thing'),
            self::excluded('C-MERGE-REMOTE-TRACKING', 'merge003', ['author' => 'pkovalev', 'message' => "Merge remote-tracking branch 'origin/main'"], 'merge_commit', 'and the remote-tracking form'),
        ];
    }

    /**
     * @return list<PlantedCommit>
     */
    private static function bots(): array
    {
        return [
            self::excluded('C-BOT-DEPENDABOT', 'b0741a1', ['author' => 'dependabot[bot]', 'message' => 'Bump symfony/console from 8.1.3 to 8.1.4'], 'bot_author', 'automation, not a person on the payroll'),
            self::excluded('C-BOT-GITHUB-ACTIONS', 'b0741a2', ['author' => 'github-actions[bot]', 'message' => 'Update generated docs'], 'bot_author', 'the same'),
            self::excluded('C-BOT-RENOVATE', 'b0741a3', ['author' => 'renovate[bot]', 'message' => 'Update dependency knip to v6'], 'bot_author', 'the same'),
            self::excluded('C-BOT-CI', 'b0741a4', ['author' => 'ci-bot', 'message' => 'Publish nightly build'], 'bot_author', 'a bot without the bracket convention'),
        ];
    }

    /**
     * @return list<PlantedCommit>
     */
    private static function authors(): array
    {
        return [
            self::counted('C-AUTHOR-UPPERCASE', 'ca5e001', ['author' => 'IPetrov', 'date' => '2026-07-16T12:00:00Z'], 'ipetrov', '2026-07-16', 'git and the tracker disagree about case constantly'),
            self::excluded('C-AUTHOR-UNKNOWN', 'unkn0w1', ['author' => 'snezhnov', 'date' => '2026-07-17T12:00:00Z'], 'author_unknown', 'authored by somebody not on the roster'),
            self::counted('C-MESSAGE-EMPTY', 'em07y01', ['author' => 'pkovalev', 'date' => '2026-07-21T08:00:00Z', 'message' => ''], 'pkovalev', '2026-07-21', 'an empty message is not a reason to discount the work'),
        ];
    }

    /**
     * @return list<PlantedCommit>
     */
    private static function periodBoundaries(): array
    {
        return [
            self::counted('C-PERIOD-FIRST-INSTANT', 'b0und01', ['author' => 'emerzhanova', 'date' => TaskCatalogue::PERIOD_FIRST_INSTANT], 'emerzhanova', '2026-07-01', 'the first instant of July'),
            self::counted('C-PERIOD-LAST-SECOND', 'b0und02', ['author' => 'emerzhanova', 'date' => TaskCatalogue::PERIOD_LAST_SECOND], 'emerzhanova', '2026-07-31', 'the last second of July'),
            self::excluded('C-PERIOD-NEXT-INSTANT', 'b0und03', ['author' => 'emerzhanova', 'date' => TaskCatalogue::PERIOD_NEXT_INSTANT], 'outside_period', 'the first instant of August'),
            self::excluded('C-PERIOD-BEFORE', 'b0und04', ['author' => 'emerzhanova', 'date' => '2026-06-28T12:00:00Z'], 'outside_period', 'authored in June'),
            self::excluded('C-PERIOD-AFTER', 'b0und05', ['author' => 'emerzhanova', 'date' => '2026-08-05T12:00:00Z'], 'outside_period', 'authored in August'),
            self::counted('C-PERIOD-OFFSET-CROSSES-MIDNIGHT', 'b0und06', ['author' => 'ipetrov', 'date' => '2026-07-22T23:30:00-05:00'], 'ipetrov', '2026-07-23', 'late on the 22nd locally, early on the 23rd in UTC — the active day follows UTC'),
        ];
    }

    /**
     * Commits that must be counted, though a careless filter would drop them.
     *
     * @return list<PlantedCommit>
     */
    private static function falsePositiveGuards(): array
    {
        return [
            self::counted(
                'C-GUARD-ABBOT-IS-A-PERSON',
                'guard001',
                ['author' => 'abbot', 'date' => '2026-07-07T10:00:00Z', 'message' => 'Extract the exclusion log'],
                'abbot',
                '2026-07-07',
                'the login contains "bot" and belongs to Алексей Абботов — a substring check would stop paying attention to a real developer',
            ),
            self::counted(
                'C-GUARD-MERGE-WORD-IN-MESSAGE',
                'guard002',
                ['author' => 'ipetrov', 'date' => '2026-07-08T10:00:00Z', 'message' => 'Merged config for the merge queue into one file'],
                'ipetrov',
                '2026-07-08',
                'the message talks about merging; the commit is ordinary work',
            ),
            self::counted(
                'C-GUARD-BOT-WORD-IN-MESSAGE',
                'guard003',
                ['author' => 'pkovalev', 'date' => '2026-07-08T14:00:00Z', 'message' => 'Fix bot detection in the commit filter'],
                'pkovalev',
                '2026-07-08',
                'the message mentions bots; the author is a person',
            ),
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private static function counted(string $defectId, string $sha, array $overrides, string $owner, string $day, string $expectation): PlantedCommit
    {
        return new PlantedCommit($defectId, $sha, self::record($sha, $overrides), Outcome::Counted, owner: $owner, day: $day, expectation: $expectation);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private static function excluded(string $defectId, string $sha, array $overrides, string $reason, string $expectation): PlantedCommit
    {
        return new PlantedCommit($defectId, $sha, self::record($sha, $overrides), Outcome::Excluded, reason: $reason, expectation: $expectation);
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private static function record(string $sha, array $overrides): array
    {
        $record = [
            'sha' => $sha,
            'author' => 'ipetrov',
            'repo' => 'payroll',
            'branch' => 'main',
            'date' => '2026-07-15T12:00:00Z',
            'message' => 'Ordinary work',
            ...$overrides,
        ];

        return array_filter($record, static fn (mixed $value): bool => self::ABSENT !== $value);
    }
}
