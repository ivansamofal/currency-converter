<?php

declare(strict_types=1);

namespace App\CurrencyConverter\Scheduler;

use App\CurrencyConverter\Message\UpdateExchangeRatesMessage;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Triggers a daily exchange rate update at 02:00 UTC.
 *
 * Alternative: use OS cron instead of this scheduler:
 *   0 2 * * * php /path/to/project/bin/console currency:rates:update
 */
#[AsSchedule('currency_converter')]
class UpdateRatesSchedule implements ScheduleProviderInterface
{
    private ?Schedule $schedule = null;

    public function __construct(private readonly CacheInterface $cache) {}

    public function getSchedule(): Schedule
    {
        return $this->schedule ??= (new Schedule())
            ->add(RecurringMessage::cron('0 2 * * *', new UpdateExchangeRatesMessage()))
            ->stateful($this->cache);
    }
}
