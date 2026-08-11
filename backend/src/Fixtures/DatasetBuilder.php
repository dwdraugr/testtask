<?php

declare(strict_types=1);

namespace App\Fixtures;

use function assert;
use function count;
use function is_float;
use function is_int;
use function is_string;

use LogicException;

use function sprintf;

/**
 * Assembles the dataset and works out, from the catalogue alone, what the
 * calculator should say about it.
 *
 * The expectations are computed here — medians, imputed points, per-developer
 * totals — using a second implementation of the same rules. Two implementations
 * agreeing is evidence. A ground truth read back from the calculator would agree
 * with any calculator, including a broken one.
 *
 * The honest limit: both implementations share an author, so a misreading of the
 * assignment survives the comparison. That is what the hand-written spec
 * scenarios are for.
 */
final readonly class DatasetBuilder
{
    /**
     * Deliberately restated rather than read from configuration. This is the
     * second, independent computation of the expected figures; taking the rate
     * from the same place the calculator does would couple the check to what it
     * checks.
     */
    private const float RATE_PER_POINT = 25.0;

    public function __construct(private SeededRandom $random)
    {
    }

    public function build(): GeneratedDataset
    {
        $filler = new FillerGenerator($this->random);

        // Relative order within each list is preserved: duplicate-key handling
        // depends on which record comes first, so interleaving must not reorder.
        $tasks = $this->interleave(TaskCatalogue::all(), $filler->tasks());
        $commits = $this->interleave(CommitCatalogue::all(), $filler->commits());

        $medians = $this->medians($tasks);
        $this->assertCatalogueDiscipline($tasks, $medians);

        $tasks = $this->resolveImputedPoints($tasks, $medians);

        return new GeneratedDataset(
            Roster::all(),
            array_map(static fn (PlantedTask $task): array => $task->record, $tasks),
            array_map(static fn (PlantedCommit $commit): array => $commit->record, $commits),
            $tasks,
            $commits,
            $medians,
            $this->expectedDevelopers($tasks, $commits),
        );
    }

    /**
     * Median estimate per task type, over every task that would survive
     * hydration and carries a usable estimate — the population the spec names,
     * regardless of status or period.
     *
     * @param list<PlantedTask> $tasks
     *
     * @return array<string, float>
     */
    private function medians(array $tasks): array
    {
        $byType = [];

        foreach ($tasks as $task) {
            $estimate = $this->usableEstimate($task);
            $type = $task->record['type'] ?? null;

            if (null === $estimate || !is_string($type)) {
                continue;
            }

            $byType[$type][] = $estimate;
        }

        $medians = [];

        foreach ($byType as $type => $estimates) {
            sort($estimates);
            $count = count($estimates);
            $middle = intdiv($count, 2);

            $medians[$type] = 0 === $count % 2
                ? ($estimates[$middle - 1] + $estimates[$middle]) / 2
                : $estimates[$middle];
        }

        return $medians;
    }

    /**
     * A malformed record never becomes a task, so it cannot contribute to a
     * median either.
     */
    private function usableEstimate(PlantedTask $task): ?float
    {
        // A malformed record never becomes a task, and a repeated key is not a
        // second task — neither can contribute to a median. Stated here
        // separately from the calculator on purpose: the two agreeing is the
        // evidence, so they must not share the code that produces it.
        if (Outcome::Malformed === $task->outcome || 'duplicate_key' === $task->reason) {
            return null;
        }

        $raw = $task->record['estimate'] ?? null;

        if (is_int($raw) || is_float($raw)) {
            return $raw > 0 ? (float) $raw : null;
        }

        if (is_string($raw) && is_numeric($raw) && (float) $raw > 0) {
            return (float) $raw;
        }

        return null;
    }

    /**
     * The catalogue reserves two task types to pin specific cases. An edit that
     * quietly removes either case should fail here rather than leave the dataset
     * silently weaker than it claims to be.
     *
     * @param list<PlantedTask>    $tasks
     * @param array<string, float> $medians
     */
    private function assertCatalogueDiscipline(array $tasks, array $medians): void
    {
        if (isset($medians['Chore'])) {
            throw new LogicException('Chore must carry no usable estimate anywhere, otherwise no_median_for_type becomes unreachable.');
        }

        $bug = $medians['Bug'] ?? null;

        if (null === $bug || $bug === floor($bug)) {
            throw new LogicException('The Bug median must be fractional, otherwise the rounding case is untested.');
        }

        foreach ($tasks as $task) {
            $type = $task->record['type'] ?? null;

            if ($task->imputed && (!is_string($type) || !isset($medians[$type]))) {
                throw new LogicException(sprintf('Task %s expects an imputed estimate but its type has no median.', $task->key));
            }

            $this->assertDeclaredPointsMatchTheRecord($task);
        }
    }

    /**
     * A catalogue entry declares what a task is worth, and the record carries an
     * estimate. Nothing stopped the two from drifting apart, and when they did
     * every count still lined up while the expected figures were quietly wrong —
     * which is how this check came to exist.
     */
    private function assertDeclaredPointsMatchTheRecord(PlantedTask $task): void
    {
        if (Outcome::Counted !== $task->outcome || $task->imputed) {
            return;
        }

        $estimate = $this->usableEstimate($task);

        if ($estimate !== $task->points) {
            throw new LogicException(sprintf('Task %s claims %s points but its record carries an estimate of %s.', $task->key, var_export($task->points, true), var_export($estimate, true)));
        }
    }

    /**
     * @param list<PlantedTask>    $tasks
     * @param array<string, float> $medians
     *
     * @return list<PlantedTask>
     */
    private function resolveImputedPoints(array $tasks, array $medians): array
    {
        return array_map(
            static function (PlantedTask $task) use ($medians): PlantedTask {
                if (!$task->imputed) {
                    return $task;
                }

                $type = $task->record['type'];
                assert(is_string($type));

                return new PlantedTask(
                    $task->defectId,
                    $task->key,
                    $task->record,
                    $task->outcome,
                    $task->reason,
                    $medians[$type],
                    $task->owner,
                    true,
                    $task->warning,
                    $task->expectation,
                );
            },
            $tasks,
        );
    }

    /**
     * @param list<PlantedTask>   $tasks
     * @param list<PlantedCommit> $commits
     *
     * @return list<ExpectedDeveloper>
     */
    private function expectedDevelopers(array $tasks, array $commits): array
    {
        $expected = [];

        foreach (Roster::all() as $developer) {
            $owned = array_filter(
                $tasks,
                static fn (PlantedTask $task): bool => Outcome::Counted === $task->outcome && $task->owner === $developer['name'],
            );

            $points = array_sum(array_map(static fn (PlantedTask $task): float => $task->points ?? 0.0, $owned));
            $piece = round($points * self::RATE_PER_POINT, 2);

            $authored = array_filter(
                $commits,
                static fn (PlantedCommit $commit): bool => Outcome::Counted === $commit->outcome && $commit->owner === $developer['login'],
            );

            $days = array_unique(array_map(static fn (PlantedCommit $commit): string => $commit->day ?? '', $authored));

            $expected[] = new ExpectedDeveloper(
                $developer['name'],
                count($owned),
                $points,
                $piece,
                $developer['fixed'],
                round($developer['fixed'] + $piece, 2),
                count($days),
                count($authored),
            );
        }

        return $expected;
    }

    /**
     * Alternates two lists while keeping the order inside each, so the planted
     * records are spread through the file instead of sitting in a block at the
     * top where any reader would spot them first.
     *
     * @template T
     *
     * @param list<T> $planted
     * @param list<T> $filler
     *
     * @return list<T>
     */
    private function interleave(array $planted, array $filler): array
    {
        $merged = [];
        $limit = max(count($planted), count($filler));

        for ($i = 0; $i < $limit; ++$i) {
            if (isset($filler[$i])) {
                $merged[] = $filler[$i];
            }

            if (isset($planted[$i])) {
                $merged[] = $planted[$i];
            }
        }

        return $merged;
    }
}
