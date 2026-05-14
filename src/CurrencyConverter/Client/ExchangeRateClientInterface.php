<?php

declare(strict_types=1);

namespace App\CurrencyConverter\Client;

use App\CurrencyConverter\DTO\CurrencyData;

interface ExchangeRateClientInterface
{
    /**
     * @return array<string, CurrencyData> keyed by ISO 4217 code
     */
    public function fetchCurrencies(): array;

    /**
     * @return array<string, string> e.g. ['EUR' => '0.92', 'RUB' => '89.12']
     */
    public function fetchLatestRates(string $baseCurrency = 'USD'): array;
}
