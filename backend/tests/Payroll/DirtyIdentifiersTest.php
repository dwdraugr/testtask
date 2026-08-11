<?php

declare(strict_types=1);

namespace App\Tests\Payroll;

use App\Payroll\Exclusion\TaskExclusionReason;
use App\Payroll\PayrollCalculator;
use App\Payroll\Period;
use App\Reader\JsonDataSource;
use App\Reader\JsonDecoder;
use App\Reader\SourceFileException;

use const JSON_THROW_ON_ERROR;

use Normalizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Defects in the identifiers themselves, and in the roster.
 *
 * Every case here was found by review after the rest of the suite was green,
 * and every one of them produced a wrong payment silently — the counts balanced,
 * `excluded` was empty, and the figures were simply wrong. That combination is
 * the worst failure this project can have, so each is pinned here.
 *
 * These go through the JSON boundary rather than building models directly:
 * normalisation happens on the way in, and testing past it would prove nothing.
 */
#[CoversClass(PayrollCalculator::class)]
final class DirtyIdentifiersTest extends TestCase
{
    /**
     * The most expensive defect found: an ordinary export artefact — a person
     * re-added after a rename — paid the salary twice with nothing reported.
     */
    public function testARepeatedRosterRowIsRefusedRatherThanPaidTwice(): void
    {
        $this->expectException(SourceFileException::class);
        $this->expectExceptionMessageMatches('/share the name/');

        $this->calculate(
            [$this->dev('Иван Петров', 'ipetrov'), $this->dev('Иван Петров', 'ipetrov')],
            [$this->task('PAY-1', 10.0)],
        );
    }

    public function testTwoPeopleUnderOneLoginAreRefused(): void
    {
        $this->expectException(SourceFileException::class);
        $this->expectExceptionMessageMatches('/share the login/');

        $this->calculate(
            [$this->dev('Иван Петров', 'shared'), $this->dev('Анна Белова', 'shared')],
            [],
        );
    }

    public function testTheRepeatIsCaughtEvenWhenTheSpellingDiffers(): void
    {
        $this->expectException(SourceFileException::class);

        $this->calculate(
            [$this->dev('Пётр Ковалёв', 'pkovalev'), $this->dev('петр ковалев', 'pkovalev2')],
            [],
        );
    }

    /**
     * `PAY-1` and `pay-1` are one task in every tracker there is. Paid twice,
     * nothing is excluded, so no report would ever mention it.
     */
    public function testTaskKeysDifferingOnlyByCaseArePaidOnce(): void
    {
        $result = $this->calculate(
            [$this->dev('Иван Петров', 'ipetrov')],
            [$this->task('PAY-1', 8.0), $this->task('pay-1', 8.0)],
        );

        self::assertSame(1, $result->totals->tasks);
        self::assertSame(8.0, $result->totals->points);
        self::assertSame(TaskExclusionReason::DuplicateKey->value, $result->excluded->taskGroups[0]->code);
    }

    /**
     * A task closed in June, reopened, and closed again in July exports as two
     * records under one key. Taking whichever came first pays nothing for work
     * that was demonstrably done — the same mistake the project refuses to make
     * over a bad timestamp.
     */
    public function testAReopenedTaskIsPaidWhicheverOrderTheRecordsArriveIn(): void
    {
        $june = $this->task('PAY-1', 8.0, resolvedAt: '2026-06-20T12:00:00Z');
        $july = $this->task('PAY-1', 8.0);

        $unpayableFirst = $this->calculate([$this->dev('Иван Петров', 'ipetrov')], [$june, $july]);
        $payableFirst = $this->calculate([$this->dev('Иван Петров', 'ipetrov')], [$july, $june]);

        self::assertSame(200.0, $unpayableFirst->totals->piece);
        self::assertSame(200.0, $payableFirst->totals->piece, 'the answer must not depend on export order');
    }

    public function testTwoPayableRecordsUnderOneKeyStillPayOnce(): void
    {
        $result = $this->calculate(
            [$this->dev('Иван Петров', 'ipetrov')],
            [$this->task('PAY-1', 4.0), $this->task('PAY-1', 13.0)],
        );

        // First wins when both could be paid, so file order breaks the tie only.
        self::assertSame(1, $result->totals->tasks);
        self::assertSame(4.0, $result->totals->points);
    }

    /**
     * A repeat is not a second task, so it does not get a second vote in the
     * median either. Three copies of one estimate would otherwise drag the
     * median towards whatever happened to be duplicated.
     */
    public function testRepeatedRecordsDoNotVoteInTheMedian(): void
    {
        $result = $this->calculate(
            [$this->dev('Иван Петров', 'ipetrov')],
            [
                $this->task('DUP', 100.0),
                $this->task('DUP', 100.0),
                $this->task('DUP', 100.0),
                $this->task('LOW', 1.0),
                $this->task('NONE', null),
            ],
        );

        // Population is [1, 100] → median 50.5, not [1, 100, 100, 100] → 100.
        self::assertSame(151.5, $result->totals->points);
    }

    public function testTaskTypesDifferingOnlyByCaseShareOneMedian(): void
    {
        $result = $this->calculate(
            [$this->dev('Иван Петров', 'ipetrov')],
            [
                $this->task('T1', 3.0, type: 'Bug'),
                $this->task('T2', 5.0, type: 'Bug'),
                $this->task('T3', null, type: 'bug'),
            ],
        );

        // 3 + 5 + median 4 = 12. Split populations would leave "bug" with no
        // median at all and withhold the payment.
        self::assertSame(12.0, $result->totals->points);
        self::assertSame([], $result->excluded->taskGroups);
    }

    /**
     * The same name in decomposed form: "й" as и + U+0306. Identical to a reader,
     * a different string to PHP, and the mismatch withholds the payment.
     */
    public function testAnAssigneeInDecomposedUnicodeStillMatches(): void
    {
        $decomposed = Normalizer::normalize('Алексей Зайцев', Normalizer::FORM_D);
        self::assertIsString($decomposed);
        self::assertNotSame('Алексей Зайцев', $decomposed, 'the fixture must actually differ');

        $result = $this->calculate(
            [['name' => 'Алексей Зайцев', 'login' => 'azaitsev', 'fixed' => 4000]],
            [[
                'key' => 'PAY-1', 'project' => 'PAY', 'type' => 'Task', 'status' => 'Done',
                'estimate' => 4, 'assignee' => $decomposed,
                'inProgressAt' => '2026-07-01T09:00:00Z', 'resolvedAt' => '2026-07-10T12:00:00Z',
            ]],
        );

        self::assertSame(1, $result->totals->tasks);
        self::assertSame(100.0, $result->totals->piece);
    }

    public function testCommitHashesDifferingOnlyByCaseCountOnce(): void
    {
        $result = $this->calculate(
            [$this->dev('Иван Петров', 'ipetrov')],
            [],
            [
                ['sha' => 'ABC123D', 'author' => 'ipetrov', 'repo' => 'r', 'branch' => 'main', 'date' => '2026-07-05T10:00:00Z', 'message' => 'x'],
                ['sha' => 'abc123d', 'author' => 'ipetrov', 'repo' => 'r', 'branch' => 'main', 'date' => '2026-07-06T10:00:00Z', 'message' => 'x'],
            ],
        );

        self::assertSame(1, $result->developers[0]->commits);
        self::assertSame(1, $result->developers[0]->activeDays);
    }

    /**
     * @param list<array<string, mixed>> $devs
     * @param list<array<string, mixed>> $tasks
     * @param list<array<string, mixed>> $commits
     */
    private function calculate(array $devs, array $tasks, array $commits = []): \App\Response\PayrollResult
    {
        $dir = sys_get_temp_dir().'/payroll-identifiers-'.md5(serialize([$devs, $tasks, $commits]));

        if (!is_dir($dir)) {
            mkdir($dir, 0o775, true);
        }

        foreach (['devs' => $devs, 'tasks' => $tasks, 'commits' => $commits] as $name => $records) {
            file_put_contents($dir.'/'.$name.'.json', json_encode($records, JSON_THROW_ON_ERROR));
        }

        $dataset = new JsonDataSource(new JsonDecoder(), $dir)->load();

        return new PayrollCalculator(25.0)->calculate($dataset, Period::fromMonth('2026-07'));
    }

    /**
     * @return array<string, mixed>
     */
    private function dev(string $name, string $login): array
    {
        return ['name' => $name, 'login' => $login, 'fixed' => 4000];
    }

    /**
     * @return array<string, mixed>
     */
    private function task(
        string $key,
        ?float $estimate,
        string $status = 'Done',
        string $resolvedAt = '2026-07-10T12:00:00Z',
        string $type = 'Task',
    ): array {
        return [
            'key' => $key,
            'project' => 'PAY',
            'type' => $type,
            'status' => $status,
            'estimate' => $estimate,
            'assignee' => 'Иван Петров',
            'inProgressAt' => '2026-07-01T09:00:00Z',
            'resolvedAt' => $resolvedAt,
        ];
    }
}
