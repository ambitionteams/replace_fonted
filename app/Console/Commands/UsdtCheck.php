<?php

namespace App\Console\Commands;

use App\Services\Usdt\UsdtPayments;
use Illuminate\Console\Command;

/** Every minute: reads the public chains while a USDT payment is open, and credits the ones that arrived. */
class UsdtCheck extends Command
{
    protected $signature = 'usdt:check';

    protected $description = 'Confirm open USDT payments from the public chains';

    public function handle(UsdtPayments $payments): int
    {
        $this->info($payments->check().' payment(s) confirmed.');

        return self::SUCCESS;
    }
}
