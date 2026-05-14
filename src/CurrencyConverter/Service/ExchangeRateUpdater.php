<?php

declare(strict_types=1);

namespace App\CurrencyConverter\Service;

use App\CurrencyConverter\Client\ExchangeRateClientInterface;
use App\CurrencyConverter\Entity\Currency;
use App\CurrencyConverter\Entity\ExchangeRate;
use App\CurrencyConverter\Repository\CurrencyRepository;
use App\CurrencyConverter\Repository\ExchangeRateRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

class ExchangeRateUpdater
{
    public function __construct(
        private readonly ExchangeRateClientInterface $apiClient,
        private readonly EntityManagerInterface $entityManager,
        private readonly CurrencyRepository $currencyRepository,
        private readonly ExchangeRateRepository $exchangeRateRepository,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Full update cycle: sync currencies then sync rates.
     * On failure, logs the error and re-throws so callers can handle it.
     */
    public function update(): void
    {
        $this->logger->info('Starting exchange rate update.');

        try {
            $this->syncCurrencies();
            $this->syncRates();
            $this->logger->info('Exchange rate update completed.');
        } catch (\Throwable $e) {
            $this->logger->error('Exchange rate update failed.', [
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Fetches the full currency list from the API and inserts any codes not yet in the DB.
     * Existing currencies are not modified to prevent overwriting manual edits.
     */
    private function syncCurrencies(): void
    {
        $apiCurrencies  = $this->apiClient->fetchCurrencies();
        $existingByCode = $this->currencyRepository->findAllIndexedByCode();
        $added          = 0;

        foreach ($apiCurrencies as $code => $dto) {
            if (isset($existingByCode[$code])) {
                continue;
            }

            $this->entityManager->persist(new Currency($dto->code, $dto->name));
            ++$added;
        }

        if ($added > 0) {
            $this->entityManager->flush();
            $this->logger->info('Persisted new currencies.', ['count' => $added]);
        }
    }

    /**
     * Fetches latest rates (USD base) and upserts each row in exchange_rate.
     * Unknown target codes (not yet in currency table) are skipped with a warning.
     */
    private function syncRates(): void
    {
        $rates      = $this->apiClient->fetchLatestRates('USD');
        $currencies = $this->currencyRepository->findAllIndexedByCode();

        $baseCurrency = $currencies['USD'] ?? null;

        if ($baseCurrency === null) {
            throw new \RuntimeException(
                'USD is missing from the currency table. Run syncCurrencies() first.'
            );
        }

        $now     = new \DateTimeImmutable();
        $updated = 0;
        $created = 0;

        foreach ($rates as $targetCode => $rate) {
            if (!isset($currencies[$targetCode])) {
                $this->logger->warning('Skipping rate for unknown currency.', ['code' => $targetCode]);
                continue;
            }

            $targetCurrency = $currencies[$targetCode];
            $existing       = $this->exchangeRateRepository->findByPair($baseCurrency, $targetCurrency);

            if ($existing !== null) {
                $existing->update($rate, $now);
                ++$updated;
            } else {
                $this->entityManager->persist(new ExchangeRate($baseCurrency, $targetCurrency, $rate, $now));
                ++$created;
            }
        }

        $this->entityManager->flush();
        $this->logger->info('Exchange rates synced.', ['created' => $created, 'updated' => $updated]);
    }
}
