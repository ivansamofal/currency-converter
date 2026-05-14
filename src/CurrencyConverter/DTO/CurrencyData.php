<?php

declare(strict_types=1);

namespace App\CurrencyConverter\DTO;

final readonly class CurrencyData
{
    public function __construct(
        public string $code,
        public string $name,
    ) {}
}
