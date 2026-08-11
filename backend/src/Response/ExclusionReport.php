<?php

declare(strict_types=1);

namespace App\Response;

use App\Payroll\Exclusion\CommitExclusionReason;
use App\Payroll\Exclusion\ExcludedRecord;
use App\Payroll\Exclusion\ExclusionLog;
use App\Payroll\Exclusion\TaskExclusionReason;

use function count;

/**
 * The field the reviewer reads first.
 *
 * Grouped by reason so nine codes and their counts can be scanned in a few
 * seconds, and only the group that looks wrong needs opening. Groups with no
 * members are omitted rather than reported as zero — a list of empty categories
 * buries the ones that matter.
 *
 * `excluded` means strictly "did not count". Imputations and warnings sit apart
 * because those records were paid, and putting them here would make the field
 * need a caveat.
 */
final readonly class ExclusionReport
{
    /**
     * @param list<ReasonGroup>                                     $taskGroups
     * @param list<ReasonGroup>                                     $commitGroups
     * @param list<array{id: string, type: string, median: float}>  $imputed
     * @param list<array{id: string, code: string, detail: string}> $warnings
     */
    private function __construct(
        public array $taskGroups,
        public array $commitGroups,
        public array $imputed,
        public array $warnings,
    ) {
    }

    public static function of(ExclusionLog $log, float $ratePerPoint): self
    {
        $imputed = $log->imputations();
        $warnings = $log->warnings();

        // Canonical order throughout. The report is meant to be checked, and a
        // reader comparing two runs should see only the differences that matter
        // — not a reshuffle caused by records arriving in another order.
        usort($imputed, static fn (array $a, array $b): int => [$a['id'], $a['type']] <=> [$b['id'], $b['type']]);
        usort($warnings, static fn (array $a, array $b): int => [$a['id'], $a['code']] <=> [$b['id'], $b['code']]);

        return new self(
            self::groupTasks($log->excludedTasks(), $ratePerPoint),
            self::groupCommits($log->excludedCommits()),
            $imputed,
            $warnings,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $taskCount = $this->countIn($this->taskGroups);
        $commitCount = $this->countIn($this->commitGroups);

        return [
            'totalCount' => $taskCount + $commitCount,
            'tasks' => [
                'count' => $taskCount,
                'reasons' => array_map(static fn (ReasonGroup $group): array => $group->toArray(), $this->taskGroups),
            ],
            'commits' => [
                'count' => $commitCount,
                'reasons' => array_map(static fn (ReasonGroup $group): array => $group->toArray(), $this->commitGroups),
            ],
        ];
    }

    /**
     * @param list<ExcludedRecord> $records
     *
     * @return list<ReasonGroup>
     */
    private static function groupTasks(array $records, float $ratePerPoint): array
    {
        $groups = [];

        // Iterating the enum rather than the records gives the report a stable
        // order that does not depend on which defect happened to appear first.
        foreach (TaskExclusionReason::cases() as $reason) {
            $items = self::itemsFor($records, $reason->value);

            if ([] === $items) {
                continue;
            }

            $points = 0.0;

            foreach ($items as $item) {
                $points += $item->points;
            }

            $groups[] = new ReasonGroup(
                $reason->value,
                $reason->title(),
                $items,
                round($points, 4),
                round($points * $ratePerPoint, 2),
            );
        }

        return $groups;
    }

    /**
     * @param list<ExcludedRecord> $records
     *
     * @return list<ReasonGroup>
     */
    private static function groupCommits(array $records): array
    {
        $groups = [];

        foreach (CommitExclusionReason::cases() as $reason) {
            $items = self::itemsFor($records, $reason->value);

            if ([] !== $items) {
                $groups[] = new ReasonGroup($reason->value, $reason->title(), $items);
            }
        }

        return $groups;
    }

    /**
     * @param list<ExcludedRecord> $records
     *
     * @return list<ExcludedRecord>
     */
    private static function itemsFor(array $records, string $code): array
    {
        $items = array_values(array_filter(
            $records,
            static fn (ExcludedRecord $record): bool => $code === $record->reason,
        ));

        // Sorted on the detail as well as the id, because a repeated key is the
        // one case where the id alone does not identify the record.
        usort(
            $items,
            static fn (ExcludedRecord $a, ExcludedRecord $b): int => [$a->id, $a->detail] <=> [$b->id, $b->detail],
        );

        return $items;
    }

    /**
     * @param list<ReasonGroup> $groups
     */
    private function countIn(array $groups): int
    {
        $count = 0;

        foreach ($groups as $group) {
            $count += count($group->items);
        }

        return $count;
    }
}
