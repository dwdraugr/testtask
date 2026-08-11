<?php

declare(strict_types=1);

namespace App\Tests\Payroll;

use App\Payroll\PayrollCalculator;
use App\Payroll\Period;
use App\Reader\ReadObservations;
use App\Reader\SourceObservations;
use App\Record\Commit;
use App\Record\Dataset;
use App\Record\Developer;
use App\Record\Task;
use App\Response\PayrollResult;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Builds a payroll out of a handful of records stated in the test itself.
 *
 * The catalogue tests compare the calculator against a generator; both were
 * written by the same author, so a misreading of the assignment would survive
 * that comparison intact. These scenarios exist to be read against the
 * assignment text: every figure in them was worked out by hand, from the rules
 * as written, and nothing in the production code contributed to it.
 *
 * Records are built in memory rather than through JSON because hydration is
 * covered elsewhere; what is under test here is arithmetic and judgement.
 */
final class PayrollScenario
{
    private const float RATE = 25.0;

    /** @var list<Developer> */
    private array $developers = [];

    /** @var list<Task> */
    private array $tasks = [];

    /** @var list<Commit> */
    private array $commits = [];

    public static function forJuly(): self
    {
        return new self();
    }

    public function withDeveloper(string $name, string $login, float $fixed): self
    {
        $this->developers[] = new Developer($name, $login, $fixed);

        return $this;
    }

    public function withTask(
        string $key,
        string $assignee,
        ?float $estimate = 5.0,
        string $status = 'Done',
        ?string $resolvedAt = '2026-07-15T12:00:00Z',
        string $type = 'Task',
        ?string $inProgressAt = '2026-07-10T09:00:00Z',
    ): self {
        $this->tasks[] = new Task(
            $key,
            'PAY',
            $type,
            $status,
            $estimate,
            '' === $assignee ? null : $assignee,
            $this->moment($inProgressAt),
            $this->moment($resolvedAt),
        );

        return $this;
    }

    public function withCommit(string $sha, string $author, string $date, string $message = 'Ordinary work'): self
    {
        $this->commits[] = new Commit($sha, $author, 'payroll', 'main', $this->moment($date) ?? new DateTimeImmutable(), $message);

        return $this;
    }

    public function calculate(string $month = '2026-07'): PayrollResult
    {
        $dataset = new Dataset(
            $this->developers,
            $this->tasks,
            $this->commits,
            [],
            new SourceObservations(new ReadObservations(), new ReadObservations(), new ReadObservations()),
        );

        return new PayrollCalculator(self::RATE)->calculate($dataset, Period::fromMonth($month));
    }

    private function moment(?string $value): ?DateTimeImmutable
    {
        return null === $value ? null : new DateTimeImmutable($value)->setTimezone(new DateTimeZone('UTC'));
    }
}
