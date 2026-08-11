<?php

declare(strict_types=1);

namespace App\Fixtures;

use DateTimeImmutable;

use function sprintf;

/**
 * Ordinary records surrounding the planted ones.
 *
 * Without them the dataset would be nothing but edge cases, and a calculator
 * that excluded everything would score suspiciously well. Filler also gives the
 * medians a realistic population to be drawn from.
 *
 * Filler never uses the `Bug` or `Chore` types: those two are reserved by
 * TaskCatalogue to pin the fractional-median and no-median-at-all cases, and
 * filler estimates would wash both of them out.
 */
final readonly class FillerGenerator
{
    private const int TASKS_IN_PERIOD = 40;
    private const int TASKS_OUTSIDE_PERIOD = 12;
    private const int TASKS_UNFINISHED = 8;
    private const int COMMITS_IN_PERIOD = 150;
    private const int COMMITS_OUTSIDE_PERIOD = 18;

    /** @var non-empty-list<string> */
    private const array TYPES = ['Task', 'Spike'];

    /** @var non-empty-list<string> */
    private const array PROJECTS = ['PAY', 'CORE', 'WEB'];

    /** @var non-empty-list<string> */
    private const array REPOS = ['payroll', 'payroll-web', 'core'];

    /** @var non-empty-list<string> */
    private const array SUBJECTS = [
        'Extract the period into its own type',
        'Cover the boundary case in tests',
        'Rename the exclusion reason codes',
        'Tidy up the response DTO',
        'Handle the empty roster',
        'Speed up the fixture generator',
        'Document the median rule',
        'Drop the unused helper',
    ];

    public function __construct(private SeededRandom $random)
    {
    }

    /**
     * @return list<PlantedTask>
     */
    public function tasks(): array
    {
        $tasks = [];
        $sequence = 1000;

        for ($i = 0; $i < self::TASKS_IN_PERIOD; ++$i) {
            $tasks[] = $this->task($sequence++, $this->dayInJuly(), $this->random->pick(['Done', 'Closed']));
        }

        for ($i = 0; $i < self::TASKS_OUTSIDE_PERIOD; ++$i) {
            $tasks[] = $this->task($sequence++, $this->dayOutsideJuly(), 'Done', 'resolved_outside_period');
        }

        for ($i = 0; $i < self::TASKS_UNFINISHED; ++$i) {
            $tasks[] = $this->task($sequence++, null, $this->random->pick(['In Progress', 'Open', 'In Review']), 'status_not_closed');
        }

        return $tasks;
    }

    /**
     * @return list<PlantedCommit>
     */
    public function commits(): array
    {
        $commits = [];
        $sequence = 1000;

        for ($i = 0; $i < self::COMMITS_IN_PERIOD; ++$i) {
            $commits[] = $this->commit($sequence++, $this->dayInJuly());
        }

        for ($i = 0; $i < self::COMMITS_OUTSIDE_PERIOD; ++$i) {
            $commits[] = $this->commit($sequence++, $this->dayOutsideJuly(), 'outside_period');
        }

        return $commits;
    }

    private function task(int $sequence, ?string $resolvedAt, string $status, ?string $reason = null): PlantedTask
    {
        $key = 'PAY-'.$sequence;
        $owner = $this->random->pick(Roster::active());
        $estimate = $this->random->between(1, 13);

        $record = [
            'key' => $key,
            'project' => $this->random->pick(self::PROJECTS),
            'type' => $this->random->pick(self::TYPES),
            'status' => $status,
            'estimate' => $estimate,
            'assignee' => $owner,
            'inProgressAt' => $this->startedBefore($resolvedAt),
            'resolvedAt' => $resolvedAt,
        ];

        if (null !== $reason) {
            return new PlantedTask($key, $key, $record, Outcome::Excluded, reason: $reason, owner: $owner, expectation: 'filler');
        }

        return new PlantedTask($key, $key, $record, Outcome::Counted, points: (float) $estimate, owner: $owner, expectation: 'filler');
    }

    private function commit(int $sequence, string $date, ?string $reason = null): PlantedCommit
    {
        $sha = substr(md5('commit-'.$sequence), 0, 7);
        $login = $this->random->pick(Roster::activeLogins());

        $record = [
            'sha' => $sha,
            'author' => $login,
            'repo' => $this->random->pick(self::REPOS),
            'branch' => $this->random->chance(40) ? 'main' : 'feature/'.substr(md5('branch-'.$sequence), 0, 6),
            'date' => $date,
            'message' => $this->random->pick(self::SUBJECTS),
        ];

        if (null !== $reason) {
            return new PlantedCommit($sha, $sha, $record, Outcome::Excluded, reason: $reason, expectation: 'filler');
        }

        return new PlantedCommit(
            $sha,
            $sha,
            $record,
            Outcome::Counted,
            owner: $login,
            day: substr($date, 0, 10),
            expectation: 'filler',
        );
    }

    /**
     * Work starts before it finishes.
     *
     * Drawing both ends independently made roughly a quarter of the filler
     * resolve before it started, which buried the one deliberately impossible
     * task under a pile of accidental ones — an inconsistency that means nothing
     * is worse than useless in a report meant to flag inconsistencies.
     */
    private function startedBefore(?string $resolvedAt): string
    {
        if (null === $resolvedAt) {
            return $this->dayInJuly();
        }

        $resolved = new DateTimeImmutable($resolvedAt);

        return $resolved->modify(sprintf('-%d days', $this->random->between(1, 12)))->format('Y-m-d\TH:i:s\Z');
    }

    private function dayInJuly(): string
    {
        return sprintf(
            '2026-07-%02dT%02d:%02d:00Z',
            $this->random->between(1, 31),
            $this->random->between(6, 21),
            $this->random->between(0, 59),
        );
    }

    private function dayOutsideJuly(): string
    {
        return $this->random->chance(50)
            ? sprintf('2026-06-%02dT12:00:00Z', $this->random->between(1, 30))
            : sprintf('2026-08-%02dT12:00:00Z', $this->random->between(1, 28));
    }
}
