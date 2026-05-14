<?php

declare(strict_types=1);

namespace App\CurrencyConverter\Client;

use App\CurrencyConverter\DTO\CurrencyData;
use App\CurrencyConverter\Exception\ApiException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class FreeCurrencyApiClient implements ExchangeRateClientInterface
{
    private const BASE_URL = 'https://api.freecurrencyapi.com/v1';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $apiKey,
    ) {}

    /**
     * Fetches all available currencies from the API.
     *
     * @return array<string, CurrencyData> keyed by currency code
     */
    public function fetchCurrencies(): array
    {
        $data = $this->request('/currencies');

        $currencies = [];
        foreach ($data['data'] as $code => $info) {
            $currencies[$code] = new CurrencyData(
                code: $info['code'],
                name: $info['name'],
            );
        }

        return $currencies;
    }

    /**
     * Fetches latest exchange rates relative to the given base currency.
     *
     * Rates are returned as strings to avoid float precision loss before BCMath operations.
     *
     * @return array<string, string> e.g. ['EUR' => '0.92000000', 'RUB' => '89.12000000']
     */
    public function fetchLatestRates(string $baseCurrency = 'USD'): array
    {
        $data = $this->request('/latest', ['base_currency' => $baseCurrency]);

        $rates = [];
        foreach ($data['data'] as $code => $rate) {
            $rates[$code] = (string) $rate;
        }

        return $rates;
    }

    /**
     * @param array<string, string> $params
     * @return array<string, mixed>
     * @throws ApiException
     */
    private function request(string $path, array $params = []): array
    {
        try {
            $response = $this->httpClient->request('GET', self::BASE_URL . $path, [
                'headers' => [
                    'apikey' => $this->apiKey,
                ],
                'query' => $params,
            ]);

            $statusCode = $response->getStatusCode();

            if ($statusCode === 401 || $statusCode === 403) {
                throw new ApiException('FreeCurrencyAPI authentication failed. Check your API key.');
            }

            if ($statusCode === 429) {
                throw new ApiException('FreeCurrencyAPI rate limit exceeded.');
            }

            if ($statusCode !== 200) {
                throw new ApiException(
                    sprintf('FreeCurrencyAPI returned unexpected status %d for path "%s".', $statusCode, $path)
                );
            }

            $body = $response->toArray();

            if (!array_key_exists('data', $body)) {
                throw new ApiException('FreeCurrencyAPI response is missing the "data" key.');
            }

            return $body;
        } catch (ApiException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new ApiException(
                sprintf('FreeCurrencyAPI request to "%s" failed: %s', $path, $e->getMessage()),
                previous: $e,
            );
        }
    }
}
