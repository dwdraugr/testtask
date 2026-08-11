<?php

declare(strict_types=1);

namespace App\Repository;

use App\Json\FieldMap;
use App\Json\JsonDecoder;
use App\Json\MalformedRecordException;
use App\Json\ReadObservations;
use App\Json\RecordReader;
use App\Json\SourceFileException;
use App\Json\SourceObservations;
use App\Model\Commit;
use App\Model\Dataset;
use App\Model\Developer;
use App\Model\MalformedRecord;
use App\Model\RecordSource;
use App\Model\Task;
use App\Payroll\DeveloperDirectory;

use function sprintf;

/**
 * Reads the three source files and hydrates them into typed models.
 *
 * This is the project's only boundary against unchecked input. Field names come
 * from FieldMap, so an export using different names is accommodated rather than
 * silently read as empty — and every accommodation is recorded, because an
 * unannounced one is how a payroll comes out wrong without anyone noticing.
 *
 * A record that fails hydration becomes a MalformedRecord rather than an
 * exception — except in devs.json, where a broken row would silently drop a
 * person from the payroll and must fail loudly instead.
 */
final readonly class JsonDataSource
{
    public function __construct(
        private JsonDecoder $decoder,
        private string $dataDir,
    ) {
    }

    /**
     * @throws SourceFileException when a file is missing, unreadable, malformed
     *                             as a whole, or contains a broken developer
     */
    public function load(): Dataset
    {
        $observations = new SourceObservations(
            new ReadObservations(),
            new ReadObservations(),
            new ReadObservations(),
        );

        $malformed = [];

        return new Dataset(
            $this->loadDevelopers($observations->developers),
            $this->loadTasks($observations->tasks, $malformed),
            $this->loadCommits($observations->commits, $malformed),
            $malformed,
            $observations,
        );
    }

    /**
     * @return list<Developer>
     *
     * @throws SourceFileException
     */
    private function loadDevelopers(ReadObservations $observations): array
    {
        $map = FieldMap::forDevelopers();
        $developers = [];
        $seenNames = [];
        $seenLogins = [];

        foreach ($this->decoder->decodeRecords($this->path('devs.json')) as $index => $record) {
            $reader = new RecordReader($record, $map, $observations);
            $reader->scanUnrecognisedFields();

            try {
                $developer = new Developer(
                    $reader->requiredString('name'),
                    $reader->requiredString('login'),
                    $reader->requiredFloat('fixed'),
                );

                $this->rejectRepeat($seenNames, DeveloperDirectory::normaliseName($developer->name), 'name', $developer->name, $index);
                $this->rejectRepeat($seenLogins, DeveloperDirectory::normaliseLogin($developer->login), 'login', $developer->login, $index);

                $developers[] = $developer;
            } catch (MalformedRecordException $e) {
                // Deliberately fatal. A dropped task costs one payment and
                // leaves a visible exclusion; a dropped developer costs a whole
                // salary and leaves no row to notice.
                throw new SourceFileException(sprintf('devs.json record %d ("%s") is unusable: %s', $index, $reader->identify('name', 'login'), $e->getMessage()), previous: $e);
            }
        }

        return $developers;
    }

    /**
     * @param list<MalformedRecord> $malformed
     *
     * @return list<Task>
     *
     * @throws SourceFileException
     */
    private function loadTasks(ReadObservations $observations, array &$malformed): array
    {
        $map = FieldMap::forTasks();
        $tasks = [];

        foreach ($this->decoder->decodeRecords($this->path('tasks.json')) as $record) {
            $reader = new RecordReader($record, $map, $observations);
            $reader->scanUnrecognisedFields();
            $id = $reader->identify('key');

            try {
                $tasks[] = new Task(
                    $reader->requiredString('key'),
                    $reader->requiredString('project'),
                    $reader->requiredString('type'),
                    $reader->requiredString('status'),
                    $reader->numericOrNull('estimate', $id),
                    $reader->optionalString('assignee'),
                    $reader->optionalTimestamp('inProgressAt'),
                    $reader->optionalTimestamp('resolvedAt'),
                );
            } catch (MalformedRecordException $e) {
                $malformed[] = new MalformedRecord(RecordSource::Tasks, $id, $e->getMessage());
            }
        }

        return $tasks;
    }

    /**
     * @param list<MalformedRecord> $malformed
     *
     * @return list<Commit>
     *
     * @throws SourceFileException
     */
    private function loadCommits(ReadObservations $observations, array &$malformed): array
    {
        $map = FieldMap::forCommits();
        $commits = [];

        foreach ($this->decoder->decodeRecords($this->path('commits.json')) as $record) {
            $reader = new RecordReader($record, $map, $observations);
            $reader->scanUnrecognisedFields();

            try {
                $commits[] = new Commit(
                    $reader->requiredString('sha'),
                    $reader->requiredString('author'),
                    $reader->requiredString('repo'),
                    $reader->requiredString('branch'),
                    $reader->requiredTimestamp('date'),
                    $reader->optionalString('message') ?? '',
                );
            } catch (MalformedRecordException $e) {
                $malformed[] = new MalformedRecord(RecordSource::Commits, $reader->identify('sha'), $e->getMessage());
            }
        }

        return $commits;
    }

    /**
     * A roster that names the same person twice cannot be reconciled, and the
     * failure is silent and expensive: the calculation is keyed by login, so two
     * rows for one person emit two identical lines and pay the salary twice.
     *
     * There is no safe guess here — merging assumes they are one person, keeping
     * both assumes they are two — so this refuses rather than choosing. Same
     * reasoning as a developer record that will not parse: a payroll missing or
     * doubling a person must not be produced quietly.
     *
     * @param array<string, int> $seen normalised value => the index that claimed it
     *
     * @throws SourceFileException
     */
    private function rejectRepeat(array &$seen, string $normalised, string $field, string $written, int $index): void
    {
        if (isset($seen[$normalised])) {
            throw new SourceFileException(sprintf('devs.json records %d and %d share the %s "%s". Two rows for one person would pay that salary twice; two people under one %s cannot be told apart. Resolve it in the file.', $seen[$normalised], $index, $field, $written, $field));
        }

        $seen[$normalised] = $index;
    }

    private function path(string $file): string
    {
        return rtrim($this->dataDir, '/').'/'.$file;
    }
}
