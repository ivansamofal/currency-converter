<?php

declare(strict_types=1);

namespace App\CurrencyConverter\Controller\Admin;

use App\CurrencyConverter\Repository\ExchangeRateRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/exchange-rates', name: 'admin_exchange_rates_')]
class ExchangeRateController extends AbstractController
{
    public function __construct(
        private readonly ExchangeRateRepository $exchangeRateRepository,
    ) {}

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        $rates = $this->exchangeRateRepository->findAllWithCurrencies();

        return $this->render('@CurrencyConverter/admin/exchange_rates/index.html.twig', [
            'rates' => $rates,
        ]);
    }
}
