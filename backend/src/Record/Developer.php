<?php

declare(strict_types=1);

namespace App\Record;

/**
 * One person on the payroll roster.
 *
 * Carries both identities deliberately: the tracker knows them by display name,
 * git knows them by login, and reconciling the two is a rule of the calculation
 * rather than an implementation detail.
 */
final readonly class Developer
{
    public function __construct(
        public string $name,
        public string $login,
        public float $fixedSalary,
    ) {
    }
}
