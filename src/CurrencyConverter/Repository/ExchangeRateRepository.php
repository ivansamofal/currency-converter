<?php

declare(strict_types=1);

namespace App\CurrencyConverter\Repository;

use App\CurrencyConverter\Entity\Currency;
use App\CurrencyConverter\Entity\ExchangeRate;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ExchangeRate>
 */
class ExchangeRateRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ExchangeRate::class);
    }

    public function findByPair(Currency $base, Currency $target): ?ExchangeRate
    {
        return $this->findOneBy([
            'baseCurrency' => $base,
            'targetCurrency' => $target,
        ]);
    }

    /**
     * Returns the raw DECIMAL string (e.g. "0.92000000") for BCMath consumption.
     */
    public function findRate(string $baseCode, string $targetCode): ?string
    {
        $result = $this->createQueryBuilder('er')
            ->select('er.rate')
            ->join('er.baseCurrency', 'base')
            ->join('er.targetCurrency', 'target')
            ->where('base.code = :base')
            ->andWhere('target.code = :target')
            ->setParameter('base', strtoupper($baseCode))
            ->setParameter('target', strtoupper($targetCode))
            ->getQuery()
            ->getOneOrNullResult();

        return $result['rate'] ?? null;
    }

    /**
     * @return ExchangeRate[]
     */
    public function findAllWithCurrencies(): array
    {
        return $this->createQueryBuilder('er')
            ->join('er.baseCurrency', 'base')
            ->join('er.targetCurrency', 'target')
            ->addSelect('base', 'target')
            ->orderBy('target.code', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
