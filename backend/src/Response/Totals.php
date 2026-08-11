<?php

declare(strict_types=1);

namespace App\Response;

/**
 * The period's totals.
 *
 * Always derived by summing the developer rows, never computed independently:
 * two implementations of the same sum are two chances to disagree, and a footer
 * that disagrees with the column above it is exactly the spreadsheet failure
 * this service replaces.
 */
final readonly class Totals
{
    public function __construct(
        public int $tasks,
        public float $points,
        public float $piece,
        public float $fixed,
        public float $total,
    ) {
    }

    /**
     * @param list<DeveloperRow> $rows
     */
    public static function of(array $rows): self
    {
        $tasks = 0;
        $points = 0.0;
        $piece = 0.0;
        $fixed = 0.0;
        $total = 0.0;

        foreach ($rows as $row) {
            $tasks += $row->tasks;
            $points += $row->points;
            $piece += $row->piece;
            $fixed += $row->fixed;
            $total += $row->total;
        }

        return new self($tasks, round($points, 4), round($piece, 2), round($fixed, 2), round($total, 2));
    }

    /**
     * @return array{tasks: int, points: float, piece: float, fixed: float, total: float}
     */
    public function toArray(): array
    {
        return [
            'tasks' => $this->tasks,
            'points' => $this->points,
            'piece' => $this->piece,
            'fixed' => $this->fixed,
            'total' => $this->total,
        ];
    }
}
