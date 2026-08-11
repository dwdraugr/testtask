<?php

declare(strict_types=1);

namespace App\Fixtures;

use function sprintf;

/**
 * Renders what the generated dataset is expected to produce.
 *
 * Written for a person to read before looking at the calculator's output, which
 * is why every planted record carries a sentence explaining why it should end up
 * where it does. A table of codes without reasons would be checkable but not
 * arguable, and the reasons are the part worth arguing with.
 */
final readonly class GroundTruthWriter
{
    public function render(GeneratedDataset $dataset): string
    {
        return implode("\n", [
            $this->preamble(),
            $this->medians($dataset),
            $this->developers($dataset),
            $this->exclusionSummary($dataset),
            $this->taskCatalogue($dataset),
            $this->commitCatalogue($dataset),
        ]);
    }

    private function preamble(): string
    {
        return <<<'MD'
            # Expected result for the generated dataset

            > **This data is synthetic.** It was produced by `php bin/console payroll:generate-fixtures`, not
            > supplied with the assignment. It exists so the exclusion rules can be developed
            > and demonstrated against known defects. Replacing `backend/data/` with real files
            > requires no code change — but everything below stops applying, because these
            > figures describe this dataset only.

            Every figure here is derived from the generator's own catalogue, never read back
            from the calculator. Two implementations of the same rules agreeing is evidence;
            a ground truth copied from the output would agree with any implementation,
            including a wrong one.

            The honest limit of that argument: both implementations share an author, so a
            misreading of the assignment would survive this comparison unnoticed. The
            hand-written scenarios in `backend/tests/Payroll/` are the guard against that:
            every figure in them was worked out from the assignment text by hand.

            Period: **July 2026**, the half-open UTC interval
            `[2026-07-01T00:00:00Z, 2026-08-01T00:00:00Z)`. Rate: **$25** per story point.


            MD;
    }

    private function medians(GeneratedDataset $dataset): string
    {
        $rows = [];
        $medians = $dataset->medians;
        ksort($medians);

        foreach ($medians as $type => $median) {
            $rows[] = sprintf('| %s | %s |', $type, $this->number($median));
        }

        $rows[] = '| Chore | *none — no Chore task carries a usable estimate* |';

        return implode("\n", [
            '## Median estimate per type',
            '',
            'Taken over every hydratable task carrying a usable estimate, regardless of its',
            'status or resolution date. A task of a type with no median is not payable.',
            '',
            '| Type | Median |',
            '| --- | --- |',
            ...$rows,
            '',
            '',
        ]);
    }

    private function developers(GeneratedDataset $dataset): string
    {
        $rows = [];
        $totals = ['tasks' => 0, 'points' => 0.0, 'piece' => 0.0, 'fixed' => 0.0, 'total' => 0.0];

        foreach ($dataset->expected as $developer) {
            $rows[] = sprintf(
                '| %s | %d | %s | %s | %s | %s | %d | %d |',
                $developer->name,
                $developer->tasks,
                $this->number($developer->points),
                $this->money($developer->piece),
                $this->money($developer->fixed),
                $this->money($developer->total),
                $developer->activeDays,
                $developer->commits,
            );

            $totals['tasks'] += $developer->tasks;
            $totals['points'] += $developer->points;
            $totals['piece'] += $developer->piece;
            $totals['fixed'] += $developer->fixed;
            $totals['total'] += $developer->total;
        }

        $rows[] = sprintf(
            '| **Totals** | **%d** | **%s** | **%s** | **%s** | **%s** | | |',
            $totals['tasks'],
            $this->number($totals['points']),
            $this->money(round($totals['piece'], 2)),
            $this->money(round($totals['fixed'], 2)),
            $this->money(round($totals['total'], 2)),
        );

        return implode("\n", [
            '## Expected payout',
            '',
            '| Developer | Tasks | Points | Piece | Fixed | Total | Active days | Commits |',
            '| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |',
            ...$rows,
            '',
            'Динара Юсупова closed nothing and committed nothing. She is in the table anyway,',
            'paid her fixed salary — a developer with no activity is still on the payroll, and',
            'a report that dropped her would be wrong in the most expensive direction.',
            '',
            '',
        ]);
    }

    private function exclusionSummary(GeneratedDataset $dataset): string
    {
        $tasks = $this->countByReason(array_map(
            static fn (PlantedTask $task): array => ['outcome' => $task->outcome, 'reason' => $task->reason],
            $dataset->tasks,
        ));

        $commits = $this->countByReason(array_map(
            static fn (PlantedCommit $commit): array => ['outcome' => $commit->outcome, 'reason' => $commit->reason],
            $dataset->commits,
        ));

        return implode("\n", [
            '## Expected exclusions',
            '',
            '### Tasks',
            '',
            '| Reason | Count |',
            '| --- | ---: |',
            ...$this->reasonRows($tasks),
            '',
            '### Commits',
            '',
            '| Reason | Count |',
            '| --- | ---: |',
            ...$this->reasonRows($commits),
            '',
            '',
        ]);
    }

    private function taskCatalogue(GeneratedDataset $dataset): string
    {
        $rows = [];

        foreach ($dataset->tasks as $task) {
            if ('filler' === $task->expectation) {
                continue;
            }

            $rows[] = sprintf(
                '| `%s` | `%s` | %s | %s |',
                $task->defectId,
                $task->key,
                $this->taskOutcome($task),
                $task->expectation,
            );
        }

        return implode("\n", [
            '## Planted task defects',
            '',
            '| Defect | Task | Expected | Why |',
            '| --- | --- | --- | --- |',
            ...$rows,
            '',
            '',
        ]);
    }

    private function commitCatalogue(GeneratedDataset $dataset): string
    {
        $rows = [];

        foreach ($dataset->commits as $commit) {
            if ('filler' === $commit->expectation) {
                continue;
            }

            $rows[] = sprintf(
                '| `%s` | `%s` | %s | %s |',
                $commit->defectId,
                $commit->sha,
                Outcome::Counted === $commit->outcome
                    ? sprintf('counted for `%s` on %s', $commit->owner ?? '?', $commit->day ?? '?')
                    : sprintf('excluded — `%s`', $commit->reason ?? '?'),
                $commit->expectation,
            );
        }

        return implode("\n", [
            '## Planted commit defects',
            '',
            '| Defect | Commit | Expected | Why |',
            '| --- | --- | --- | --- |',
            ...$rows,
            '',
        ]);
    }

    private function taskOutcome(PlantedTask $task): string
    {
        if (Outcome::Malformed === $task->outcome) {
            return 'rejected at hydration — `malformed_record`';
        }

        if (Outcome::Excluded === $task->outcome) {
            return sprintf('excluded — `%s`', $task->reason ?? '?');
        }

        $paid = sprintf('paid %s points to %s', $this->number($task->points ?? 0.0), $task->owner ?? '?');

        if ($task->imputed) {
            $paid .= ' (imputed)';
        }

        if (null !== $task->warning) {
            $paid .= sprintf(' + warning `%s`', $task->warning);
        }

        return $paid;
    }

    /**
     * @param list<array{outcome: Outcome, reason: string|null}> $records
     *
     * @return array<string, int>
     */
    private function countByReason(array $records): array
    {
        $counts = [];

        foreach ($records as $record) {
            if (Outcome::Counted === $record['outcome']) {
                continue;
            }

            $reason = $record['reason'] ?? 'malformed_record';
            $counts[$reason] = ($counts[$reason] ?? 0) + 1;
        }

        ksort($counts);

        return $counts;
    }

    /**
     * @param array<string, int> $counts
     *
     * @return list<string>
     */
    private function reasonRows(array $counts): array
    {
        $rows = [];

        foreach ($counts as $reason => $count) {
            $rows[] = sprintf('| `%s` | %d |', $reason, $count);
        }

        return [] === $rows ? ['| *none* | 0 |'] : $rows;
    }

    private function number(float $value): string
    {
        return $value === floor($value) ? (string) (int) $value : rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    private function money(float $value): string
    {
        return '$'.number_format($value, 2, '.', ',');
    }
}
