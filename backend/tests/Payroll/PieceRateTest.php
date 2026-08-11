<?php

declare(strict_types=1);

namespace App\Tests\Payroll;

use App\Payroll\PayrollCalculator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Rules 1 and 5: piece pay is story points times $25, and the payout is that
 * plus the fixed salary from devs.json.
 *
 * Every number below was worked out from the assignment by hand.
 */
#[CoversClass(PayrollCalculator::class)]
final class PieceRateTest extends TestCase
{
    public function testPiecePayIsPointsTimesTwentyFiveDollars(): void
    {
        // 5 + 3 + 5 = 13 points. 13 × $25 = $325.00.
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withTask('PAY-1', 'Иван Петров', 5.0)
            ->withTask('PAY-2', 'Иван Петров', 3.0)
            ->withTask('PAY-3', 'Иван Петров', 5.0)
            ->calculate();

        $row = $result->developers[0];

        self::assertSame(3, $row->tasks);
        self::assertSame(13.0, $row->points);
        self::assertSame(325.0, $row->piece);
    }

    public function testTotalIsTheFixedSalaryPlusThePiecePay(): void
    {
        // $4000 fixed + 13 × $25 = $4325.00.
        $row = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withTask('PAY-1', 'Иван Петров', 8.0)
            ->withTask('PAY-2', 'Иван Петров', 5.0)
            ->calculate()
            ->developers[0];

        self::assertSame(4000.0, $row->fixed);
        self::assertSame(325.0, $row->piece);
        self::assertSame(4325.0, $row->total);
    }

    /**
     * The most expensive way to be wrong: a developer who closed nothing is not
     * absent from the payroll, they are owed their salary.
     */
    public function testADeveloperWithNoActivityIsStillPaidTheirSalary(): void
    {
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withDeveloper('Динара Юсупова', 'dyusupova', 4100.0)
            ->withTask('PAY-1', 'Иван Петров', 4.0)
            ->calculate();

        self::assertCount(2, $result->developers);

        $dinara = $result->developers[1];

        self::assertSame('Динара Юсупова', $dinara->name);
        self::assertSame(0, $dinara->tasks);
        self::assertSame(0.0, $dinara->points);
        self::assertSame(0.0, $dinara->piece);
        self::assertSame(4100.0, $dinara->total);
    }

    /**
     * A half point is fifty cents. Rounding the points first would lose it, and
     * losing it on every imputed task is how a spreadsheet drifts.
     */
    public function testFractionalPointsAreNotRoundedAwayBeforeBeingPaid(): void
    {
        // 2.5 + 0.5 = 3 points exactly, but neither task is a whole number.
        $row = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withTask('PAY-1', 'Иван Петров', 2.5)
            ->withTask('PAY-2', 'Иван Петров', 0.5)
            ->calculate()
            ->developers[0];

        self::assertSame(3.0, $row->points);
        self::assertSame(75.0, $row->piece);
    }

    public function testASingleFractionalTaskIsPaidToTheCent(): void
    {
        // 2.5 × $25 = $62.50.
        $row = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withTask('PAY-1', 'Иван Петров', 2.5)
            ->calculate()
            ->developers[0];

        self::assertSame(62.5, $row->piece);
        self::assertSame(4062.5, $row->total);
    }

    public function testTotalsAreTheSumOfEveryRow(): void
    {
        // Иван 4 points, Мария 6 points. 10 × $25 = $250; fixed $4000 + $4500.
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withDeveloper('Мария Соколова', 'msokolova', 4500.0)
            ->withTask('PAY-1', 'Иван Петров', 4.0)
            ->withTask('PAY-2', 'Мария Соколова', 6.0)
            ->calculate();

        self::assertSame(2, $result->totals->tasks);
        self::assertSame(10.0, $result->totals->points);
        self::assertSame(250.0, $result->totals->piece);
        self::assertSame(8500.0, $result->totals->fixed);
        self::assertSame(8750.0, $result->totals->total);
    }
}
