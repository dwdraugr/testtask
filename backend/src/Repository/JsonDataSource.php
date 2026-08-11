<?php

declare(strict_types=1);

namespace App\Repository;

use App\Json\JsonDecoder;
use App\Json\MalformedRecordException;
use App\Json\RecordReader;
use App\Json\SourceFileException;
use App\Model\Commit;
use App\Model\Dataset;
use App\Model\Developer;
use App\Model\MalformedRecord;
use App\Model\RecordSource;
use App\Model\Task;

use function sprintf;

/**
 * Reads the three source files and hydrates them into typed models.
 *
 * This is the project's only boundary against unchecked input. Field names live
 * here and nowhere else, so pointing the calculation at a differently-keyed
 * export is a change to this class alone.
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
        $malformed = [];

        return new Dataset(
            $this->loadDevelopers(),
            $this->loadTasks($malformed),
            $this->loadCommits($malformed),
            $malformed,
        );
    }

    /**
     * @return list<Developer>
     *
     * @throws SourceFileException
     */
    private function loadDevelopers(): array
    {
        $developers = [];

        foreach ($this->decoder->decodeRecords($this->path('devs.json')) as $index => $record) {
            $reader = new RecordReader($record);

            try {
                $developers[] = new Developer(
                    $reader->requiredString('name'),
                    $reader->requiredString('login'),
                    $reader->requiredFloat('fixed'),
                );
            } catch (MalformedRecordException $e) {
                // Deliberately fatal. A dropped task costs one payment; a dropped
                // developer costs a whole salary and leaves no row to notice.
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
    private function loadTasks(array &$malformed): array
    {
        $tasks = [];

        foreach ($this->decoder->decodeRecords($this->path('tasks.json')) as $record) {
            $reader = new RecordReader($record);

            try {
                $tasks[] = new Task(
                    $reader->requiredString('key'),
                    $reader->requiredString('project'),
                    $reader->requiredString('type'),
                    $reader->requiredString('status'),
                    $reader->numericOrNull('estimate'),
                    $reader->optionalString('assignee'),
                    $reader->optionalTimestamp('inProgressAt'),
                    $reader->optionalTimestamp('resolvedAt'),
                );
            } catch (MalformedRecordException $e) {
                $malformed[] = new MalformedRecord(RecordSource::Tasks, $reader->identify('key'), $e->getMessage());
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
    private function loadCommits(array &$malformed): array
    {
        $commits = [];

        foreach ($this->decoder->decodeRecords($this->path('commits.json')) as $record) {
            $reader = new RecordReader($record);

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

    private function path(string $file): string
    {
        return rtrim($this->dataDir, '/').'/'.$file;
    }
}
