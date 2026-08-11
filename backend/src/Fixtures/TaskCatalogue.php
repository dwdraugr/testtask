<?php

declare(strict_types=1);

namespace App\Fixtures;

/**
 * Every task defect the dataset deliberately contains, as data.
 *
 * Written as a catalogue rather than scattered through generation code so that
 * the list of things being tested can be read, argued with, and extended without
 * reading a generator.
 *
 * Type discipline that the rest of the dataset depends on:
 * - `Bug` carries exactly two usable estimates, 2 and 3, so its median is 2.5 and
 *   the fractional-median case actually occurs. Filler never uses `Bug`.
 * - `Chore` carries no usable estimate anywhere, so tasks of that type have no
 *   median to fall back on. Filler never uses `Chore`.
 *
 * DatasetBuilder asserts both at generation time; an edit that breaks them fails
 * loudly instead of quietly removing a test case.
 */
final class TaskCatalogue
{
    /** Marks a field that must be absent from the record entirely. */
    public const string ABSENT = '__absent__';

    public const string IN_PERIOD = '2026-07-14T11:20:00Z';
    public const string PERIOD_FIRST_INSTANT = '2026-07-01T00:00:00Z';
    public const string PERIOD_LAST_SECOND = '2026-07-31T23:59:59Z';
    public const string PERIOD_NEXT_INSTANT = '2026-08-01T00:00:00Z';
    public const string PERIOD_SECOND_BEFORE = '2026-06-30T23:59:59Z';

    /**
     * @return list<PlantedTask>
     */
    public static function all(): array
    {
        return [
            ...self::statuses(),
            ...self::periodBoundaries(),
            ...self::assigneeMatching(),
            ...self::estimates(),
            ...self::medians(),
            ...self::duplicates(),
            ...self::malformed(),
            ...self::warnings(),
            ...self::falsePositiveGuards(),
        ];
    }

    /**
     * @return list<PlantedTask>
     */
    private static function statuses(): array
    {
        return [
            self::counted('T-STATUS-DONE', ['status' => 'Done'], 5.0, 'Done inside the period is the ordinary payable case'),
            self::counted('T-STATUS-CLOSED', ['status' => 'Closed'], 5.0, 'Closed is payable too, per rule 2'),
            self::counted('T-STATUS-LOWER', ['status' => 'done'], 5.0, 'status compared without regard to case'),
            self::counted('T-STATUS-TRAILING-SPACE', ['status' => 'Done '], 5.0, 'trailing whitespace must not cost a payment'),
            self::counted('T-STATUS-MIXED-CASE', ['status' => 'DoNe'], 5.0, 'mixed case is still Done'),

            self::excluded('T-STATUS-REJECTED', ['status' => 'Rejected'], 'status_rejected_or_duplicate', 'Rejected is never paid, even resolved inside the period'),
            self::excluded('T-STATUS-DUPLICATE', ['status' => 'Duplicate'], 'status_rejected_or_duplicate', 'Duplicate is never paid'),
            self::excluded('T-STATUS-IN-PROGRESS', ['status' => 'In Progress', 'resolvedAt' => null], 'status_not_closed', 'unfinished work is not payable'),
            self::excluded('T-STATUS-OPEN', ['status' => 'Open', 'resolvedAt' => null], 'status_not_closed', 'untouched work is not payable'),
            self::excluded('T-STATUS-UNKNOWN', ['status' => "Won't Fix"], 'status_not_closed', 'a status the rules never anticipated falls through to unpaid, and the audit says so'),
        ];
    }

    /**
     * The period is a half-open UTC interval, so these are the records that
     * decide whether that was implemented or merely intended.
     *
     * @return list<PlantedTask>
     */
    private static function periodBoundaries(): array
    {
        return [
            // Started in June, finished on the stroke of July — the inProgressAt
            // has to move too, or the boundary case would also trip the
            // inconsistent-dates warning and stop testing one thing at a time.
            self::counted('T-PERIOD-FIRST-INSTANT', ['estimate' => 3, 'inProgressAt' => '2026-06-26T09:00:00Z', 'resolvedAt' => self::PERIOD_FIRST_INSTANT], 3.0, 'the very first instant of July is inside'),
            self::counted('T-PERIOD-LAST-SECOND', ['estimate' => 3, 'resolvedAt' => self::PERIOD_LAST_SECOND], 3.0, 'the last second of July is inside'),
            self::counted('T-PERIOD-OFFSET-PULLS-IN', ['estimate' => 8, 'resolvedAt' => '2026-08-01T01:30:00+03:00'], 8.0, 'reads as August locally, but 22:30 on 31 July in UTC'),

            self::excluded('T-PERIOD-NEXT-INSTANT', ['resolvedAt' => self::PERIOD_NEXT_INSTANT], 'resolved_outside_period', 'the first instant of August is outside — this is what half-open means'),
            self::excluded('T-PERIOD-SECOND-BEFORE', ['resolvedAt' => self::PERIOD_SECOND_BEFORE], 'resolved_outside_period', 'one second before July starts'),
            self::excluded('T-PERIOD-PREVIOUS-MONTH', ['resolvedAt' => '2026-06-15T10:00:00Z'], 'resolved_outside_period', 'closed in June'),
            self::excluded('T-PERIOD-NEXT-MONTH', ['resolvedAt' => '2026-08-14T10:00:00Z'], 'resolved_outside_period', 'closed in August'),
            self::excluded('T-PERIOD-OFFSET-PUSHES-OUT', ['resolvedAt' => '2026-07-31T21:00:00-05:00'], 'resolved_outside_period', 'reads as July locally, but 02:00 on 1 August in UTC'),
            self::excluded('T-PERIOD-RESOLVED-NULL', ['status' => 'Done', 'resolvedAt' => null], 'resolved_at_missing', 'Done with no resolution date: inProgressAt is not a substitute'),
        ];
    }

    /**
     * @return list<PlantedTask>
     */
    private static function assigneeMatching(): array
    {
        return [
            self::counted('T-ASSIGNEE-LOWERCASE', ['estimate' => 2, 'assignee' => 'иван петров'], 2.0, 'case folded away'),
            self::counted('T-ASSIGNEE-DOUBLE-SPACE', ['estimate' => 2, 'assignee' => 'Иван  Петров'], 2.0, 'repeated whitespace collapsed'),
            self::counted('T-ASSIGNEE-PADDED', ['estimate' => 2, 'assignee' => '  Мария Соколова  '], 2.0, 'surrounding whitespace trimmed', Roster::MARIA),
            self::counted('T-ASSIGNEE-YO-FOLDED', ['estimate' => 2, 'assignee' => 'Пётр Ковалев'], 2.0, 'roster spells the surname with ё, the tracker with е', Roster::PETR),
            self::counted('T-ASSIGNEE-NBSP', ['estimate' => 2, 'assignee' => "Мария\u{00A0}Соколова"], 2.0, 'a no-break space survives a spreadsheet copy-paste and must not cost a payment', Roster::MARIA),

            self::excluded('T-ASSIGNEE-UNKNOWN', ['assignee' => 'Сергей Незнамов'], 'assignee_unknown', 'assigned to somebody who is not on the roster'),
            self::excluded('T-ASSIGNEE-NULL', ['assignee' => null], 'assignee_missing', 'no assignee at all'),
            self::excluded('T-ASSIGNEE-EMPTY', ['assignee' => '   '], 'assignee_missing', 'blank assignee is the same as none'),
        ];
    }

    /**
     * @return list<PlantedTask>
     */
    private static function estimates(): array
    {
        return [
            self::counted('T-ESTIMATE-INTEGER', ['estimate' => 5], 5.0, 'the ordinary case'),
            self::counted('T-ESTIMATE-FRACTIONAL', ['estimate' => 2.5], 2.5, 'points stay fractional; only money is rounded'),
            self::counted('T-ESTIMATE-NUMERIC-STRING', ['estimate' => '3'], 3.0, 'an export writing "3" instead of 3 is a formatting quirk'),
            self::counted('T-ESTIMATE-LARGE', ['estimate' => 999], 999.0, 'the rules put no ceiling on an estimate — flagged in the README as a question, not silently capped'),

            self::imputed('T-ESTIMATE-NULL', ['estimate' => null], 'no estimate: the type median applies'),
            self::imputed('T-ESTIMATE-MISSING-KEY', ['estimate' => self::ABSENT], 'the field is not there at all'),
            self::imputed('T-ESTIMATE-ZERO', ['estimate' => 0], 'zero is a data-entry defect, not a claim that the work was free'),
            self::imputed('T-ESTIMATE-NEGATIVE', ['estimate' => -3], 'negative is likewise unusable'),
            self::imputed('T-ESTIMATE-NOT-A-NUMBER', ['estimate' => 'not a number'], 'garbled estimate softens to absent rather than losing the task'),
            self::imputed('T-ESTIMATE-BOOLEAN', ['estimate' => true], 'a boolean where a number belongs'),
        ];
    }

    /**
     * `Bug` has exactly these two usable estimates, which is what makes its
     * median fractional. `Chore` has none anywhere, which is what makes
     * no_median_for_type reachable.
     *
     * @return list<PlantedTask>
     */
    private static function medians(): array
    {
        return [
            self::counted('T-MEDIAN-BUG-LOW', ['type' => 'Bug', 'estimate' => 2], 2.0, 'one of the two estimates that set the Bug median'),
            self::counted('T-MEDIAN-BUG-HIGH', ['type' => 'Bug', 'estimate' => 3], 3.0, 'the other one; together they make the median 2.5'),
            self::imputed('T-MEDIAN-BUG-FRACTIONAL', ['type' => 'Bug', 'estimate' => null], 'imputed 2.5 points, worth $62.50 — the case where rounding could go wrong'),

            self::excluded('T-MEDIAN-NONE-FOR-TYPE', ['type' => 'Chore', 'estimate' => null], 'no_median_for_type', 'no Chore anywhere carries an estimate, so there is nothing to impute from'),
            self::excluded('T-MEDIAN-NONE-FOR-TYPE-2', ['type' => 'Chore', 'estimate' => self::ABSENT], 'no_median_for_type', 'the same, with the field absent rather than null'),
        ];
    }

    /**
     * @return list<PlantedTask>
     */
    private static function duplicates(): array
    {
        return [
            self::counted('T-DUPLICATE-FIRST', ['estimate' => 4], 4.0, 'the first record under this key is the one that counts', Roster::EVA, 'PAY-DUP-1'),
            self::excluded('T-DUPLICATE-SECOND', ['estimate' => 4], 'duplicate_key', 'an identical repeat of the key above', Roster::EVA, 'PAY-DUP-1'),

            self::counted('T-DUPLICATE-DIVERGENT-FIRST', ['estimate' => 6], 6.0, 'first occurrence wins even when the repeat disagrees', Roster::EVA, 'PAY-DUP-2'),
            self::excluded('T-DUPLICATE-DIVERGENT-SECOND', ['estimate' => 13, 'status' => 'Closed'], 'duplicate_key', 'same key, different estimate and status — paying both would double-count', Roster::EVA, 'PAY-DUP-2'),
        ];
    }

    /**
     * @return list<PlantedTask>
     */
    private static function malformed(): array
    {
        return [
            self::malformedTask('T-MALFORMED-NO-STATUS', ['status' => self::ABSENT], 'a task with no status cannot be judged payable'),
            self::malformedTask('T-MALFORMED-NO-KEY', ['key' => self::ABSENT], 'a task with no key cannot be named in the report either', '(unidentified)'),
            self::malformedTask('T-MALFORMED-BAD-DATE', ['resolvedAt' => 'yesterday afternoon'], 'an unparseable date is not a date'),
            self::malformedTask('T-MALFORMED-STATUS-TYPE', ['status' => 42], 'a number where the status belongs'),
        ];
    }

    /**
     * @return list<PlantedTask>
     */
    private static function warnings(): array
    {
        return [
            new PlantedTask(
                'T-WARN-RESOLVED-BEFORE-STARTED',
                'PAY-WARN-1',
                self::record('PAY-WARN-1', [
                    'estimate' => 7,
                    'inProgressAt' => '2026-07-20T09:00:00Z',
                    'resolvedAt' => '2026-07-18T17:00:00Z',
                ]),
                Outcome::Counted,
                points: 7.0,
                owner: Roster::IVAN,
                warning: 'resolved_before_started',
                expectation: 'paid despite the impossible dates — withholding pay over a bad timestamp underpays a real person, so it is flagged instead',
            ),
        ];
    }

    /**
     * Records that must survive, though a careless filter would remove them.
     *
     * These are the difference between a dataset that proves "we excluded the
     * bad records" and one that also proves "we did not exclude the good ones".
     *
     * @return list<PlantedTask>
     */
    private static function falsePositiveGuards(): array
    {
        return [
            self::counted(
                'T-GUARD-DUPLICATE-IN-KEY',
                ['estimate' => 3],
                3.0,
                'the word Duplicate appears in the key, not the status — a substring check on the wrong field would refuse to pay this',
                Roster::ALEKSEY,
                'PAY-DUPLICATE-42',
            ),
            self::counted(
                'T-GUARD-REJECTED-IN-PROJECT',
                ['estimate' => 5, 'project' => 'REJECTED-EXPERIMENTS'],
                5.0,
                'the project is named REJECTED; the task itself is Done',
                Roster::ALEKSEY,
                'PAY-GUARD-2',
            ),
            self::counted(
                'T-GUARD-MERGE-IN-ASSIGNEE',
                ['estimate' => 5, 'assignee' => Roster::EVA],
                5.0,
                'the assignee surname contains the letters of "merge"; it is a person, not a merge commit',
                Roster::EVA,
                'PAY-GUARD-3',
            ),
        ];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private static function counted(string $defectId, array $overrides, float $points, string $expectation, string $owner = Roster::IVAN, ?string $key = null): PlantedTask
    {
        $key ??= self::keyFor($defectId);
        $record = self::record($key, [...['assignee' => $owner], ...$overrides]);

        return new PlantedTask($defectId, $key, $record, Outcome::Counted, points: $points, owner: $owner, expectation: $expectation);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private static function imputed(string $defectId, array $overrides, string $expectation, string $owner = Roster::MARIA): PlantedTask
    {
        $key = self::keyFor($defectId);
        $record = self::record($key, [...['assignee' => $owner], ...$overrides]);

        return new PlantedTask($defectId, $key, $record, Outcome::Counted, points: null, owner: $owner, imputed: true, expectation: $expectation);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private static function excluded(string $defectId, array $overrides, string $reason, string $expectation, string $owner = Roster::IVAN, ?string $key = null): PlantedTask
    {
        $key ??= self::keyFor($defectId);
        $record = self::record($key, [...['assignee' => $owner], ...$overrides]);

        return new PlantedTask($defectId, $key, $record, Outcome::Excluded, reason: $reason, owner: $owner, expectation: $expectation);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private static function malformedTask(string $defectId, array $overrides, string $expectation, ?string $observedId = null): PlantedTask
    {
        $key = self::keyFor($defectId);
        $record = self::record($key, $overrides);

        return new PlantedTask($defectId, $key, $record, Outcome::Malformed, reason: 'malformed_record', expectation: $expectation, observedId: $observedId);
    }

    /**
     * Strips only the leading `T-`, not every occurrence of it: a plain
     * str_replace turns T-ESTIMATE-NOT-A-NUMBER into PAY-ESTIMATE-NOA-NUMBER.
     */
    private static function keyFor(string $defectId): string
    {
        return 'PAY-'.strtoupper(preg_replace('/^T-/', '', $defectId) ?? $defectId);
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private static function record(string $key, array $overrides): array
    {
        $record = [
            'key' => $key,
            'project' => 'PAY',
            'type' => 'Task',
            'status' => 'Done',
            'estimate' => 5,
            'assignee' => Roster::IVAN,
            'inProgressAt' => '2026-07-10T09:00:00Z',
            'resolvedAt' => self::IN_PERIOD,
            ...$overrides,
        ];

        return array_filter($record, static fn (mixed $value): bool => self::ABSENT !== $value);
    }
}
