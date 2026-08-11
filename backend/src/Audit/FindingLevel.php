<?php

declare(strict_types=1);

namespace App\Audit;

enum FindingLevel: string
{
    /** Worth knowing before trusting the figures, but nothing is wrong. */
    case Info = 'info';

    /** Something deviates from what the contract describes; the result may still be right. */
    case Warning = 'warning';

    /**
     * The data almost certainly does not mean what the calculation assumes.
     * A payroll produced from it should not be paid out without a human looking
     * first, so the audit command exits non-zero on this.
     */
    case Error = 'error';

    public function label(): string
    {
        return match ($this) {
            self::Info => 'INFO',
            self::Warning => 'WARNING',
            self::Error => 'ERROR',
        };
    }
}
