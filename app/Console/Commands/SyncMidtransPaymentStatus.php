<?php

namespace App\Console\Commands;

use App\Services\MidtransPaymentSynchronizer;
use Illuminate\Console\Command;

class SyncMidtransPaymentStatus extends Command
{
    protected $signature = 'midtrans:sync-status {order_id : The Midtrans order ID to synchronize}';

    protected $description = 'Synchronize a QRIS payment with the Midtrans transaction status API.';

    public function handle(MidtransPaymentSynchronizer $synchronizer): int
    {
        $result = $synchronizer->synchronize((string) $this->argument('order_id'));

        if ($result['status'] === 'updated') {
            $this->info($result['message']);
        } else {
            $this->comment($result['message']);
        }

        return self::SUCCESS;
    }
}
