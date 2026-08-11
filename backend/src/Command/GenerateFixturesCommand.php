<?php

declare(strict_types=1);

namespace App\Command;

use App\Fixtures\DatasetBuilder;
use App\Fixtures\GroundTruthWriter;
use App\Fixtures\PlantedCommit;
use App\Fixtures\PlantedTask;
use App\Fixtures\SeededRandom;

use function count;
use function is_string;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

use LogicException;

use function sprintf;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Regenerates the synthetic dataset from the defect catalogue.
 *
 * Deterministic on purpose: the generated files are committed, so running this
 * twice must produce no diff. If it ever does, either the seed leaked into
 * something or the catalogue changed — and GROUND_TRUTH.md, which pins the
 * expected figures to this exact data, would stop describing what is on disk.
 */
#[AsCommand(
    name: 'payroll:generate-fixtures',
    description: 'Regenerate the synthetic dataset and its expected result',
)]
final class GenerateFixturesCommand extends Command
{
    private const int DEFAULT_SEED = 20260711;

    public function __construct(private readonly string $dataDir)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('seed', null, InputOption::VALUE_REQUIRED, 'Seed for the deterministic generator', (string) self::DEFAULT_SEED)
            ->addOption('out', null, InputOption::VALUE_REQUIRED, 'Directory to write the dataset into');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $seed = (int) $this->option($input, 'seed', (string) self::DEFAULT_SEED);
        $outputDir = $this->option($input, 'out', $this->dataDir);

        if (!$this->ensureDirectory($outputDir)) {
            $io->error(sprintf('Cannot create %s', $outputDir));

            return Command::FAILURE;
        }

        try {
            $dataset = new DatasetBuilder(new SeededRandom($seed))->build();
        } catch (LogicException $e) {
            // Raised when an edit to the catalogue quietly removed a case it
            // claims to cover. Better to stop than to ship a dataset that tests
            // less than GROUND_TRUTH.md says it does.
            $io->error('The catalogue is inconsistent: '.$e->getMessage());

            return Command::FAILURE;
        }

        $this->writeJson($outputDir.'/devs.json', $dataset->developerRecords);
        $this->writeJson($outputDir.'/tasks.json', $dataset->taskRecords);
        $this->writeJson($outputDir.'/commits.json', $dataset->commitRecords);
        file_put_contents($outputDir.'/GROUND_TRUTH.md', new GroundTruthWriter()->render($dataset));

        $planted = count(array_filter($dataset->tasks, static fn (PlantedTask $task): bool => 'filler' !== $task->expectation))
            + count(array_filter($dataset->commits, static fn (PlantedCommit $commit): bool => 'filler' !== $commit->expectation));

        $io->success(sprintf(
            '%d developers, %d tasks, %d commits — %d planted defects, seed %d',
            count($dataset->developerRecords),
            count($dataset->taskRecords),
            count($dataset->commitRecords),
            $planted,
            $seed,
        ));
        $io->writeln(sprintf('Written to <info>%s</info>', $outputDir));

        return Command::SUCCESS;
    }

    /**
     * @param list<array<string, mixed>> $records
     */
    private function writeJson(string $path, array $records): void
    {
        $json = json_encode(
            $records,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        );

        file_put_contents($path, $json."\n");
    }

    private function ensureDirectory(string $path): bool
    {
        return is_dir($path) || mkdir($path, 0o775, true) || is_dir($path);
    }

    private function option(InputInterface $input, string $name, string $default): string
    {
        $value = $input->getOption($name);

        return is_string($value) && '' !== $value ? $value : $default;
    }
}
