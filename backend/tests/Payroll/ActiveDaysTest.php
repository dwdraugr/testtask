<?php

declare(strict_types=1);

namespace App\Tests\Payroll;

use App\Payroll\Exclusion\CommitExclusionReason;
use App\Payroll\PayrollCalculator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Rule 6: active days are the distinct calendar days inside the period on which
 * a person committed, matched from git login to tracker name through devs.json.
 *
 * Half of these check the opposite of what a filter is usually tested for —
 * that ordinary commits survive. Activity does not affect pay, so an
 * over-eager filter costs nobody money and is correspondingly easy to ship.
 */
#[CoversClass(PayrollCalculator::class)]
final class ActiveDaysTest extends TestCase
{
    public function testSeveralCommitsOnOneDayAreOneActiveDay(): void
    {
        $row = PayrollScenario::forJuly()
            ->withDeveloper('Мария Соколова', 'msokolova', 4500.0)
            ->withCommit('aaa1', 'msokolova', '2026-07-09T09:15:00Z')
            ->withCommit('aaa2', 'msokolova', '2026-07-09T11:40:00Z')
            ->withCommit('aaa3', 'msokolova', '2026-07-09T14:05:00Z')
            ->withCommit('aaa4', 'msokolova', '2026-07-09T18:30:00Z')
            ->calculate()
            ->developers[0];

        self::assertSame(4, $row->commits);
        self::assertSame(1, $row->activeDays);
    }

    public function testDistinctDaysCountSeparately(): void
    {
        $row = PayrollScenario::forJuly()
            ->withDeveloper('Мария Соколова', 'msokolova', 4500.0)
            ->withCommit('bbb1', 'msokolova', '2026-07-09T09:00:00Z')
            ->withCommit('bbb2', 'msokolova', '2026-07-10T09:00:00Z')
            ->withCommit('bbb3', 'msokolova', '2026-07-11T09:00:00Z')
            ->calculate()
            ->developers[0];

        self::assertSame(3, $row->commits);
        self::assertSame(3, $row->activeDays);
    }

    /**
     * Late on the 22nd where the developer sits, early on the 23rd in UTC. The
     * day has to follow the same clock the period does, or the two rules
     * disagree about what a day is.
     */
    public function testTheActiveDayFollowsUtc(): void
    {
        $row = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withCommit('ccc1', 'ipetrov', '2026-07-22T23:30:00-05:00')
            ->withCommit('ccc2', 'ipetrov', '2026-07-23T10:00:00Z')
            ->calculate()
            ->developers[0];

        self::assertSame(2, $row->commits);
        self::assertSame(1, $row->activeDays, 'both commits land on 23 July in UTC');
    }

    public function testARepeatedHashIsCountedOnce(): void
    {
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withCommit('ddd1', 'ipetrov', '2026-07-13T10:00:00Z')
            ->withCommit('ddd1', 'ipetrov', '2026-07-13T10:00:00Z')
            ->calculate();

        self::assertSame(1, $result->developers[0]->commits);
        self::assertSame(CommitExclusionReason::DuplicateSha->value, $result->excluded->commitGroups[0]->code);
    }

    public function testCommitsOutsideThePeriodDoNotCount(): void
    {
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withCommit('eee1', 'ipetrov', '2026-06-30T23:59:59Z')
            ->withCommit('eee2', 'ipetrov', '2026-07-01T00:00:00Z')
            ->withCommit('eee3', 'ipetrov', '2026-08-01T00:00:00Z')
            ->calculate();

        self::assertSame(1, $result->developers[0]->commits);
        self::assertSame(1, $result->developers[0]->activeDays);
    }

    public function testMergeCommitsDoNotCount(): void
    {
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withCommit('fff1', 'ipetrov', '2026-07-05T10:00:00Z', "Merge branch 'feature/x' into main")
            ->withCommit('fff2', 'ipetrov', '2026-07-05T11:00:00Z', 'Merge pull request #12 from payroll/x')
            ->withCommit('fff3', 'ipetrov', '2026-07-05T12:00:00Z', "Merge remote-tracking branch 'origin/main'")
            ->calculate();

        self::assertSame(0, $result->developers[0]->commits);
        self::assertSame(CommitExclusionReason::MergeCommit->value, $result->excluded->commitGroups[0]->code);
        self::assertCount(3, $result->excluded->commitGroups[0]->items);
    }

    public function testAutomatedAuthorsDoNotCount(): void
    {
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withCommit('ggg1', 'dependabot[bot]', '2026-07-05T10:00:00Z')
            ->withCommit('ggg2', 'github-actions[bot]', '2026-07-05T11:00:00Z')
            ->withCommit('ggg3', 'ci-bot', '2026-07-05T12:00:00Z')
            ->calculate();

        self::assertSame(0, $result->developers[0]->commits);
        self::assertSame(CommitExclusionReason::BotAuthor->value, $result->excluded->commitGroups[0]->code);
        self::assertCount(3, $result->excluded->commitGroups[0]->items);
    }

    public function testAnAuthorWhoIsNotOnTheRosterDoesNotCount(): void
    {
        $result = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withCommit('hhh1', 'someone-else', '2026-07-05T10:00:00Z')
            ->calculate();

        self::assertSame(0, $result->developers[0]->commits);
        self::assertSame(CommitExclusionReason::AuthorUnknown->value, $result->excluded->commitGroups[0]->code);
    }

    public function testGitAndTheTrackerMayDisagreeAboutCase(): void
    {
        $row = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withCommit('iii1', 'IPetrov', '2026-07-16T12:00:00Z')
            ->calculate()
            ->developers[0];

        self::assertSame(1, $row->commits);
    }

    /**
     * The guard that matters. A login containing "bot" belongs to a person here,
     * and a substring check would stop counting their work entirely.
     */
    public function testADeveloperWhoseLoginContainsBotIsStillAPerson(): void
    {
        $row = PayrollScenario::forJuly()
            ->withDeveloper('Алексей Абботов', 'abbot', 3600.0)
            ->withCommit('jjj1', 'abbot', '2026-07-07T10:00:00Z', 'Extract the exclusion log')
            ->calculate()
            ->developers[0];

        self::assertSame(1, $row->commits);
        self::assertSame(1, $row->activeDays);
    }

    /**
     * And the same on the message side: git writes "Merge branch ...", so a
     * message that merely talks about merging is ordinary work.
     */
    public function testAMessageThatMentionsMergingIsNotAMergeCommit(): void
    {
        $row = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withCommit('kkk1', 'ipetrov', '2026-07-08T10:00:00Z', 'Merged config for the merge queue into one file')
            ->withCommit('kkk2', 'ipetrov', '2026-07-08T14:00:00Z', 'Fix bot detection in the commit filter')
            ->calculate()
            ->developers[0];

        self::assertSame(2, $row->commits);
    }

    public function testActivityDoesNotAffectPay(): void
    {
        $row = PayrollScenario::forJuly()
            ->withDeveloper('Иван Петров', 'ipetrov', 4000.0)
            ->withCommit('lll1', 'ipetrov', '2026-07-08T10:00:00Z')
            ->withCommit('lll2', 'ipetrov', '2026-07-09T10:00:00Z')
            ->calculate()
            ->developers[0];

        self::assertSame(2, $row->activeDays);
        self::assertSame(0.0, $row->piece);
        self::assertSame(4000.0, $row->total);
    }
}
