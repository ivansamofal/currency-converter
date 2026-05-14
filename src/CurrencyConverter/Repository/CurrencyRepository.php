<?php

declare(strict_types=1);

namespace App\CurrencyConverter\Repository;

use App\CurrencyConverter\Entity\Currency;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Currency>
 */
class CurrencyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Currency::class);
    }

    public function findByCode(string $code): ?Currency
    {
        return $this->findOneBy(['code' => strtoupper($code)]);
    }

    /**
     * @return array<string, Currency> keyed by currency code
     */
    public function findAllIndexedByCode(): array
    {
        $result = [];
        foreach ($this->findAll() as $currency) {
            $result[$currency->getCode()] = $currency;
        }

        return $result;
    }
}
