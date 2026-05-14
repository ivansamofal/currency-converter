<?php

declare(strict_types=1);

namespace App\CurrencyConverter\Controller\Api;

use App\CurrencyConverter\Exception\CurrencyNotFoundException;
use App\CurrencyConverter\Exception\ExchangeRateNotFoundException;
use App\CurrencyConverter\RateLimit\Attribute\RateLimit;
use App\CurrencyConverter\Service\CurrencyConverter;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/currency', name: 'api_currency_')]
#[OA\Tag(name: 'Currency Conversion')]
class ConvertController extends AbstractController
{
    public function __construct(private readonly CurrencyConverter $converter) {}

    #[RateLimit]
    #[Route('/convert', name: 'convert', methods: ['GET'])]
    #[OA\Get(
        path: '/api/currency/convert',
        operationId: 'convertCurrency',
        summary: 'Convert an amount from one currency to another',
        description: 'Uses stored exchange rates (updated daily). All arithmetic is done with BCMath — no float rounding errors.',
    )]
    #[OA\Parameter(
        name: 'from',
        in: 'query',
        required: true,
        description: 'Source currency ISO 4217 code',
        schema: new OA\Schema(type: 'string', example: 'USD'),
    )]
    #[OA\Parameter(
        name: 'to',
        in: 'query',
        required: true,
        description: 'Target currency ISO 4217 code',
        schema: new OA\Schema(type: 'string', example: 'RUB'),
    )]
    #[OA\Parameter(
        name: 'amount',
        in: 'query',
        required: true,
        description: 'Amount to convert (numeric string)',
        schema: new OA\Schema(type: 'string', example: '123'),
    )]
    #[OA\Parameter(
        name: 'scale',
        in: 'query',
        required: false,
        description: 'Decimal places in the result (0–10, default 2)',
        schema: new OA\Schema(type: 'integer', default: 2, minimum: 0, maximum: 10),
    )]
    #[OA\Response(
        response: 200,
        description: 'Conversion result',
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'from',   type: 'string', example: 'USD'),
                new OA\Property(property: 'to',     type: 'string', example: 'RUB'),
                new OA\Property(property: 'amount', type: 'string', example: '123'),
                new OA\Property(property: 'result', type: 'string', example: '10961.76'),
            ],
            type: 'object',
        ),
    )]
    #[OA\Response(
        response: 422,
        description: 'Validation error — missing or invalid query parameters',
        content: new OA\JsonContent(
            properties: [
                new OA\Property(
                    property: 'errors',
                    type: 'object',
                    example: ['from' => 'Required.', 'amount' => 'Must be a numeric value.'],
                ),
            ],
            type: 'object',
        ),
    )]
    #[OA\Response(
        response: 404,
        description: 'Currency code or exchange rate not found',
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'error', type: 'string', example: 'Currency "XYZ" not found.'),
            ],
            type: 'object',
        ),
    )]
    #[OA\Response(
        response: 429,
        description: 'Rate limit exceeded — max 30 requests per minute per IP',
        headers: [
            new OA\Header(header: 'Retry-After', description: 'Seconds until the limit resets', schema: new OA\Schema(type: 'integer')),
            new OA\Header(header: 'X-RateLimit-Limit', description: 'Maximum requests per window', schema: new OA\Schema(type: 'integer')),
            new OA\Header(header: 'X-RateLimit-Remaining', description: 'Requests remaining in current window', schema: new OA\Schema(type: 'integer')),
            new OA\Header(header: 'X-RateLimit-Reset', description: 'Unix timestamp when the window resets', schema: new OA\Schema(type: 'integer')),
        ],
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'error',       type: 'string',  example: 'Too many requests.'),
                new OA\Property(property: 'retry_after', type: 'integer', example: 42),
            ],
            type: 'object',
        ),
    )]
    public function convert(Request $request): JsonResponse
    {
        $from   = strtoupper((string) $request->query->get('from', ''));
        $to     = strtoupper((string) $request->query->get('to', ''));
        $amount = $request->query->get('amount', '');
        $scale  = (int) $request->query->get('scale', 2);

        $errors = $this->validate($from, $to, $amount, $scale);
        if ($errors !== []) {
            return $this->json(['errors' => $errors], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $result = $this->converter->convert((string) $amount, $from, $to, $scale);
        } catch (CurrencyNotFoundException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        } catch (ExchangeRateNotFoundException $e) {
            return $this->json(['error' => $e->getMessage()], Response::HTTP_NOT_FOUND);
        }

        return $this->json([
            'from'   => $from,
            'to'     => $to,
            'amount' => (string) $amount,
            'result' => $result,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function validate(string $from, string $to, mixed $amount, int $scale): array
    {
        $errors = [];

        if ($from === '') {
            $errors['from'] = 'Required.';
        }

        if ($to === '') {
            $errors['to'] = 'Required.';
        }

        if ($amount === '' || $amount === null) {
            $errors['amount'] = 'Required.';
        } elseif (!is_numeric($amount)) {
            $errors['amount'] = 'Must be a numeric value.';
        } elseif (bccomp((string) $amount, '0', 10) < 0) {
            $errors['amount'] = 'Must be greater than or equal to zero.';
        }

        if ($scale < 0 || $scale > 10) {
            $errors['scale'] = 'Must be between 0 and 10.';
        }

        return $errors;
    }
}
