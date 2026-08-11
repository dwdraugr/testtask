<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Reader\JsonDataSource;
use App\Reader\JsonDecoder;
use App\Reader\SourceFileException;
use App\Record\Dataset;
use App\Record\MalformedRecord;
use App\Record\RecordSource;
use App\Record\Task;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(JsonDataSource::class)]
#[CoversClass(JsonDecoder::class)]
final class JsonDataSourceTest extends TestCase
{
    public function testHydratesWellFormedRecords(): void
    {
        $dataset = $this->load('valid');

        self::assertCount(2, $dataset->developers);
        self::assertCount(3, $dataset->tasks);
        self::assertCount(2, $dataset->commits);
        self::assertSame([], $dataset->malformed);

        self::assertSame('Иван Петров', $dataset->developers[0]->name);
        self::assertSame('ipetrov', $dataset->developers[0]->login);
        self::assertSame(4000.0, $dataset->developers[0]->fixedSalary);
    }

    public function testNormalisesTimestampsToUtc(): void
    {
        $dataset = $this->load('valid');

        // Written as 2026-07-31T23:00:00+03:00, which is 20:00 UTC the same day.
        // Getting this wrong would move a task across a period boundary.
        self::assertSame('2026-07-31T20:00:00+00:00', $dataset->tasks[1]->resolvedAt?->format('c'));

        // Written as 2026-07-06T23:40:00-05:00, which is the *next* day in UTC.
        self::assertSame('2026-07-07T04:40:00+00:00', $dataset->commits[1]->date->format('c'));
        self::assertSame('2026-07-07', $dataset->commits[1]->day());
    }

    public function testAcceptsNumericStringsAndNullEstimates(): void
    {
        $dataset = $this->load('valid');

        // A tracker export writing "3" instead of 3 is a formatting quirk, not
        // a reason to withhold pay.
        self::assertSame(3.0, $dataset->tasks[1]->estimate);
        self::assertNull($dataset->tasks[2]->estimate);
        self::assertNull($dataset->tasks[2]->resolvedAt);
    }

    public function testMalformedTaskIsReportedRatherThanFatal(): void
    {
        $dataset = $this->load('dirty');

        // Three of five tasks survive; the other two are reported.
        self::assertCount(3, $dataset->tasks);
        self::assertSame(['PAY-10', 'PAY-12', 'PAY-14'], array_map(
            static fn (Task $task): string => $task->key,
            $dataset->tasks,
        ));

        $taskFailures = array_values(array_filter(
            $dataset->malformed,
            static fn (MalformedRecord $record): bool => RecordSource::Tasks === $record->source,
        ));

        self::assertCount(2, $taskFailures);
        self::assertSame('PAY-11', $taskFailures[0]->id);
        self::assertStringContainsString('status', $taskFailures[0]->detail);
        self::assertSame('PAY-13', $taskFailures[1]->id);
        self::assertStringContainsString('ISO-8601', $taskFailures[1]->detail);
    }

    public function testUnparseableEstimateIsAMalformedFieldNotASilentZero(): void
    {
        $dataset = $this->load('dirty');

        // "not a number" must not become 0.0 — that would quietly pay nothing
        // for a task that is otherwise payable. It survives hydration with a
        // null estimate so the median can be substituted instead.
        $paidTask = $dataset->tasks[1];

        self::assertSame('PAY-12', $paidTask->key);
        self::assertNull($paidTask->estimate);
        self::assertFalse($paidTask->hasUsableEstimate());
    }

    public function testMalformedCommitIsReportedRatherThanFatal(): void
    {
        $dataset = $this->load('dirty');

        self::assertCount(1, $dataset->commits);
        self::assertSame('c0ffee1', $dataset->commits[0]->sha);

        $commitFailures = array_values(array_filter(
            $dataset->malformed,
            static fn (MalformedRecord $record): bool => RecordSource::Commits === $record->source,
        ));

        self::assertCount(2, $commitFailures);
        self::assertSame('badd47e', $commitFailures[0]->id);
        // The record carrying no sha at all still has to be nameable.
        self::assertSame('(unidentified)', $commitFailures[1]->id);
    }

    public function testBrokenDeveloperFailsLoudly(): void
    {
        // A dropped task costs one payment and leaves a visible exclusion. A
        // dropped developer costs a whole salary and leaves no row at all, so
        // this is the one hydration failure that must stop the request.
        $this->expectException(SourceFileException::class);
        $this->expectExceptionMessageMatches('/devs\.json record 1 \("Мария Соколова"\)/');

        $this->load('broken-devs');
    }

    public function testMissingDataDirectoryFailsLoudly(): void
    {
        $this->expectException(SourceFileException::class);
        $this->expectExceptionMessageMatches('/missing or unreadable/');

        $this->load('does-not-exist');
    }

    private function load(string $fixture): Dataset
    {
        $source = new JsonDataSource(new JsonDecoder(), __DIR__.'/../fixtures/hydration/'.$fixture);

        return $source->load();
    }
}
