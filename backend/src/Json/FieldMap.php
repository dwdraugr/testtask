<?php

declare(strict_types=1);

namespace App\Json;

use function array_key_exists;
use function array_slice;

/**
 * Maps the field names this project reads onto the names a real export might
 * actually use.
 *
 * The source files are not supplied in advance, so a plausible failure is that
 * `tasks.json` calls the estimate `storyPoints`. Without aliases every estimate
 * would read as absent, every task would be imputed from a median that does not
 * exist, and the whole team's piece pay would silently collapse to zero.
 *
 * Aliases are a convenience, not a guess: the map records which name actually
 * resolved each field, and DatasetAudit reports it. "It works" and "it works
 * because we read story_points" are different statements, and the reviewer is
 * entitled to the second one.
 *
 * The canonical name is always listed first and therefore always wins.
 */
final readonly class FieldMap
{
    /**
     * @param array<string, list<string>> $aliases canonical name => accepted names, canonical first
     */
    private function __construct(private array $aliases)
    {
    }

    public static function forDevelopers(): self
    {
        return new self([
            'name' => ['name', 'fullName', 'full_name', 'trackerName', 'tracker_name', 'displayName'],
            'login' => ['login', 'gitLogin', 'git_login', 'username', 'git', 'handle'],
            'fixed' => ['fixed', 'fixedSalary', 'fixed_salary', 'salary', 'monthlyFixed', 'monthly_fixed', 'base'],
        ]);
    }

    public static function forTasks(): self
    {
        return new self([
            'key' => ['key', 'id', 'taskKey', 'task_key', 'issueKey', 'issue_key'],
            'project' => ['project', 'projectKey', 'project_key'],
            'type' => ['type', 'issueType', 'issue_type', 'taskType', 'task_type'],
            'status' => ['status', 'state'],
            'estimate' => ['estimate', 'storyPoints', 'story_points', 'points', 'sp', 'estimation'],
            'assignee' => ['assignee', 'assigned_to', 'assignedTo', 'assigneeName', 'assignee_name', 'owner'],
            'inProgressAt' => ['inProgressAt', 'in_progress_at', 'startedAt', 'started_at'],
            'resolvedAt' => ['resolvedAt', 'resolved_at', 'closedAt', 'closed_at', 'completedAt', 'completed_at'],
        ]);
    }

    public static function forCommits(): self
    {
        return new self([
            'sha' => ['sha', 'hash', 'commit', 'commitHash', 'commit_hash', 'id'],
            'author' => ['author', 'authorLogin', 'author_login', 'user', 'committer'],
            'repo' => ['repo', 'repository', 'repoName', 'repo_name'],
            'branch' => ['branch', 'ref', 'branchName', 'branch_name'],
            'date' => ['date', 'committedAt', 'committed_at', 'authoredAt', 'authored_at', 'timestamp'],
            'message' => ['message', 'msg', 'subject', 'title'],
        ]);
    }

    /**
     * @return list<string>
     */
    public function canonicalNames(): array
    {
        return array_keys($this->aliases);
    }

    /**
     * The names accepted for one field. Reported when that field is nowhere to
     * be found, so the answer to "what should it have been called?" sits next to
     * the question instead of the reader guessing.
     *
     * @return list<string>
     */
    public function acceptedNames(string $canonical): array
    {
        return $this->aliases[$canonical] ?? [];
    }

    /**
     * Every name this map is willing to consume, across all fields. Whatever is
     * left in a record after subtracting these is a field nobody reads — which
     * is exactly the signal that the export does not match our assumptions.
     *
     * @return list<string>
     */
    public function knownNames(): array
    {
        $names = [];

        foreach ($this->aliases as $accepted) {
            foreach ($accepted as $name) {
                $names[] = $name;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * Finds which name in the record supplies the given canonical field.
     *
     * Returns null when the record carries none of them, which is a normal
     * outcome for optional fields.
     *
     * @param array<array-key, mixed> $record
     */
    public function resolve(string $canonical, array $record): ?string
    {
        foreach ($this->aliases[$canonical] ?? [] as $name) {
            if (array_key_exists($name, $record)) {
                return $name;
            }
        }

        return null;
    }

    /**
     * Names of a canonical field that are present in the record beyond the one
     * that won.
     *
     * Two aliases holding different values means the export is ambiguous and a
     * silent pick would be a coin toss with someone's salary, so the audit
     * raises it rather than the reader resolving it.
     *
     * @param array<array-key, mixed> $record
     *
     * @return list<string>
     */
    public function competingNames(string $canonical, array $record): array
    {
        $present = [];

        foreach ($this->aliases[$canonical] ?? [] as $name) {
            if (array_key_exists($name, $record)) {
                $present[] = $name;
            }
        }

        return array_slice($present, 1);
    }
}
