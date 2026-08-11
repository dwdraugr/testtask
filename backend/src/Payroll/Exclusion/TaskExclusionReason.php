<?php

declare(strict_types=1);

namespace App\Payroll\Exclusion;

/**
 * Why a task did not count.
 *
 * A closed set: tests assert on the codes, so they are stable identifiers rather
 * than prose. Titles exist for the screen and can be reworded freely — had tests
 * keyed on the human-readable string, improving a message would break the build
 * and the pressure would be to leave messages bad.
 *
 * The order of the cases is the order the filter applies them, and that order is
 * part of the contract: a task can break several rules at once, and it is
 * reported under the first one, so the counts stay summable.
 */
enum TaskExclusionReason: string
{
    /** The record could not be read at all. */
    case MalformedRecord = 'malformed_record';

    /** A later record repeats a key already seen; the first one is the real task. */
    case DuplicateKey = 'duplicate_key';

    /** Rule 3: these are never paid, whenever they resolved. */
    case StatusRejectedOrDuplicate = 'status_rejected_or_duplicate';

    /** Rule 2: only Done and Closed are payable. */
    case StatusNotClosed = 'status_not_closed';

    /** Claims to be finished but carries no date to place it in a month. */
    case ResolvedAtMissing = 'resolved_at_missing';

    /** Finished, but not in the month being paid. */
    case ResolvedOutsidePeriod = 'resolved_outside_period';

    /** Nobody to pay. */
    case AssigneeMissing = 'assignee_missing';

    /** Somebody to pay, but not on the roster. */
    case AssigneeUnknown = 'assignee_unknown';

    /** No estimate, and no task of its type has one to borrow from. */
    case NoMedianForType = 'no_median_for_type';

    public function title(): string
    {
        return match ($this) {
            self::MalformedRecord => 'Could not be read',
            self::DuplicateKey => 'Repeated task key',
            self::StatusRejectedOrDuplicate => 'Rejected or duplicate',
            self::StatusNotClosed => 'Not closed',
            self::ResolvedAtMissing => 'Closed without a resolution date',
            self::ResolvedOutsidePeriod => 'Closed outside the period',
            self::AssigneeMissing => 'No assignee',
            self::AssigneeUnknown => 'Assignee not on the roster',
            self::NoMedianForType => 'No estimate and no median for its type',
        };
    }
}
