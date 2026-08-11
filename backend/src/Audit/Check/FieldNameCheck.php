<?php

declare(strict_types=1);

namespace App\Audit\Check;

use App\Audit\DatasetCheck;
use App\Audit\Finding;
use App\Json\FieldMap;
use App\Json\ReadObservations;
use App\Model\Dataset;
use App\Model\RecordSource;
use App\Payroll\DeveloperDirectory;

use function array_slice;
use function count;
use function in_array;
use function sprintf;

/**
 * Did we read the files the way their author meant them?
 *
 * This is the check the whole audit exists for. An export that calls the
 * estimate `effort` produces no error anywhere: every task reads as unestimated
 * and the payroll simply comes out with the piece rate missing. Naming the
 * fields nothing reads turns a silent wrong number into a sentence.
 */
final readonly class FieldNameCheck implements DatasetCheck
{
    /**
     * Fields whose absence degrades quietly instead of failing. A missing `key`
     * makes hydration reject the record loudly; a missing `estimate` just makes
     * everyone poorer.
     */
    private const array SILENTLY_DEGRADING = ['estimate', 'assignee', 'resolvedAt'];

    public function run(Dataset $dataset, DeveloperDirectory $directory, ?string $month): array
    {
        return [
            ...$this->missingCriticalFields($dataset),
            ...$this->unrecognisedFields($dataset),
            ...$this->ambiguousFields($dataset),
            ...$this->aliasUsage($dataset),
            ...$this->softenedValues($dataset),
        ];
    }

    /**
     * A field that never resolved under any accepted name, in any record, is
     * almost certainly present under a name we do not know.
     *
     * @return list<Finding>
     */
    private function missingCriticalFields(Dataset $dataset): array
    {
        if ([] === $dataset->tasks) {
            return [];
        }

        $resolved = array_keys($dataset->observations->tasks->aliasUsage());
        $findings = [];

        foreach (self::SILENTLY_DEGRADING as $field) {
            if (in_array($field, $resolved, true)) {
                continue;
            }

            $findings[] = Finding::error(
                'field_never_found',
                sprintf('No task carries a "%s" field under any name we accept, so every task is treated as if it had none.', $field),
                'names we would have accepted: '.implode(', ', FieldMap::forTasks()->acceptedNames($field)),
                'unread keys present in tasks.json: '.$this->unreadKeys($dataset->observations->tasks),
            );
        }

        return $findings;
    }

    /**
     * @return list<Finding>
     */
    private function unrecognisedFields(Dataset $dataset): array
    {
        $findings = [];

        foreach (RecordSource::cases() as $source) {
            $unread = $dataset->observations->for($source)->unrecognisedFields();

            if ([] === $unread) {
                continue;
            }

            $details = [];

            foreach ($unread as $name => $seen) {
                $details[] = sprintf('%s — %d records, e.g. %s', $name, $seen['count'], implode(' / ', $seen['samples']));
            }

            $findings[] = Finding::warning(
                'unrecognised_fields',
                sprintf('%s.json carries %d field(s) nothing reads. If one of them is the real estimate or assignee, the figures are wrong.', $source->value, count($unread)),
                ...$details,
            );
        }

        return $findings;
    }

    /**
     * @return list<Finding>
     */
    private function ambiguousFields(Dataset $dataset): array
    {
        $findings = [];

        foreach (RecordSource::cases() as $source) {
            foreach ($dataset->observations->for($source)->ambiguities() as $ambiguity) {
                $findings[] = Finding::error(
                    'ambiguous_field',
                    sprintf('%s.json record "%s" supplies "%s" under several names with different values.', $source->value, $ambiguity['record'], $ambiguity['field']),
                    'names present: '.implode(', ', $ambiguity['names']),
                    sprintf('"%s" was used, because it is listed first. Confirm that is the intended one.', $ambiguity['names'][0] ?? '?'),
                );
            }
        }

        return $findings;
    }

    /**
     * "It works" and "it works because we read story_points" are different
     * statements, and the reviewer is entitled to the second one.
     *
     * @return list<Finding>
     */
    private function aliasUsage(Dataset $dataset): array
    {
        $findings = [];

        foreach (RecordSource::cases() as $source) {
            foreach ($dataset->observations->for($source)->nonCanonicalUsage() as $canonical => $names) {
                $details = [];

                foreach ($names as $name => $count) {
                    $details[] = sprintf('read as "%s" in %d records', $name, $count);
                }

                $findings[] = Finding::warning(
                    'field_read_under_alias',
                    sprintf('%s.json does not name "%s" the way the contract describes.', $source->value, $canonical),
                    ...$details,
                );
            }
        }

        return $findings;
    }

    /**
     * @return list<Finding>
     */
    private function softenedValues(Dataset $dataset): array
    {
        $findings = [];

        foreach (RecordSource::cases() as $source) {
            $coercions = $dataset->observations->for($source)->coercions();

            if ([] === $coercions) {
                continue;
            }

            $details = array_map(
                /** @param array{field: string, detail: string, record: string} $coercion */
                static fn (array $coercion): string => sprintf('%s: %s', $coercion['record'], $coercion['detail']),
                array_slice($coercions, 0, 5),
            );

            $findings[] = Finding::warning(
                'value_softened',
                sprintf('%s.json holds %d value(s) the reader could not use and treated as absent.', $source->value, count($coercions)),
                ...$details,
            );
        }

        return $findings;
    }

    private function unreadKeys(ReadObservations $observations): string
    {
        $keys = array_keys($observations->unrecognisedFields());

        return [] === $keys ? '(none)' : implode(', ', $keys);
    }
}
