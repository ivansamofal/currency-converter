<?php

declare(strict_types=1);

namespace App\CurrencyConverter\Command;

use App\CurrencyConverter\Exception\CurrencyNotFoundException;
use App\CurrencyConverter\Exception\ExchangeRateNotFoundException;
use App\CurrencyConverter\Service\CurrencyConverter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'currency:convert',
    description: 'Convert an amount from one currency to another.',
)]
class ConvertCurrencyCommand extends Command
{
    public function __construct(private readonly CurrencyConverter $converter)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('amount', InputArgument::REQUIRED, 'Amount to convert')
            ->addArgument('from',   InputArgument::REQUIRED, 'Source currency code (e.g. USD)')
            ->addArgument('to',     InputArgument::REQUIRED, 'Target currency code (e.g. RUB)')
            ->addOption('scale',  's', InputOption::VALUE_REQUIRED, 'Decimal places', 2);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $amount = $input->getArgument('amount');
        $from   = strtoupper($input->getArgument('from'));
        $to     = strtoupper($input->getArgument('to'));
        $scale  = (int) $input->getOption('scale');

        try {
            $result = $this->converter->convert($amount, $from, $to, $scale);
            $io->success(sprintf('%s %s = %s %s', $amount, $from, $result, $to));

            return Command::SUCCESS;
        } catch (CurrencyNotFoundException | ExchangeRateNotFoundException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
    }
}
