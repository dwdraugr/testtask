<?php

declare(strict_types=1);

namespace App\Payroll\Exclusion;

/**
 * Why a commit did not count towards anybody's activity.
 *
 * Commits never affect pay, so nothing here has a monetary impact. The risk on
 * this side is the opposite one: a filter written too broadly quietly erases a
 * real developer's month, which is why the roster is consulted before anything
 * is called a bot.
 */
enum CommitExclusionReason: string
{
    case MalformedRecord = 'malformed_record';

    /** The same hash already counted; exports repeat, and repeats inflate. */
    case DuplicateSha = 'duplicate_sha';

    /** A merge records an integration, not authored work. */
    case MergeCommit = 'merge_commit';

    /** Automation, not a person on the payroll. */
    case BotAuthor = 'bot_author';

    /** A person, but not one we are paying. */
    case AuthorUnknown = 'author_unknown';

    case OutsidePeriod = 'outside_period';

    public function title(): string
    {
        return match ($this) {
            self::MalformedRecord => 'Could not be read',
            self::DuplicateSha => 'Repeated commit hash',
            self::MergeCommit => 'Merge commit',
            self::BotAuthor => 'Automated author',
            self::AuthorUnknown => 'Author not on the roster',
            self::OutsidePeriod => 'Authored outside the period',
        };
    }
}
