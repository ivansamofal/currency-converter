<?php

declare(strict_types=1);

namespace App\CurrencyConverter\Controller\Api;

use App\CurrencyConverter\RateLimit\Attribute\RateLimit;
use App\CurrencyConverter\Repository\ExchangeRateRepository;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/currency', name: 'api_currency_rates_')]
#[OA\Tag(name: 'Currency Conversion')]
class ExchangeRateController extends AbstractController
{
    public function __construct(
        private readonly ExchangeRateRepository $exchangeRateRepository,
    ) {}

    #[RateLimit]
    #[Route('/rates', name: 'rates', methods: ['GET'])]
    #[OA\Get(
        path: '/api/currency/rates',
        operationId: 'listExchangeRates',
        summary: 'List all stored exchange rates',
        description: 'Returns every USD-based exchange rate stored in the database, along with the timestamp of the last update.',
    )]
    #[OA\Response(
        response: 200,
        description: 'Array of exchange rates',
        content: new OA\JsonContent(
            type: 'array',
            items: new OA\Items(
                properties: [
                    new OA\Property(property: 'base',       type: 'string', example: 'USD'),
                    new OA\Property(property: 'target',     type: 'string', example: 'RUB'),
                    new OA\Property(property: 'rate',       type: 'string', example: '89.12340000'),
                    new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', example: '2024-01-15T02:00:00+00:00'),
                ],
                type: 'object',
            ),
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
    public function rates(): JsonResponse
    {
        $rates = $this->exchangeRateRepository->findAllWithCurrencies();

        $data = array_map(static function (\App\CurrencyConverter\Entity\ExchangeRate $rate): array {
            return [
                'base'       => $rate->getBaseCurrency()->getCode(),
                'target'     => $rate->getTargetCurrency()->getCode(),
                'rate'       => $rate->getRate(),
                'updated_at' => $rate->getUpdatedAt()->format(\DateTimeInterface::ATOM),
            ];
        }, $rates);

        return $this->json($data);
    }
}
