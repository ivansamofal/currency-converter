<?php

declare(strict_types=1);

namespace App\CurrencyConverter\Exception;

class CurrencyNotFoundException extends \RuntimeException
{
    public function __construct(string $code)
    {
        parent::__construct(sprintf('Currency "%s" not found.', $code));
    }
}
