<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Controller\PayrollController;

use function count;

use const JSON_THROW_ON_ERROR;

use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The endpoint's own contract: status codes, response shape, and the guarantee
 * that the footer agrees with the column above it.
 *
 * The rules themselves are tested without a kernel; what is checked here is the
 * thin layer that turns a query string into a period and a result into JSON.
 */
#[CoversClass(PayrollController::class)]
final class PayrollEndpointTest extends WebTestCase
{
    public function testReturnsThePayrollForAValidMonth(): void
    {
        $payload = $this->request('/api/payroll?month=2026-07');

        self::assertResponseIsSuccessful();
        self::assertSame('2026-07', $payload['month'] ?? null);
        self::assertArrayHasKey('totals', $payload);
        self::assertArrayHasKey('developers', $payload);
        self::assertArrayHasKey('excluded', $payload);
        self::assertArrayHasKey('imputed', $payload);
        self::assertArrayHasKey('warnings', $payload);
    }

    public function testEveryDeveloperRowCarriesTheColumnsTheScreenNeeds(): void
    {
        $developers = $this->request('/api/payroll?month=2026-07')['developers'] ?? null;

        self::assertIsArray($developers);
        self::assertNotEmpty($developers);

        foreach ($developers as $row) {
            self::assertIsArray($row);

            foreach (['name', 'tasks', 'points', 'piece', 'fixed', 'total', 'activeDays', 'commits'] as $column) {
                self::assertArrayHasKey($column, $row);
            }
        }
    }

    /**
     * The failure this service exists to remove: a footer that disagrees with the
     * rows it sums.
     */
    public function testTotalsEqualTheSumOfTheRows(): void
    {
        $payload = $this->request('/api/payroll?month=2026-07');
        $developers = $this->arrayAt($payload, 'developers');
        $totals = $this->arrayAt($payload, 'totals');

        foreach (['tasks', 'points', 'piece', 'fixed', 'total'] as $column) {
            $sum = 0.0;

            foreach ($developers as $row) {
                self::assertIsArray($row);
                $sum += $this->numberAt($row, $column);
            }

            self::assertEqualsWithDelta($this->numberAt($totals, $column), $sum, 0.001, $column);
        }
    }

    /**
     * Every group's count has to equal the records it lists, or the report is
     * summarising something other than what it shows.
     */
    public function testExclusionGroupsCountWhatTheyList(): void
    {
        $excluded = $this->arrayAt($this->request('/api/payroll?month=2026-07'), 'excluded');

        $total = 0;

        foreach (['tasks', 'commits'] as $kind) {
            $section = $this->arrayAt($excluded, $kind);
            $sectionCount = 0;

            foreach ($this->arrayAt($section, 'reasons') as $group) {
                self::assertIsArray($group);

                $items = $this->arrayAt($group, 'items');
                $code = $this->stringAt($group, 'code');

                self::assertSame((float) count($items), $this->numberAt($group, 'count'), $code.' count');
                self::assertNotEmpty($items, 'empty groups must be omitted, not reported as zero');

                $sectionCount += count($items);
            }

            self::assertSame((float) $sectionCount, $this->numberAt($section, 'count'), $kind.' section count');
            $total += $sectionCount;
        }

        self::assertSame((float) $total, $this->numberAt($excluded, 'totalCount'));
    }

    /**
     * Withholding a task withholds an amount, and saying so is the point of the
     * report. Commits carry no amount, because money is not the axis there.
     */
    public function testTaskGroupsReportMoneyAndCommitGroupsDoNot(): void
    {
        $excluded = $this->arrayAt($this->request('/api/payroll?month=2026-07'), 'excluded');

        foreach ($this->arrayAt($this->arrayAt($excluded, 'tasks'), 'reasons') as $group) {
            self::assertIsArray($group);
            self::assertArrayHasKey('amount', $this->arrayAt($group, 'impact'));
        }

        foreach ($this->arrayAt($this->arrayAt($excluded, 'commits'), 'reasons') as $group) {
            self::assertIsArray($group);
            self::assertArrayNotHasKey('impact', $group);
        }
    }

    public function testAMonthWithNoActivityStillPaysEveryone(): void
    {
        $payload = $this->request('/api/payroll?month=2026-09');

        $totals = $this->arrayAt($payload, 'totals');

        self::assertResponseIsSuccessful();
        self::assertSame(0.0, $this->numberAt($totals, 'tasks'));
        self::assertSame(0.0, $this->numberAt($totals, 'piece'));
        self::assertNotEmpty($this->arrayAt($payload, 'developers'), 'a quiet month is not an empty payroll');
        self::assertGreaterThan(0.0, $this->numberAt($totals, 'fixed'));
    }

    public function testRejectsAMonthThatDoesNotExist(): void
    {
        $this->request('/api/payroll?month=2026-13');

        self::assertResponseStatusCodeSame(400);
    }

    public function testRejectsAMalformedMonth(): void
    {
        $this->request('/api/payroll?month=july');

        self::assertResponseStatusCodeSame(400);
    }

    public function testRejectsAMissingMonth(): void
    {
        $payload = $this->request('/api/payroll');

        self::assertResponseStatusCodeSame(400);
        self::assertArrayHasKey('error', $payload);
    }

    /**
     * The response arrives as mixed and the strict analyser is right to insist
     * on that: a test that reaches blindly into a payload can pass while the
     * shape underneath it drifts.
     *
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    private function arrayAt(array $data, string|int $key): array
    {
        self::assertArrayHasKey($key, $data);
        $value = $data[$key];
        self::assertIsArray($value);

        return $value;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function numberAt(array $data, string $key): float
    {
        self::assertArrayHasKey($key, $data);
        $value = $data[$key];
        self::assertIsNumeric($value);

        return (float) $value;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function stringAt(array $data, string $key): string
    {
        self::assertArrayHasKey($key, $data);
        $value = $data[$key];
        self::assertIsString($value);

        return $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function request(string $uri): array
    {
        $client = static::createClient();
        $client->request('GET', $uri);

        $content = $client->getResponse()->getContent();
        self::assertIsString($content);

        /** @var array<string, mixed> $payload */
        $payload = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        return $payload;
    }
}
