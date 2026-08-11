<?php

declare(strict_types=1);

namespace App\Audit;

use App\Model\Dataset;
use App\Payroll\DeveloperDirectory;

/**
 * One family of questions about the dataset.
 *
 * Split apart so each check states a single concern: whether the fields are the
 * ones we think, whether the vocabulary is familiar, whether the names line up
 * with the roster, whether the shape is plausible. Adding a check is a new class
 * and a line in DatasetAudit, not another branch in a growing method.
 */
interface DatasetCheck
{
    /**
     * @return list<Finding>
     */
    public function run(Dataset $dataset, DeveloperDirectory $directory, ?string $month): array;
}
