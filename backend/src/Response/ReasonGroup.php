<?php

declare(strict_types=1);

namespace App\Response;

use App\Payroll\Exclusion\ExcludedRecord;

use function count;

/**
 * Everything excluded for one reason, with what that exclusion cost.
 *
 * The money is the point. "3 tasks excluded" is unfalsifiable; "3 tasks, 13
 * points, $325 withheld because they closed in June" is a statement somebody can
 * check and argue with. Commit groups carry no amount, because commits do not
 * affect pay and reporting $0 against them would read as "these were worthless"
 * rather than "money is not the axis here".
 */
final readonly class ReasonGroup
{
    /**
     * @param list<ExcludedRecord> $items
     */
    public function __construct(
        public string $code,
        public string $title,
        public array $items,
        public ?float $points = null,
        public ?float $amount = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $group = [
            'code' => $this->code,
            'title' => $this->title,
            'count' => count($this->items),
        ];

        if (null !== $this->points && null !== $this->amount) {
            $group['impact'] = ['points' => $this->points, 'amount' => $this->amount];
        }

        $group['items'] = array_map(
            static fn (ExcludedRecord $record): array => [
                'id' => $record->id,
                'subject' => $record->subject,
                'detail' => $record->detail,
            ],
            $this->items,
        );

        return $group;
    }
}
