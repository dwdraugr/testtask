<?php

declare(strict_types=1);

namespace App\Command;

use App\Payroll\InvalidPeriodException;
use App\Payroll\PayrollCalculator;
use App\Payroll\Period;
use App\Reader\JsonDataSource;
use App\Reader\JsonDecoder;
use App\Reader\SourceFileException;
use App\Response\DeveloperRow;
use App\Response\ReasonGroup;

use function count;
use function is_string;
use function sprintf;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\TableSeparator;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Prints a month's payroll in the terminal.
 *
 * Exists so the figures can be checked against GROUND_TRUTH.md without starting
 * a server or a browser — and so a reviewer with no Node installed can still see
 * the numbers.
 */
#[AsCommand(
    name: 'payroll:show',
    description: 'Print the payroll for a month',
)]
final class PayrollShowCommand extends Command
{
    public function __construct(
        private readonly JsonDecoder $decoder,
        private readonly PayrollCalculator $calculator,
        private readonly string $dataDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('month', 'm', InputOption::VALUE_REQUIRED, 'Reporting month as YYYY-MM', '2026-07')
            ->addOption('data-dir', null, InputOption::VALUE_REQUIRED, 'Directory holding the three JSON files');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $period = Period::fromMonth($this->option($input, 'month', '2026-07'));
            $dataset = new JsonDataSource($this->decoder, $this->option($input, 'data-dir', $this->dataDir))->load();
        } catch (InvalidPeriodException|SourceFileException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $result = $this->calculator->calculate($dataset, $period);

        $io->title('Payroll for '.$result->month);
        $io->table(
            ['Developer', 'Tasks', 'Points', 'Piece', 'Fixed', 'Total', 'Active days', 'Commits'],
            [
                ...array_map($this->row(...), $result->developers),
                new TableSeparator(),
                [
                    '<options=bold>Totals</>',
                    (string) $result->totals->tasks,
                    $this->number($result->totals->points),
                    $this->money($result->totals->piece),
                    $this->money($result->totals->fixed),
                    '<options=bold>'.$this->money($result->totals->total).'</>',
                    '',
                    '',
                ],
            ],
        );

        $this->renderExclusions($io, 'Tasks', $result->excluded->taskGroups);
        $this->renderExclusions($io, 'Commits', $result->excluded->commitGroups);

        $io->writeln(sprintf(
            '<comment>%d estimate(s) imputed, %d warning(s).</comment>',
            count($result->excluded->imputed),
            count($result->excluded->warnings),
        ));

        return Command::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function row(DeveloperRow $developer): array
    {
        return [
            $developer->name,
            (string) $developer->tasks,
            $this->number($developer->points),
            $this->money($developer->piece),
            $this->money($developer->fixed),
            $this->money($developer->total),
            (string) $developer->activeDays,
            (string) $developer->commits,
        ];
    }

    /**
     * Rendered from the typed groups rather than from the serialised payload:
     * re-parsing our own JSON would mean re-checking shapes we already know.
     *
     * @param list<ReasonGroup> $groups
     */
    private function renderExclusions(SymfonyStyle $io, string $heading, array $groups): void
    {
        $total = 0;

        foreach ($groups as $group) {
            $total += count($group->items);
        }

        $io->section(sprintf('%s excluded: %d', $heading, $total));

        if ([] === $groups) {
            $io->writeln('  <info>nothing withheld</info>');

            return;
        }

        foreach ($groups as $group) {
            $io->writeln(sprintf(
                '  <info>%-32s</info> %3d%s',
                $group->code,
                count($group->items),
                null === $group->amount ? '' : sprintf(' — %s withheld', $this->money($group->amount)),
            ));
        }
    }

    private function option(InputInterface $input, string $name, string $default): string
    {
        $value = $input->getOption($name);

        return is_string($value) && '' !== $value ? $value : $default;
    }

    private function number(float $value): string
    {
        return $value === floor($value) ? (string) (int) $value : rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    private function money(float $value): string
    {
        return '$'.number_format($value, 2, '.', ',');
    }
}
