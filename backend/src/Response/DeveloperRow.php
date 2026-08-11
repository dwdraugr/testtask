<?php

declare(strict_types=1);

namespace App\Response;

/**
 * One line of the payroll.
 *
 * Money is already rounded to cents here — once, at the end of the calculation —
 * and points are not, because a 2.5-point task is worth exactly $62.50 and
 * rounding the points first would lose money quietly.
 */
final readonly class DeveloperRow
{
    public function __construct(
        public string $name,
        public int $tasks,
        public float $points,
        public float $piece,
        public float $fixed,
        public float $total,
        public int $activeDays,
        public int $commits,
    ) {
    }

    /**
     * @return array{name: string, tasks: int, points: float, piece: float, fixed: float, total: float, activeDays: int, commits: int}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'tasks' => $this->tasks,
            'points' => $this->points,
            'piece' => $this->piece,
            'fixed' => $this->fixed,
            'total' => $this->total,
            'activeDays' => $this->activeDays,
            'commits' => $this->commits,
        ];
    }
}
