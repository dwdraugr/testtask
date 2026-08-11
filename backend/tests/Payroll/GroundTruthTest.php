<?php

declare(strict_types=1);

namespace App\Tests\Payroll;

use App\Fixtures\DatasetBuilder;
use App\Fixtures\ExpectedDeveloper;
use App\Fixtures\GeneratedDataset;
use App\Fixtures\Outcome;
use App\Fixtures\SeededRandom;
use App\Payroll\PayrollCalculator;
use App\Payroll\Period;
use App\Reader\JsonDataSource;
use App\Reader\JsonDecoder;
use App\Record\Dataset;

use function count;

use const JSON_THROW_ON_ERROR;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Runs the calculator over the generated dataset and compares every figure with
 * what the catalogue said it should be.
 *
 * The two sides are independent implementations of the same rules: the catalogue
 * declares outcomes record by record, the calculator derives them from the JSON.
 * Agreement is evidence. It is not proof — both were written by the same author,
 * so a misreading of the assignment would survive. That is what the hand-written
 * scenario tests are for; this one catches the drift between the rules as stated
 * and the rules as implemented.
 */
#[CoversClass(PayrollCalculator::class)]
final class GroundTruthTest extends TestCase
{
    private const int SEED = 20260711;

    public function testEveryDeveloperRowMatchesTheCatalogue(): void
    {
        $generated = $this->generate();
        $result = $this->calculate($generated);

        foreach ($result->developers as $row) {
            $expected = $this->expectationFor($generated, $row->name);

            self::assertNotNull($expected, $row->name.' is missing from the expectations');
            self::assertSame($expected->tasks, $row->tasks, $row->name.': task count');
            self::assertSame($expected->points, $row->points, $row->name.': points');
            self::assertSame($expected->piece, $row->piece, $row->name.': piece');
            self::assertSame($expected->fixed, $row->fixed, $row->name.': fixed');
            self::assertSame($expected->total, $row->total, $row->name.': total');
            self::assertSame($expected->commits, $row->commits, $row->name.': commits');
            self::assertSame($expected->activeDays, $row->activeDays, $row->name.': active days');
        }

        self::assertCount(count($generated->expected), $result->developers);
    }

    /**
     * Every exclusion, record by record and reason by reason.
     *
     * Compared as whole multisets rather than record by record, because the two
     * duplicate cases deliberately share a key: asking "does this key appear in
     * the exclusions?" cannot distinguish the copy that was paid from the one
     * that was not. Comparing the full set of (record, reason) pairs settles both
     * at once, and also catches a pair of records that swapped classifications
     * and cancelled out in the totals.
     */
    public function testEveryTaskExclusionMatchesTheCatalogue(): void
    {
        $generated = $this->generate();
        $result = $this->calculate($generated);

        $expected = [];

        foreach ($generated->tasks as $task) {
            if (Outcome::Counted !== $task->outcome) {
                $expected[] = $task->reportedAs().' => '.($task->reason ?? 'malformed_record');
            }
        }

        $actual = [];

        foreach ($result->excluded->taskGroups as $group) {
            foreach ($group->items as $item) {
                $actual[] = $item->id.' => '.$group->code;
            }
        }

        sort($expected);
        sort($actual);

        self::assertSame($expected, $actual);
    }

    public function testEveryCommitExclusionMatchesTheCatalogue(): void
    {
        $generated = $this->generate();
        $result = $this->calculate($generated);

        $expected = [];

        foreach ($generated->commits as $commit) {
            if (Outcome::Counted !== $commit->outcome) {
                $expected[] = $commit->sha.' => '.($commit->reason ?? 'malformed_record');
            }
        }

        $actual = [];

        foreach ($result->excluded->commitGroups as $group) {
            foreach ($group->items as $item) {
                $actual[] = $item->id.' => '.$group->code;
            }
        }

        sort($expected);
        sort($actual);

        self::assertSame($expected, $actual);
    }

    public function testTheImputedTasksAreExactlyTheOnesTheCatalogueMarked(): void
    {
        $generated = $this->generate();
        $result = $this->calculate($generated);

        $expected = [];

        foreach ($generated->tasks as $task) {
            if ($task->imputed && Outcome::Counted === $task->outcome) {
                $expected[] = $task->key;
            }
        }

        $actual = array_column($result->excluded->imputed, 'id');

        sort($expected);
        sort($actual);

        self::assertSame($expected, $actual);
    }

    /**
     * The dataset contains exactly one task whose dates cannot both be true. If
     * a second appears, the filler has drifted — and a warning that fires on
     * ordinary records tells nobody anything.
     */
    public function testOnlyTheDeliberatelyImpossibleTaskWarns(): void
    {
        $warnings = $this->calculate($this->generate())->excluded->warnings;

        self::assertCount(1, $warnings);
        self::assertSame('resolved_before_started', $warnings[0]['code']);
    }

    public function testTotalsAreTheSumOfTheRows(): void
    {
        $result = $this->calculate($this->generate());

        $tasks = 0;
        $piece = 0.0;

        foreach ($result->developers as $row) {
            $tasks += $row->tasks;
            $piece += $row->piece;
        }

        self::assertSame($tasks, $result->totals->tasks);
        self::assertSame(round($piece, 2), $result->totals->piece);
    }

    private function generate(): GeneratedDataset
    {
        return new DatasetBuilder(new SeededRandom(self::SEED))->build();
    }

    /**
     * Written to a temporary directory and read back through the real data
     * source, so hydration is part of what is being checked rather than bypassed.
     */
    private function calculate(GeneratedDataset $generated): \App\Response\PayrollResult
    {
        $dir = sys_get_temp_dir().'/payroll-ground-truth-'.self::SEED;

        if (!is_dir($dir)) {
            mkdir($dir, 0o775, true);
        }

        foreach (['devs' => $generated->developerRecords, 'tasks' => $generated->taskRecords, 'commits' => $generated->commitRecords] as $name => $records) {
            file_put_contents($dir.'/'.$name.'.json', json_encode($records, JSON_THROW_ON_ERROR));
        }

        $dataset = new JsonDataSource(new JsonDecoder(), $dir)->load();

        return new PayrollCalculator(25.0)->calculate($dataset, Period::fromMonth('2026-07'));
    }

    private function expectationFor(GeneratedDataset $generated, string $name): ?ExpectedDeveloper
    {
        foreach ($generated->expected as $developer) {
            if ($name === $developer->name) {
                return $developer;
            }
        }

        return null;
    }
}
