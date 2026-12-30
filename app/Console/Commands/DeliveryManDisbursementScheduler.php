<?php

namespace App\Console\Commands;

use App\Services\AutomaticPayouts;
use Illuminate\Console\Command;

/** The server's own timetable (crontab) may still call this from before AD-8. The app keeps the time itself now, so a wrong moment does nothing. */
class DeliveryManDisbursementScheduler extends Command
{
    protected $signature = 'dm:disbursement';
    protected $description = 'Makes the automatic payouts of riders, when their day and time have come';

    public function handle(): int
    {
        $list = AutomaticPayouts::makeDue('delivery_man');
        $this->info($list ? "Made payouts $list->id." : 'Nothing is due now.');

        return self::SUCCESS;
    }
}
