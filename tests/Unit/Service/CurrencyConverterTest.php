<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\CurrencyConverter\Entity\Currency;
use App\CurrencyConverter\Exception\CurrencyNotFoundException;
use App\CurrencyConverter\Exception\ExchangeRateNotFoundException;
use App\CurrencyConverter\Repository\CurrencyRepository;
use App\CurrencyConverter\Repository\ExchangeRateRepository;
use App\CurrencyConverter\Service\CurrencyConverter;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CurrencyConverterTest extends TestCase
{
    private ExchangeRateRepository&MockObject $rateRepo;
    private CurrencyRepository&MockObject $currencyRepo;
    private CurrencyConverter $converter;

    protected function setUp(): void
    {
        $this->rateRepo     = $this->createMock(ExchangeRateRepository::class);
        $this->currencyRepo = $this->createMock(CurrencyRepository::class);
        $this->converter    = new CurrencyConverter($this->rateRepo, $this->currencyRepo);
    }

    private function stubCurrencyExists(string ...$codes): void
    {
        $this->currencyRepo
            ->method('findByCode')
            ->willReturnCallback(function (string $code) use ($codes): ?Currency {
                return in_array(strtoupper($code), $codes, true)
                    ? new Currency($code, $code)
                    : null;
            });
    }

    // -----------------------------------------------------------------
    // Same-currency short-circuit
    // -----------------------------------------------------------------

    public function testSameCurrencyReturnsAmountUnchanged(): void
    {
        // No repo calls should be made
        $this->currencyRepo->expects(self::never())->method('findByCode');

        self::assertSame('123.00', $this->converter->convert(123, 'USD', 'USD'));
    }

    public function testSameCurrencyRespectsScale(): void
    {
        self::assertSame('123.000', $this->converter->convert('123', 'EUR', 'EUR', 3));
    }

    // -----------------------------------------------------------------
    // USD as source (direct multiplication)
    // -----------------------------------------------------------------

    public function testConvertUsdToEur(): void
    {
        $this->stubCurrencyExists('USD', 'EUR');
        $this->rateRepo->method('findRate')
            ->with('USD', 'EUR')
            ->willReturn('0.92000000');

        self::assertSame('92.00', $this->converter->convert('100', 'USD', 'EUR'));
    }

    public function testConvertUsdToRub(): void
    {
        $this->stubCurrencyExists('USD', 'RUB');
        $this->rateRepo->method('findRate')
            ->with('USD', 'RUB')
            ->willReturn('89.12000000');

        self::assertSame('10962.76', $this->converter->convert('123', 'USD', 'RUB'));
    }

    // -----------------------------------------------------------------
    // USD as target (division)
    // -----------------------------------------------------------------

    public function testConvertEurToUsd(): void
    {
        $this->stubCurrencyExists('EUR', 'USD');
        $this->rateRepo->method('findRate')
            ->with('USD', 'EUR')
            ->willReturn('0.92000000');

        // 100 / 0.92 = 108.69...
        $result = $this->converter->convert('100', 'EUR', 'USD');
        self::assertSame('108.69', $result);
    }

    // -----------------------------------------------------------------
    // Cross-rate (triangulation through USD)
    // -----------------------------------------------------------------

    public function testConvertEurToRub(): void
    {
        $this->stubCurrencyExists('EUR', 'RUB');
        $this->rateRepo->method('findRate')->willReturnMap([
            ['USD', 'EUR', '0.92000000'],
            ['USD', 'RUB', '89.12000000'],
        ]);

        // 100 * (89.12 / 0.92) = 100 * 96.869... = 9686.95...
        $expected = bcmul('100', bcdiv('89.12000000', '0.92000000', 10), 2);
        self::assertSame($expected, $this->converter->convert('100', 'EUR', 'RUB'));
    }

    public function testConvertAcceptsIntegerAmount(): void
    {
        $this->stubCurrencyExists('USD', 'EUR');
        $this->rateRepo->method('findRate')->willReturn('0.92000000');

        self::assertSame('92.00', $this->converter->convert(100, 'USD', 'EUR'));
    }

    public function testConvertAcceptsFloatAmount(): void
    {
        $this->stubCurrencyExists('USD', 'EUR');
        $this->rateRepo->method('findRate')->willReturn('1.00000000');

        self::assertSame('99.99', $this->converter->convert(99.99, 'USD', 'EUR'));
    }

    // -----------------------------------------------------------------
    // Error paths
    // -----------------------------------------------------------------

    public function testThrowsCurrencyNotFoundForUnknownSource(): void
    {
        $this->currencyRepo->method('findByCode')->willReturn(null);

        $this->expectException(CurrencyNotFoundException::class);
        $this->expectExceptionMessageMatches('/"ZZZ"/');

        $this->converter->convert('100', 'ZZZ', 'USD');
    }

    public function testThrowsCurrencyNotFoundForUnknownTarget(): void
    {
        $this->currencyRepo
            ->method('findByCode')
            ->willReturnCallback(fn(string $code) => $code === 'USD' ? new Currency('USD', 'US Dollar') : null);

        $this->expectException(CurrencyNotFoundException::class);
        $this->expectExceptionMessageMatches('/"XYZ"/');

        $this->converter->convert('100', 'USD', 'XYZ');
    }

    public function testThrowsExchangeRateNotFoundWhenRateMissing(): void
    {
        $this->stubCurrencyExists('USD', 'EUR');
        $this->rateRepo->method('findRate')->willReturn(null);

        $this->expectException(ExchangeRateNotFoundException::class);

        $this->converter->convert('100', 'USD', 'EUR');
    }
}
