<?php

namespace App\Console\Commands;

use App\Models\BusinessSetting;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;

class DeliveryManDisbursementScheduler extends Command
{
    protected $signature = 'dm:disbursement';
    protected $description = 'DeliveryMan disbursement scheduling based on business settings';

    public function __construct()
    {
        parent::__construct();
    }

    public function handle()
    {
        \App\Services\AutomaticPayouts::make('delivery_man');
        $this->info('DeliveryMan disbursement scheduler executed successfully.');
    }
}
