<?php

declare(strict_types=1);

namespace App\Record;

/**
 * Which source file a record came from.
 *
 * Needed because a malformed record is reported under the vocabulary of its own
 * kind: a broken task belongs with the excluded tasks, a broken commit with the
 * excluded commits.
 */
enum RecordSource: string
{
    case Developers = 'devs';
    case Tasks = 'tasks';
    case Commits = 'commits';
}
