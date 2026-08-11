<?php

declare(strict_types=1);

namespace App\Response;

/**
 * One month's payroll, ready to serialise.
 */
final readonly class PayrollResult
{
    /**
     * @param list<DeveloperRow> $developers
     */
    public function __construct(
        public string $month,
        public Totals $totals,
        public array $developers,
        public ExclusionReport $excluded,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'month' => $this->month,
            'totals' => $this->totals->toArray(),
            'developers' => array_map(static fn (DeveloperRow $row): array => $row->toArray(), $this->developers),
            'excluded' => $this->excluded->toArray(),
            'imputed' => $this->excluded->imputed,
            'warnings' => $this->excluded->warnings,
        ];
    }
}
