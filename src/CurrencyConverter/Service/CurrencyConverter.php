<?php

declare(strict_types=1);

namespace App\CurrencyConverter\Service;

use App\CurrencyConverter\Exception\CurrencyNotFoundException;
use App\CurrencyConverter\Exception\ExchangeRateNotFoundException;
use App\CurrencyConverter\Repository\CurrencyRepository;
use App\CurrencyConverter\Repository\ExchangeRateRepository;

class CurrencyConverter
{
    public function __construct(
        private readonly ExchangeRateRepository $exchangeRateRepository,
        private readonly CurrencyRepository $currencyRepository,
    ) {}

    /**
     * Converts an amount from one currency to another.
     *
     * All rates are stored with USD as the base. Cross-currency conversion uses
     * USD as an intermediate: amount_to = amount * (rate_usd_to / rate_usd_from).
     *
     * BCMath is used throughout — no float arithmetic.
     *
     * @param string|int|float $amount  Source amount (cast to string internally)
     * @param string           $from    ISO 4217 currency code (e.g. 'EUR')
     * @param string           $to      ISO 4217 currency code (e.g. 'RUB')
     * @param int              $scale   Decimal places in the result (default: 2)
     *
     * @throws CurrencyNotFoundException     If either currency is not in the database
     * @throws ExchangeRateNotFoundException If a required rate is missing
     */
    public function convert(string|int|float $amount, string $from, string $to, int $scale = 2): string
    {
        $amount = (string) $amount;
        $from   = strtoupper($from);
        $to     = strtoupper($to);

        if ($from === $to) {
            return bcadd($amount, '0', $scale);
        }

        $this->assertCurrencyExists($from);
        $this->assertCurrencyExists($to);

        if ($from === 'USD') {
            $rate = $this->requireRate('USD', $to);

            return bcmul($amount, $rate, $scale);
        }

        if ($to === 'USD') {
            $rate = $this->requireRate('USD', $from);

            return bcdiv($amount, $rate, $scale);
        }

        // Cross-rate: source → USD → target
        $rateUsdFrom = $this->requireRate('USD', $from);
        $rateUsdTo   = $this->requireRate('USD', $to);

        // Use higher internal precision to avoid rounding in the intermediate step.
        $crossRate = bcdiv($rateUsdTo, $rateUsdFrom, $scale + 8);

        return bcmul($amount, $crossRate, $scale);
    }

    private function assertCurrencyExists(string $code): void
    {
        if ($this->currencyRepository->findByCode($code) === null) {
            throw new CurrencyNotFoundException($code);
        }
    }

    private function requireRate(string $base, string $target): string
    {
        $rate = $this->exchangeRateRepository->findRate($base, $target);

        if ($rate === null) {
            throw new ExchangeRateNotFoundException($base, $target);
        }

        return $rate;
    }
}
