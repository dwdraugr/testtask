<?php

declare(strict_types=1);

namespace App\Command;

use App\Audit\DatasetAudit;
use App\Audit\Finding;
use App\Audit\FindingLevel;
use App\Reader\JsonDataSource;
use App\Reader\JsonDecoder;
use App\Reader\SourceFileException;

use function is_string;
use function sprintf;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Pre-flight check on the source files.
 *
 * Meant to be run before the server, on data nobody has seen yet: it says
 * whether the files can be read the way the calculation assumes, before anyone
 * looks at a payout figure and believes it.
 *
 * Exits non-zero when a finding is fatal, so it also works as a gate.
 */
#[AsCommand(
    name: 'payroll:audit',
    description: 'Check the source files for anything that would make the payroll quietly wrong',
)]
final class PayrollAuditCommand extends Command
{
    public function __construct(
        private readonly JsonDecoder $decoder,
        private readonly string $dataDir,
        private readonly float $ratePerPoint,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('data-dir', null, InputOption::VALUE_REQUIRED, 'Directory holding devs.json, tasks.json and commits.json')
            ->addOption('month', 'm', InputOption::VALUE_REQUIRED, 'Reporting month as YYYY-MM, to check the data covers it');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $dataDir = $this->stringOption($input, 'data-dir') ?? $this->dataDir;
        $month = $this->stringOption($input, 'month');

        $io->title('Payroll data audit');
        $io->writeln(sprintf('Reading <info>%s</info>', $dataDir));

        try {
            $dataset = new JsonDataSource($this->decoder, $dataDir)->load();
        } catch (SourceFileException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $findings = new DatasetAudit($this->ratePerPoint)->run($dataset, $month);

        if ([] === $findings) {
            $io->success('Nothing surprising. The files read the way the calculation expects.');

            return Command::SUCCESS;
        }

        foreach ($findings as $finding) {
            $this->render($io, $finding);
        }

        return $this->summarise($io, $findings);
    }

    private function render(SymfonyStyle $io, Finding $finding): void
    {
        $io->writeln(sprintf(
            '%s <options=bold>%s</> %s',
            $this->badge($finding->level),
            $finding->code,
            $finding->message,
        ));

        foreach ($finding->details as $detail) {
            $io->writeln('    '.$detail);
        }

        $io->newLine();
    }

    /**
     * @param list<Finding> $findings
     */
    private function summarise(SymfonyStyle $io, array $findings): int
    {
        $counts = [FindingLevel::Error->value => 0, FindingLevel::Warning->value => 0, FindingLevel::Info->value => 0];

        foreach ($findings as $finding) {
            ++$counts[$finding->level->value];
        }

        $summary = sprintf(
            '%d error(s), %d warning(s), %d note(s)',
            $counts[FindingLevel::Error->value],
            $counts[FindingLevel::Warning->value],
            $counts[FindingLevel::Info->value],
        );

        if (DatasetAudit::hasErrors($findings)) {
            $io->error($summary.' — do not pay this out until the errors above are explained.');

            return Command::FAILURE;
        }

        $io->success($summary.' — nothing fatal.');

        return Command::SUCCESS;
    }

    private function badge(FindingLevel $level): string
    {
        return match ($level) {
            FindingLevel::Error => '<fg=white;bg=red> ERROR </>',
            FindingLevel::Warning => '<fg=black;bg=yellow> WARN  </>',
            FindingLevel::Info => '<fg=black;bg=cyan> NOTE  </>',
        };
    }

    private function stringOption(InputInterface $input, string $name): ?string
    {
        $value = $input->getOption($name);

        return is_string($value) && '' !== $value ? $value : null;
    }
}
