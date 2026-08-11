<?php

declare(strict_types=1);

namespace App\Audit;

use App\Audit\Check\FieldNameCheck;
use App\Audit\Check\RosterCheck;
use App\Audit\Check\ShapeCheck;
use App\Audit\Check\VocabularyCheck;
use App\Model\Dataset;
use App\Payroll\DeveloperDirectory;

/**
 * Asks whether the source files mean what the calculation assumes.
 *
 * The exclusion report answers "which records did not count". This answers the
 * question underneath it: did we read the files correctly at all. Both matter,
 * but only one of them can be wrong without producing a single visible symptom —
 * and that is the one the real data, seen for the first time, is most likely to
 * trip.
 *
 * Findings come back ordered by severity so the terminal shows the errors last,
 * where they are still on screen when the command finishes.
 */
final readonly class DatasetAudit
{
    /** @var list<DatasetCheck> */
    private array $checks;

    public function __construct()
    {
        $this->checks = [
            new FieldNameCheck(),
            new VocabularyCheck(),
            new RosterCheck(),
            new ShapeCheck(),
        ];
    }

    /**
     * @return list<Finding>
     */
    public function run(Dataset $dataset, ?string $month = null): array
    {
        $directory = new DeveloperDirectory($dataset->developers);
        $findings = [];

        foreach ($this->checks as $check) {
            foreach ($check->run($dataset, $directory, $month) as $finding) {
                $findings[] = $finding;
            }
        }

        usort($findings, static fn (Finding $a, Finding $b): int => self::weight($a->level) <=> self::weight($b->level));

        return $findings;
    }

    /**
     * @param list<Finding> $findings
     */
    public static function hasErrors(array $findings): bool
    {
        foreach ($findings as $finding) {
            if (FindingLevel::Error === $finding->level) {
                return true;
            }
        }

        return false;
    }

    private static function weight(FindingLevel $level): int
    {
        return match ($level) {
            FindingLevel::Info => 0,
            FindingLevel::Warning => 1,
            FindingLevel::Error => 2,
        };
    }
}
