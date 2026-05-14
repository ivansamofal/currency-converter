<?php

declare(strict_types=1);

namespace App\CurrencyConverter\Client;

use App\CurrencyConverter\DTO\CurrencyData;
use App\CurrencyConverter\Exception\ApiException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Keyless alternative backed by frankfurter.app (European Central Bank data, ~30 currencies).
 * Use for local development when no FreeCurrencyAPI key is available.
 *
 * Docs: https://www.frankfurter.app/docs/
 */
class FrankfurterApiClient implements ExchangeRateClientInterface
{
    private const BASE_URL = 'https://api.frankfurter.app';

    public function __construct(private readonly HttpClientInterface $httpClient) {}

    public function fetchCurrencies(): array
    {
        $body = $this->request('/currencies');

        $currencies = [];
        foreach ($body as $code => $name) {
            $currencies[$code] = new CurrencyData(code: $code, name: $name);
        }

        return $currencies;
    }

    public function fetchLatestRates(string $baseCurrency = 'USD'): array
    {
        $body = $this->request('/latest', ['from' => $baseCurrency]);

        $rates = [];

        // Frankfurter omits the base currency from the response; add it explicitly.
        $rates[$baseCurrency] = '1';

        foreach ($body['rates'] as $code => $rate) {
            $rates[$code] = (string) $rate;
        }

        return $rates;
    }

    /**
     * @param array<string, string> $params
     * @return array<string, mixed>
     */
    private function request(string $path, array $params = []): array
    {
        try {
            $response = $this->httpClient->request('GET', self::BASE_URL . $path, [
                'query' => $params,
            ]);

            $statusCode = $response->getStatusCode();

            if ($statusCode !== 200) {
                throw new ApiException(
                    sprintf('Frankfurter API returned status %d for "%s".', $statusCode, $path)
                );
            }

            return $response->toArray();
        } catch (ApiException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new ApiException(
                sprintf('Frankfurter API request to "%s" failed: %s', $path, $e->getMessage()),
                previous: $e,
            );
        }
    }
}
