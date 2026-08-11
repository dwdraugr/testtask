<?php

declare(strict_types=1);

namespace App\Tests\Fixtures;

use App\Fixtures\DatasetBuilder;
use App\Fixtures\ExpectedDeveloper;
use App\Fixtures\GeneratedDataset;
use App\Fixtures\Outcome;
use App\Fixtures\PlantedCommit;
use App\Fixtures\PlantedTask;
use App\Fixtures\Roster;
use App\Fixtures\SeededRandom;

use function count;

use const JSON_THROW_ON_ERROR;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DatasetBuilder::class)]
#[CoversClass(SeededRandom::class)]
final class DatasetBuilderTest extends TestCase
{
    private const int SEED = 20260711;

    /**
     * The generated files are committed and GROUND_TRUTH.md pins expected
     * figures to them. If regeneration produced a different dataset, those
     * figures would quietly stop describing what is on disk.
     */
    public function testSameSeedProducesTheSameDataset(): void
    {
        self::assertSame(
            $this->encode($this->build()),
            $this->encode($this->build()),
        );
    }

    public function testSeedActuallyDrivesTheOutput(): void
    {
        // Guards against a generator that ignores its seed and would therefore
        // pass the determinism test for the wrong reason.
        self::assertNotSame(
            $this->encode($this->build()),
            $this->encode($this->build(999)),
        );
    }

    /**
     * Chore exists to make no_median_for_type reachable. A filler estimate
     * leaking into that type would remove the case without removing the test.
     */
    public function testChoreCarriesNoEstimateSoItHasNoMedian(): void
    {
        self::assertArrayNotHasKey('Chore', $this->build()->medians);
    }

    /**
     * The fractional median is where rounding can go wrong: 2.5 points is
     * $62.50, and a calculation that rounds points instead of money loses money.
     */
    public function testBugMedianIsFractional(): void
    {
        self::assertSame(2.5, $this->build()->medians['Bug'] ?? null);
    }

    public function testEveryPlantedDefectHasAUniqueIdentifier(): void
    {
        $dataset = $this->build();

        $ids = [
            ...$this->plantedTaskIds($dataset),
            ...$this->plantedCommitIds($dataset),
        ];

        self::assertCount(count(array_unique($ids)), $ids, 'planted defect ids must be unique');
    }

    /**
     * Task keys repeat exactly twice, and only for the two duplicate-key cases.
     * Any other repeat would make the expected figures ambiguous.
     */
    public function testOnlyTheDeliberateDuplicatesShareAKey(): void
    {
        $keys = array_map(static fn (PlantedTask $task): string => $task->key, $this->build()->tasks);

        $repeated = array_keys(array_filter(array_count_values($keys), static fn (int $count): bool => $count > 1));
        sort($repeated);

        self::assertSame(['PAY-DUP-1', 'PAY-DUP-2'], $repeated);
    }

    /**
     * The records that must survive a careless filter. Without these the dataset
     * would only prove that bad records are dropped, never that good ones are
     * kept.
     */
    public function testFalsePositiveGuardsAreExpectedToCount(): void
    {
        $dataset = $this->build();

        foreach (['T-GUARD-DUPLICATE-IN-KEY', 'T-GUARD-REJECTED-IN-PROJECT', 'T-GUARD-MERGE-IN-ASSIGNEE'] as $defectId) {
            $task = $this->findTask($dataset, $defectId);

            self::assertNotNull($task, $defectId.' is missing from the catalogue');
            self::assertSame(Outcome::Counted, $task->outcome, $defectId.' must be paid');
        }

        foreach (['C-GUARD-ABBOT-IS-A-PERSON', 'C-GUARD-MERGE-WORD-IN-MESSAGE', 'C-GUARD-BOT-WORD-IN-MESSAGE'] as $defectId) {
            $commit = $this->findCommit($dataset, $defectId);

            self::assertNotNull($commit, $defectId.' is missing from the catalogue');
            self::assertSame(Outcome::Counted, $commit->outcome, $defectId.' must be counted');
        }
    }

    public function testDeveloperWithNoActivityStillExpectsAFullSalary(): void
    {
        $dinara = $this->findDeveloper($this->build(), Roster::DINARA);

        self::assertNotNull($dinara);
        self::assertSame(0, $dinara->tasks);
        self::assertSame(0, $dinara->commits);
        self::assertSame(0, $dinara->activeDays);
        self::assertSame(0.0, $dinara->piece);
        self::assertSame($dinara->fixed, $dinara->total);
    }

    public function testExpectedTotalsAreInternallyConsistent(): void
    {
        foreach ($this->build()->expected as $developer) {
            self::assertSame(round($developer->points * 25.0, 2), $developer->piece, $developer->name.' piece');
            self::assertSame(round($developer->fixed + $developer->piece, 2), $developer->total, $developer->name.' total');
            self::assertLessThanOrEqual($developer->commits, $developer->activeDays, $developer->name.' active days');
        }
    }

    private function build(int $seed = self::SEED): GeneratedDataset
    {
        return new DatasetBuilder(new SeededRandom($seed))->build();
    }

    private function encode(GeneratedDataset $dataset): string
    {
        return json_encode(
            [$dataset->developerRecords, $dataset->taskRecords, $dataset->commitRecords],
            JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @return list<string>
     */
    private function plantedTaskIds(GeneratedDataset $dataset): array
    {
        $planted = array_filter($dataset->tasks, static fn (PlantedTask $task): bool => 'filler' !== $task->expectation);

        return array_values(array_map(static fn (PlantedTask $task): string => $task->defectId, $planted));
    }

    /**
     * @return list<string>
     */
    private function plantedCommitIds(GeneratedDataset $dataset): array
    {
        $planted = array_filter($dataset->commits, static fn (PlantedCommit $commit): bool => 'filler' !== $commit->expectation);

        return array_values(array_map(static fn (PlantedCommit $commit): string => $commit->defectId, $planted));
    }

    private function findTask(GeneratedDataset $dataset, string $defectId): ?PlantedTask
    {
        foreach ($dataset->tasks as $task) {
            if ($defectId === $task->defectId) {
                return $task;
            }
        }

        return null;
    }

    private function findCommit(GeneratedDataset $dataset, string $defectId): ?PlantedCommit
    {
        foreach ($dataset->commits as $commit) {
            if ($defectId === $commit->defectId) {
                return $commit;
            }
        }

        return null;
    }

    private function findDeveloper(GeneratedDataset $dataset, string $name): ?ExpectedDeveloper
    {
        foreach ($dataset->expected as $developer) {
            if ($name === $developer->name) {
                return $developer;
            }
        }

        return null;
    }
}
