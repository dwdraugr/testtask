<?php

declare(strict_types=1);

namespace App\Controller;

use App\Payroll\InvalidPeriodException;
use App\Payroll\PayrollCalculator;
use App\Payroll\Period;
use App\Reader\JsonDataSource;
use App\Reader\JsonDecoder;
use App\Reader\SourceFileException;

use function is_string;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The payroll endpoint.
 *
 * Deliberately thin: pick a month, load the files, hand both to the calculator,
 * serialise. Every rule that decides what somebody is paid lives in src/Payroll,
 * where it can be tested against a handful of records without an HTTP kernel.
 */
final class PayrollController
{
    public function __construct(
        private readonly JsonDecoder $decoder,
        private readonly PayrollCalculator $calculator,
        private readonly string $dataDir,
    ) {
    }

    #[Route('/api/payroll', name: 'api_payroll', methods: ['GET'])]
    public function __invoke(Request $request): JsonResponse
    {
        $requested = $request->query->get('month');

        if (!is_string($requested) || '' === trim($requested)) {
            return $this->error(
                'The month parameter is required, written as YYYY-MM.',
                Response::HTTP_BAD_REQUEST,
            );
        }

        try {
            $period = Period::fromMonth($requested);
        } catch (InvalidPeriodException $e) {
            return $this->error($e->getMessage(), Response::HTTP_BAD_REQUEST);
        }

        try {
            $dataset = new JsonDataSource($this->decoder, $this->dataDir)->load();
        } catch (SourceFileException $e) {
            // A file that will not load is an operational fault, not a bad
            // request. Reporting it as one would send the caller looking for a
            // mistake in their own query.
            return $this->error(
                'The payroll data could not be read: '.$e->getMessage(),
                Response::HTTP_INTERNAL_SERVER_ERROR,
            );
        }

        return new JsonResponse(
            $this->calculator->calculate($dataset, $period)->toArray(),
            Response::HTTP_OK,
            [],
            false,
        );
    }

    private function error(string $message, int $status): JsonResponse
    {
        return new JsonResponse(['error' => $message], $status);
    }
}
