<?php

declare(strict_types=1);

namespace App\Payroll;

use App\Payroll\Exclusion\CommitExclusionReason;
use App\Record\Commit;

/**
 * Decides whether a commit counts towards somebody's activity.
 *
 * Commits do not affect pay, so the danger here is not overpaying — it is a
 * filter written too broadly quietly erasing a real developer's month. Two rules
 * guard against that specifically:
 *
 * - the roster is consulted before anything is called automation, so a developer
 *   whose login happens to contain "bot" stays a person;
 * - a merge is recognised by how git actually writes the subject line, not by
 *   whether the word "merge" appears somewhere in it.
 *
 * Evaluation order, and why: a repeat is not a commit at all; a merge is not
 * authored work whoever made it; then who made it; then when.
 */
final class CommitFilter
{
    /** @var array<string, true> */
    private array $seenShas = [];

    /**
     * Subject lines git generates for a merge. Anchored at the start, because
     * "Merged config for the merge queue" is somebody's ordinary work and a
     * substring check would throw it away.
     */
    private const string MERGE_SUBJECT = '/^Merge (branch|tag|commit|pull request|remote-tracking branch) /i';

    /**
     * Automation naming conventions. The bracket suffix is the GitHub form; the
     * separator forms catch ci-bot and build_bot without catching abbot, where
     * "bot" is simply part of a surname.
     */
    private const string BOT_AUTHOR = '/(\[bot\]$)|((^|[-_.])bot([-_.]|$))/i';

    public function __construct(
        private readonly Period $period,
        private readonly DeveloperDirectory $directory,
    ) {
    }

    public function decide(Commit $commit): CommitDecision
    {
        // Git hashes are hex; an export that upper-cases them is still the same
        // commit, and counting it twice inflates somebody's activity.
        $sha = mb_strtolower(trim($commit->sha));

        if (isset($this->seenShas[$sha])) {
            return CommitDecision::excluded(CommitExclusionReason::DuplicateSha);
        }

        $this->seenShas[$sha] = true;

        if (1 === preg_match(self::MERGE_SUBJECT, $commit->message)) {
            return CommitDecision::excluded(CommitExclusionReason::MergeCommit);
        }

        $developer = $this->directory->findByGitLogin($commit->author);

        if (null === $developer) {
            // Being on the roster settles it: a person we are paying is not
            // automation, whatever their login spells.
            return CommitDecision::excluded(
                1 === preg_match(self::BOT_AUTHOR, $commit->author)
                    ? CommitExclusionReason::BotAuthor
                    : CommitExclusionReason::AuthorUnknown,
            );
        }

        if (!$this->period->contains($commit->date)) {
            return CommitDecision::excluded(CommitExclusionReason::OutsidePeriod);
        }

        return CommitDecision::counted($developer, $commit->day());
    }
}
