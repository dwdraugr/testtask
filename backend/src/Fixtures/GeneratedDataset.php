<?php

declare(strict_types=1);

namespace App\Fixtures;

/**
 * The generated files together with what they are expected to produce.
 *
 * The two travel as one value because they are only meaningful together: the
 * JSON without the expectations is untested data, and the expectations without
 * the JSON describe nothing.
 */
final readonly class GeneratedDataset
{
    /**
     * @param list<array<string, mixed>> $developerRecords
     * @param list<array<string, mixed>> $taskRecords
     * @param list<array<string, mixed>> $commitRecords
     * @param list<PlantedTask>          $tasks
     * @param list<PlantedCommit>        $commits
     * @param array<string, float>       $medians          task type => median estimate
     * @param list<ExpectedDeveloper>    $expected
     */
    public function __construct(
        public array $developerRecords,
        public array $taskRecords,
        public array $commitRecords,
        public array $tasks,
        public array $commits,
        public array $medians,
        public array $expected,
    ) {
    }
}
