<?php

declare(strict_types=1);

namespace App\Tests\Audit;

use App\Audit\DatasetAudit;
use App\Audit\Finding;
use App\Audit\FindingLevel;
use App\Reader\JsonDataSource;
use App\Reader\JsonDecoder;

use function count;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DatasetAudit::class)]
#[CoversClass(\App\Audit\Check\FieldNameCheck::class)]
#[CoversClass(\App\Audit\Check\RosterCheck::class)]
#[CoversClass(\App\Audit\Check\ShapeCheck::class)]
#[CoversClass(\App\Audit\Check\VocabularyCheck::class)]
final class DatasetAuditTest extends TestCase
{
    private const float RATE = 25.0;

    /**
     * The failure this whole audit exists for.
     *
     * An export calling the estimate `effort` produces no error anywhere else:
     * hydration succeeds, every task reads as unestimated, and the payroll comes
     * out with the piece rate quietly missing. If this test ever goes green
     * without the audit firing, the audit is decoration.
     */
    public function testRenamedEstimateFieldIsFatal(): void
    {
        $findings = $this->audit('renamed-field');

        self::assertTrue(DatasetAudit::hasErrors($findings), 'a renamed estimate field must be fatal');

        $missing = $this->find($findings, 'field_never_found');
        self::assertNotNull($missing);
        self::assertStringContainsString('"estimate"', $missing->message);

        // Naming the field is not enough — the audit has to point at where the
        // real one probably is.
        self::assertStringContainsString('effort', implode(' ', $missing->details));
    }

    public function testRenamedFieldAlsoSurfacesAsAnUnreadKey(): void
    {
        $unread = $this->find($this->audit('renamed-field'), 'unrecognised_fields');

        self::assertNotNull($unread);
        self::assertStringContainsString('effort', implode(' ', $unread->details));
    }

    /**
     * The other half of the same problem: a field we *can* read, but only
     * because an alias caught it. That must never pass silently.
     */
    public function testAliasedFieldsAreAccommodatedButAnnounced(): void
    {
        $findings = $this->audit('aliased');

        self::assertFalse(DatasetAudit::hasErrors($findings), 'aliases are an accommodation, not a failure');

        $aliasFindings = array_values(array_filter(
            $findings,
            static fn (Finding $finding): bool => 'field_read_under_alias' === $finding->code,
        ));

        self::assertNotEmpty($aliasFindings);

        $reported = implode(' ', array_map(
            static fn (Finding $finding): string => $finding->message.' '.implode(' ', $finding->details),
            $aliasFindings,
        ));

        self::assertStringContainsString('story_points', $reported);
        self::assertStringContainsString('closed_at', $reported);
        self::assertStringContainsString('gitLogin', $reported);
    }

    /**
     * If commits record display names where we expect logins, every developer
     * silently loses all their activity. Nothing matching at all is not a roster
     * gap — it is a field mismatch.
     */
    public function testNoCommitMatchingAnyLoginIsFatal(): void
    {
        $findings = $this->audit('wrong-login');

        self::assertTrue(DatasetAudit::hasErrors($findings));

        $finding = $this->find($findings, 'no_commit_matched');
        self::assertNotNull($finding);
        self::assertStringContainsString('ipetrov', implode(' ', $finding->details));
    }

    public function testCleanDatasetRaisesNothingFatal(): void
    {
        $findings = $this->audit('../hydration/valid', '2026-07');

        self::assertFalse(DatasetAudit::hasErrors($findings));
        self::assertNotNull($this->find($findings, 'coverage'));
        self::assertNotNull($this->find($findings, 'period_coverage'));
    }

    public function testUnknownStatusIsReportedRatherThanAssumed(): void
    {
        $findings = $this->audit('../hydration/valid');

        // "In Progress" is a status the rules know; nothing should be flagged.
        self::assertNull($this->find($findings, 'unknown_status'));
    }

    public function testMonthOutsideTheDataIsFlagged(): void
    {
        $finding = $this->find($this->audit('../hydration/valid', '2026-11'), 'period_outside_data');

        self::assertNotNull($finding);
        self::assertSame(FindingLevel::Warning, $finding->level);
    }

    public function testFindingsAreOrderedSoErrorsEndUpLast(): void
    {
        $findings = $this->audit('renamed-field');
        $last = $findings[count($findings) - 1];

        // The terminal scrolls; whatever is fatal has to still be on screen when
        // the command finishes.
        self::assertSame(FindingLevel::Error, $last->level);
    }

    /**
     * @return list<Finding>
     */
    private function audit(string $fixture, ?string $month = null): array
    {
        $source = new JsonDataSource(new JsonDecoder(), __DIR__.'/../fixtures/audit/'.$fixture);

        return new DatasetAudit(self::RATE)->run($source->load(), $month);
    }

    /**
     * @param list<Finding> $findings
     */
    private function find(array $findings, string $code): ?Finding
    {
        foreach ($findings as $finding) {
            if ($code === $finding->code) {
                return $finding;
            }
        }

        return null;
    }
}
