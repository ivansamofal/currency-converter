<?php

declare(strict_types=1);

namespace App\CurrencyConverter\Command;

use App\CurrencyConverter\Service\ExchangeRateUpdater;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'currency:rates:update',
    description: 'Fetch latest exchange rates from FreeCurrencyAPI and persist them.',
)]
class UpdateExchangeRatesCommand extends Command
{
    public function __construct(private readonly ExchangeRateUpdater $updater)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $io->info('Fetching exchange rates from FreeCurrencyAPI…');
            $this->updater->update();
            $io->success('Exchange rates updated successfully.');

            return Command::SUCCESS;
        } catch (\Throwable $e) {
            $io->error(sprintf('Update failed: %s', $e->getMessage()));

            return Command::FAILURE;
        }
    }
}
