<?php

namespace App\Console\Commands;

use App\Models\Kamar;
use App\Models\Perpanjangan;
use App\Models\RiwayatAktivitas;
use App\Models\Sewa;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpireLeases extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'expire:leases';

    /**
     * The console command description.
     */
    protected $description = 'Mark active leases whose end date has passed as finished and free rooms when appropriate.';

    public function handle(): int
    {
        $today = Carbon::today();
        $processed = 0;

        DB::transaction(function () use ($today, &$processed) {
            // Grab all active leases whose end date is before today.
            $sewas = Sewa::where('status', 'Aktif')
                ->whereDate('tanggal_selesai', '<', $today)
                ->lockForUpdate()
                ->get();

            foreach ($sewas as $sewa) {
                // Skip if there is any perpanjangan that is still pending or active.
                $hasActivePerpanjangan = Perpanjangan::where('sewa_id', $sewa->id)
                    ->where('status', 'Aktif')
                    ->exists();

                if ($hasActivePerpanjangan) {
                    continue;
                }

                // Mark lease as finished.
                $sewa->status = 'Selesai';
                $sewa->save();

                // Use the model method to free the room if possible.
                $kamar = Kamar::where('id', $sewa->kamar_id)
                    ->lockForUpdate()
                    ->first();
                if ($kamar) {
                    $kamar->releaseIfAvailable();
                }

                // Log activity – optional but useful for audit.
                RiwayatAktivitas::catat(
                    $sewa->user_id,
                    'Masa Sewa Berakhir',
                    "Sewa kamar {$sewa->kamar->nomor_kamar} berakhir pada {$sewa->tanggal_selesai->format('d M Y')} dan dipindahkan ke status Selesai.",
                    'info'
                );

                $processed++;
            }
        });

        $this->info("Processed {$processed} lease(s) for expiration.");

        return self::SUCCESS;
    }
}
