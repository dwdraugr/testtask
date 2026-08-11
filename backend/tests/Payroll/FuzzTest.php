<?php

declare(strict_types=1);

namespace App\Tests\Payroll;

use App\Fixtures\DatasetBuilder;
use App\Fixtures\SeededRandom;
use App\Payroll\PayrollCalculator;
use App\Payroll\Period;
use App\Reader\JsonDataSource;
use App\Reader\JsonDecoder;
use App\Reader\SourceFileException;

use function count;
use function is_string;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_UNICODE;

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

use function sprintf;

/**
 * Batters the calculator with damaged data and checks that the invariants
 * survive.
 *
 * What this is for: the catalogue only contains defects I thought of, and the
 * whole risk of this project is the one I did not. Fuzzing cannot invent a
 * business rule I misread, but it can prove that no input — however mangled —
 * makes a record disappear without being reported, or produces a total that
 * disagrees with the rows above it.
 *
 * Every run is seeded from a constant, so a failure is reproducible rather than
 * a story about something that happened once on somebody's laptop.
 */
#[CoversNothing]
final class FuzzTest extends TestCase
{
    use InvariantAssertions;

    private const int BASE_SEED = 611;
    private const int ROUNDS = 60;

    public function testInvariantsSurviveArbitraryDamage(): void
    {
        $checked = 0;

        for ($round = 0; $round < self::ROUNDS; ++$round) {
            $seed = self::BASE_SEED + $round * 7919;
            $records = $this->damage($seed);

            try {
                $this->check($records);
            } catch (AssertionFailedError $failure) {
                self::fail($this->explain($seed, $records, $failure));
            }

            ++$checked;
        }

        self::assertSame(self::ROUNDS, $checked, 'every mutated dataset was checked');
    }

    /**
     * A malformed file is a different failure from a malformed record: the first
     * must stop the request, the second must be reported. Damaging whole files
     * checks the calculator never mistakes one for the other.
     */
    public function testAWhollyUnreadableFileFailsRatherThanReportingZero(): void
    {
        $dir = $this->write(['devs' => [], 'tasks' => [], 'commits' => []], 'broken');
        file_put_contents($dir.'/tasks.json', '{"not": "a list"}');

        $this->expectException(SourceFileException::class);

        new JsonDataSource(new JsonDecoder(), $dir)->load();
    }

    /**
     * Reordering records must not change the answer — except where the rules say
     * order decides, which is exactly the duplicate rule. So records sharing a
     * key keep their relative order and everything else is shuffled.
     */
    public function testTheAnswerDoesNotDependOnRecordOrder(): void
    {
        $generated = new DatasetBuilder(new SeededRandom(self::BASE_SEED))->build();

        $original = [
            'devs' => $generated->developerRecords,
            'tasks' => $generated->taskRecords,
            'commits' => $generated->commitRecords,
        ];

        $shuffled = [
            'devs' => $original['devs'],
            'tasks' => $this->shuffleKeepingGroups($original['tasks'], 'key', new SeededRandom(4242)),
            'commits' => $this->shuffleKeepingGroups($original['commits'], 'sha', new SeededRandom(4243)),
        ];

        self::assertNotSame($original['tasks'], $shuffled['tasks'], 'the shuffle did nothing');
        self::assertSame(
            $this->calculate($this->write($original, 'order-a'))->toArray(),
            $this->calculate($this->write($shuffled, 'order-b'))->toArray(),
        );
    }

    public function testTheSameInputTwiceGivesTheSameAnswer(): void
    {
        $dir = $this->write($this->damage(self::BASE_SEED), 'determinism');

        self::assertSame(
            $this->calculate($dir)->toArray(),
            $this->calculate($dir)->toArray(),
        );
    }

    /**
     * @param array{devs: list<array<string, mixed>>, tasks: list<array<string, mixed>>, commits: list<array<string, mixed>>} $records
     */
    private function check(array $records): void
    {
        $dir = $this->write($records, 'fuzz');
        $dataset = new JsonDataSource(new JsonDecoder(), $dir)->load();
        $period = Period::fromMonth('2026-07');

        $this->assertPayrollHolds($dataset, $period, new PayrollCalculator(25.0)->calculate($dataset, $period));
    }

    /**
     * Takes the generated dataset and breaks pieces of it at random: fields
     * removed, nulled, retyped, records repeated, timestamps dragged onto the
     * period boundary, vocabulary replaced with things nobody defined.
     *
     * @return array{devs: list<array<string, mixed>>, tasks: list<array<string, mixed>>, commits: list<array<string, mixed>>}
     */
    private function damage(int $seed): array
    {
        $random = new SeededRandom($seed);
        $generated = new DatasetBuilder(new SeededRandom(self::BASE_SEED))->build();

        return [
            // The roster is left intact on purpose: a broken developer is a
            // deliberate hard failure, tested elsewhere, and it would mask
            // everything else here.
            'devs' => $generated->developerRecords,
            'tasks' => $this->damageRecords($generated->taskRecords, $random, $this->taskEdges()),
            'commits' => $this->damageRecords($generated->commitRecords, $random, $this->commitEdges()),
        ];
    }

    /**
     * @param list<array<string, mixed>> $records
     * @param non-empty-list<mixed>      $edgeValues
     *
     * @return list<array<string, mixed>>
     */
    private function damageRecords(array $records, SeededRandom $random, array $edgeValues): array
    {
        $damaged = [];

        foreach ($records as $record) {
            if ($random->chance(70)) {
                $damaged[] = $record;

                continue;
            }

            $damaged[] = $this->mutate($record, $random, $edgeValues);

            if ($random->chance(10)) {
                // A repeat, which the duplicate rules have to notice.
                $damaged[] = $record;
            }
        }

        return $damaged;
    }

    /**
     * @param array<string, mixed>  $record
     * @param non-empty-list<mixed> $edgeValues
     *
     * @return array<string, mixed>
     */
    private function mutate(array $record, SeededRandom $random, array $edgeValues): array
    {
        /** @var list<string> $keys */
        $keys = array_keys($record);

        if ([] === $keys) {
            return $record;
        }

        $key = $random->pick($keys);

        return match ($random->between(1, 5)) {
            1 => array_diff_key($record, [$key => true]),
            2 => [...$record, $key => null],
            3 => [...$record, $key => $random->pick($edgeValues)],
            4 => [...$record, $key => ['unexpected' => 'structure']],
            default => [...$record, $key => $random->pick([true, -1, 0, '', '   ', 'NaN', '2026-99-99'])],
        };
    }

    /**
     * @return non-empty-list<mixed>
     */
    private function taskEdges(): array
    {
        return [
            '2026-07-01T00:00:00Z', '2026-07-31T23:59:59Z', '2026-08-01T00:00:00Z',
            '2026-06-30T23:59:59Z', '2026-08-01T02:00:00+03:00',
            'Done', 'done', 'Rejected', 'Duplicate', "Won't Fix", 'СДЕЛАНО',
            'Ктотоневедомый', '', 999999, -0.5, '2.5',
        ];
    }

    /**
     * @return non-empty-list<mixed>
     */
    private function commitEdges(): array
    {
        return [
            '2026-07-01T00:00:00Z', '2026-08-01T00:00:00Z', '2026-06-15T00:00:00Z',
            'dependabot[bot]', 'abbot', 'IPETROV', 'nobody-at-all',
            'Merge branch "x"', 'Merged the config', '',
        ];
    }

    /**
     * Reduces a failing dataset to something a person can read.
     *
     * Greedy and slow, but only ever runs on failure, and the difference between
     * a 300-record dump and three records is the difference between a bug that
     * gets fixed and one that gets shelved.
     *
     * @param array{devs: list<array<string, mixed>>, tasks: list<array<string, mixed>>, commits: list<array<string, mixed>>} $records
     */
    private function explain(int $seed, array $records, AssertionFailedError $failure): string
    {
        $shrunk = $this->shrink($records);

        return sprintf(
            "%s\n\nseed: %d\nshrunk to %d task(s) and %d commit(s):\n%s",
            $failure->getMessage(),
            $seed,
            count($shrunk['tasks']),
            count($shrunk['commits']),
            json_encode(
                ['tasks' => $shrunk['tasks'], 'commits' => $shrunk['commits']],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
            ),
        );
    }

    /**
     * @param array{devs: list<array<string, mixed>>, tasks: list<array<string, mixed>>, commits: list<array<string, mixed>>} $records
     *
     * @return array{devs: list<array<string, mixed>>, tasks: list<array<string, mixed>>, commits: list<array<string, mixed>>}
     */
    private function shrink(array $records): array
    {
        foreach (['tasks', 'commits'] as $kind) {
            $index = 0;

            while ($index < count($records[$kind])) {
                $candidate = $records;
                array_splice($candidate[$kind], $index, 1);

                if ($this->stillFails($candidate)) {
                    $records = $candidate;

                    continue;
                }

                ++$index;
            }
        }

        return $records;
    }

    /**
     * @param array{devs: list<array<string, mixed>>, tasks: list<array<string, mixed>>, commits: list<array<string, mixed>>} $records
     */
    private function stillFails(array $records): bool
    {
        try {
            $this->check($records);

            return false;
        } catch (AssertionFailedError) {
            return true;
        }
    }

    /**
     * @param list<array<string, mixed>> $records
     *
     * @return list<array<string, mixed>>
     */
    private function shuffleKeepingGroups(array $records, string $idField, SeededRandom $random): array
    {
        $groups = [];

        foreach ($records as $record) {
            $id = $record[$idField] ?? '(none)';
            $groups[is_string($id) ? $id : '(none)'][] = $record;
        }

        $order = array_keys($groups);

        for ($i = count($order) - 1; $i > 0; --$i) {
            $j = $random->between(0, $i);
            [$order[$i], $order[$j]] = [$order[$j], $order[$i]];
        }

        $shuffled = [];

        foreach ($order as $id) {
            foreach ($groups[$id] as $record) {
                $shuffled[] = $record;
            }
        }

        return $shuffled;
    }

    /**
     * @param array{devs: list<array<string, mixed>>, tasks: list<array<string, mixed>>, commits: list<array<string, mixed>>} $records
     */
    private function write(array $records, string $label): string
    {
        $dir = sys_get_temp_dir().'/payroll-fuzz-'.$label;

        if (!is_dir($dir)) {
            mkdir($dir, 0o775, true);
        }

        foreach ($records as $name => $rows) {
            file_put_contents($dir.'/'.$name.'.json', json_encode($rows, JSON_THROW_ON_ERROR));
        }

        return $dir;
    }

    private function calculate(string $dir): \App\Response\PayrollResult
    {
        $dataset = new JsonDataSource(new JsonDecoder(), $dir)->load();

        return new PayrollCalculator(25.0)->calculate($dataset, Period::fromMonth('2026-07'));
    }
}
