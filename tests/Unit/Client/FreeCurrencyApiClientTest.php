<?php

declare(strict_types=1);

namespace App\Tests\Unit\Client;

use App\CurrencyConverter\Client\FreeCurrencyApiClient;
use App\CurrencyConverter\Exception\ApiException;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

class FreeCurrencyApiClientTest extends TestCase
{
    private function makeClient(ResponseInterface $response): FreeCurrencyApiClient
    {
        $http = $this->createMock(HttpClientInterface::class);
        $http->method('request')->willReturn($response);

        return new FreeCurrencyApiClient($http, 'test_key');
    }

    private function makeResponse(int $status, array $body): ResponseInterface
    {
        $response = $this->createMock(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn($status);
        $response->method('toArray')->willReturn($body);

        return $response;
    }

    public function testFetchCurrenciesReturnsMappedDtos(): void
    {
        $client = $this->makeClient($this->makeResponse(200, [
            'data' => [
                'USD' => ['code' => 'USD', 'name' => 'US Dollar'],
                'EUR' => ['code' => 'EUR', 'name' => 'Euro'],
            ],
        ]));

        $currencies = $client->fetchCurrencies();

        self::assertCount(2, $currencies);
        self::assertSame('USD', $currencies['USD']->code);
        self::assertSame('Euro', $currencies['EUR']->name);
    }

    public function testFetchLatestRatesReturnsStrings(): void
    {
        $client = $this->makeClient($this->makeResponse(200, [
            'data' => ['USD' => 1, 'EUR' => 0.92, 'RUB' => 89.12],
        ]));

        $rates = $client->fetchLatestRates();

        self::assertIsString($rates['EUR']);
        self::assertSame('0.92', $rates['EUR']);
        self::assertSame('89.12', $rates['RUB']);
    }

    public function testThrowsApiExceptionOn401(): void
    {
        $this->expectException(ApiException::class);
        $this->expectExceptionMessageMatches('/authentication failed/i');

        $this->makeClient($this->makeResponse(401, []))->fetchLatestRates();
    }

    public function testThrowsApiExceptionOn429(): void
    {
        $this->expectException(ApiException::class);
        $this->expectExceptionMessageMatches('/rate limit/i');

        $this->makeClient($this->makeResponse(429, []))->fetchLatestRates();
    }

    public function testThrowsApiExceptionWhenDataKeyMissing(): void
    {
        $this->expectException(ApiException::class);
        $this->expectExceptionMessageMatches('/missing the "data" key/i');

        $this->makeClient($this->makeResponse(200, ['unexpected' => []]))->fetchLatestRates();
    }
}
