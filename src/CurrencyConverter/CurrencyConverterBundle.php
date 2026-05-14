<?php

declare(strict_types=1);

namespace App\CurrencyConverter;

use Symfony\Component\HttpKernel\Bundle\Bundle;

class CurrencyConverterBundle extends Bundle
{
    public function getPath(): string
    {
        return __DIR__;
    }
}
