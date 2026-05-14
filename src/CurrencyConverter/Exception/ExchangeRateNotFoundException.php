<?php

declare(strict_types=1);

namespace App\CurrencyConverter\Exception;

class ExchangeRateNotFoundException extends \RuntimeException
{
    public function __construct(string $base, string $target)
    {
        parent::__construct(sprintf('Exchange rate "%s" → "%s" not found.', $base, $target));
    }
}
