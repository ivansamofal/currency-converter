<?php

declare(strict_types=1);

namespace App\CurrencyConverter\MessageHandler;

use App\CurrencyConverter\Message\UpdateExchangeRatesMessage;
use App\CurrencyConverter\Service\ExchangeRateUpdater;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
class UpdateExchangeRatesMessageHandler
{
    public function __construct(private readonly ExchangeRateUpdater $updater) {}

    public function __invoke(UpdateExchangeRatesMessage $message): void
    {
        $this->updater->update();
    }
}
