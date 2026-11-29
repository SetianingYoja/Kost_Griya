<?php

namespace Tests\Feature;

use App\Models\Kamar;
use App\Models\Perpanjangan;
use App\Models\Sewa;
use App\Models\TipeKamar;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ExpireLeasesTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function test_marks_expired_lease_as_finished_and_frees_room()
    {
        $user = User::factory()->create();
        $tipeKamar = TipeKamar::create([
            'nama_tipe' => 'Standard',
            'slug' => 'standard',
            'harga_bulanan' => 1000000,
        ]);
        $kamar = Kamar::create([
            'tipe_kamar_id' => $tipeKamar->id,
            'nomor_kamar' => '101',
            'lantai' => 1,
            'harga' => 1000000,
            'status' => 'Terisi',
        ]);

        $sewa = Sewa::create([
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'booking_id' => null,
            'tanggal_mulai' => Carbon::now(),
            'tanggal_selesai' => Carbon::yesterday(),
            'status' => 'Aktif',
            'harga_per_bulan' => 1000000,
        ]);

        $this->artisan('expire:leases')->assertExitCode(0);

        $sewa->refresh();
        $kamar->refresh();

        $this->assertEquals('Selesai', $sewa->status);
        $this->assertEquals('Tersedia', $kamar->status);
    }

    /** @test */
    public function test_does_not_expire_lease_when_end_date_is_future()
    {
        $user = User::factory()->create();
        $tipeKamar = TipeKamar::create([
            'nama_tipe' => 'Standard',
            'slug' => 'standard',
            'harga_bulanan' => 1000000,
        ]);
        $kamar = Kamar::create([
            'tipe_kamar_id' => $tipeKamar->id,
            'nomor_kamar' => '101',
            'lantai' => 1,
            'harga' => 1000000,
            'status' => 'Terisi',
        ]);

        $sewa = Sewa::create([
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'booking_id' => null,
            'tanggal_mulai' => Carbon::now(),
            'tanggal_selesai' => Carbon::tomorrow(),
            'status' => 'Aktif',
            'harga_per_bulan' => 1000000,
        ]);

        $this->artisan('expire:leases');

        $sewa->refresh();

        $this->assertEquals('Aktif', $sewa->status);
    }

    /** @test */
    public function test_active_tenant_not_listed_after_expiration()
    {
        $user = User::factory()->create();
        $tipeKamar = TipeKamar::create([
            'nama_tipe' => 'Standard',
            'slug' => 'standard',
            'harga_bulanan' => 1000000,
        ]);
        $kamar = Kamar::create([
            'tipe_kamar_id' => $tipeKamar->id,
            'nomor_kamar' => '101',
            'lantai' => 1,
            'harga' => 1000000,
            'status' => 'Terisi',
        ]);

        $sewa = Sewa::create([
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'booking_id' => null,
            'tanggal_mulai' => Carbon::now(),
            'tanggal_selesai' => Carbon::yesterday(),
            'status' => 'Aktif',
            'harga_per_bulan' => 1000000,
        ]);

        $this->artisan('expire:leases');

        $activeExists = $user->sewas()
            ->where('status', 'Aktif')
            ->exists();

        $this->assertFalse(
            $activeExists,
            'Expired tenant should not have active lease'
        );
    }

    /** @test */
    public function test_pending_extension_does_not_prevent_lease_expiration()
    {
        $user = User::factory()->create();
        $tipeKamar = TipeKamar::create([
            'nama_tipe' => 'Standard',
            'slug' => 'standard',
            'harga_bulanan' => 1000000,
        ]);
        $kamar = Kamar::create([
            'tipe_kamar_id' => $tipeKamar->id,
            'nomor_kamar' => '101',
            'lantai' => 1,
            'harga' => 1000000,
            'status' => 'Terisi',
        ]);

        $sewa = Sewa::create([
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'booking_id' => null,
            'tanggal_mulai' => Carbon::now(),
            'tanggal_selesai' => Carbon::yesterday(),
            'status' => 'Aktif',
            'harga_per_bulan' => 1000000,
        ]);

        $perpanjangan = Perpanjangan::create([
            'sewa_id' => $sewa->id,
            'user_id' => $user->id,
            'durasi_bulan' => 1,
            'tanggal_mulai_baru' => Carbon::now(),
            'tanggal_selesai_baru' => Carbon::now()->addMonth(),
            'nominal_total' => 0,
            'status' => 'Menunggu Validasi',
        ]);
        // ensure relation exists but not affect expiration logic

        $this->artisan('expire:leases')->assertExitCode(0);

        $sewa->refresh();

        $this->assertEquals('Selesai', $sewa->status);
    }
}
