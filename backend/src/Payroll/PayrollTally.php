<?php

declare(strict_types=1);

namespace App\Payroll;

use App\Record\Developer;

use function count;

/**
 * Running totals per developer while the calculation walks the dataset.
 *
 * Keyed by git login, which is unique on the roster where a display name is only
 * unique by convention.
 *
 * Active days are accumulated as a set of UTC calendar days rather than counted:
 * four commits on one afternoon are one day of work, and the rule says so.
 */
final class PayrollTally
{
    /** @var array<string, int> */
    private array $taskCounts = [];

    /** @var array<string, float> */
    private array $points = [];

    /** @var array<string, int> */
    private array $commitCounts = [];

    /** @var array<string, array<string, true>> */
    private array $days = [];

    public function addTask(Developer $developer, float $points): void
    {
        $key = $developer->login;

        $this->taskCounts[$key] = ($this->taskCounts[$key] ?? 0) + 1;
        $this->points[$key] = ($this->points[$key] ?? 0.0) + $points;
    }

    public function addCommit(Developer $developer, string $day): void
    {
        $key = $developer->login;

        $this->commitCounts[$key] = ($this->commitCounts[$key] ?? 0) + 1;
        $this->days[$key][$day] = true;
    }

    public function taskCountFor(Developer $developer): int
    {
        return $this->taskCounts[$developer->login] ?? 0;
    }

    public function pointsFor(Developer $developer): float
    {
        return $this->points[$developer->login] ?? 0.0;
    }

    public function commitCountFor(Developer $developer): int
    {
        return $this->commitCounts[$developer->login] ?? 0;
    }

    public function activeDaysFor(Developer $developer): int
    {
        return count($this->days[$developer->login] ?? []);
    }
}
