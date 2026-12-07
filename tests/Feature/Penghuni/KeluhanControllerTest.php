<?php

namespace Tests\Feature\Penghuni;

use App\Models\Booking;
use App\Models\Kamar;
use App\Models\Pembayaran;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Sewa;
use App\Models\TipeKamar;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KeluhanControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_dp_dibayar_allows_complaint_submission_for_an_active_booking_and_lease(): void
    {
        $records = $this->createRentalRecords();

        $response = $this->actingAs($records['user'])->post(route('penghuni.keluhan.store'), [
            'judul' => 'Lampu kamar mati',
            'isi' => 'Lampu utama kamar tidak menyala.',
        ]);

        $response->assertRedirect(route('penghuni.keluhan.index'));
        $this->assertDatabaseHas('keluhans', [
            'user_id' => $records['user']->id,
            'kamar_id' => $records['kamar']->id,
            'judul' => 'Lampu kamar mati',
            'status' => 'Menunggu',
        ]);
        $this->assertSame('DP Dibayar', $records['pembayaran']->fresh()->status);
    }

    public function test_lunas_payment_and_completed_booking_still_allow_complaint_submission(): void
    {
        $records = $this->createRentalRecords('Lunas', 'Selesai');

        $response = $this->actingAs($records['user'])->post(route('penghuni.keluhan.store'), [
            'judul' => 'Keran bocor',
            'isi' => 'Keran wastafel menetes terus.',
        ]);

        $response->assertRedirect(route('penghuni.keluhan.index'));
        $this->assertDatabaseHas('keluhans', [
            'user_id' => $records['user']->id,
            'kamar_id' => $records['kamar']->id,
            'judul' => 'Keran bocor',
            'status' => 'Menunggu',
        ]);
    }

    public function test_pending_payment_does_not_allow_complaint_submission(): void
    {
        $records = $this->createRentalRecords('Menunggu Validasi');

        $this->assertComplaintSubmissionIsRejected($records);
    }

    public function test_unapproved_booking_does_not_allow_complaint_submission(): void
    {
        $records = $this->createRentalRecords('DP Dibayar', 'Menunggu Pembayaran');

        $this->assertComplaintSubmissionIsRejected($records);
    }

    public function test_missing_active_lease_does_not_allow_complaint_submission(): void
    {
        $records = $this->createRentalRecords(leaseStatus: null);

        $this->assertComplaintSubmissionIsRejected($records);
    }

    /**
     * @param  array{user: User}  $records
     */
    private function assertComplaintSubmissionIsRejected(array $records): void
    {
        $response = $this->actingAs($records['user'])->post(route('penghuni.keluhan.store'), [
            'judul' => 'Keluhan yang tidak memenuhi syarat',
            'isi' => 'Pengajuan ini harus ditolak.',
        ]);

        $response->assertRedirect(route('penghuni.dashboard'));
        $this->assertDatabaseMissing('keluhans', [
            'user_id' => $records['user']->id,
            'judul' => 'Keluhan yang tidak memenuhi syarat',
        ]);
    }

    /**
     * @return array{user: User, kamar: Kamar, booking: Booking, sewa: ?Sewa, pembayaran: Pembayaran}
     */
    private function createRentalRecords(
        string $paymentStatus = 'DP Dibayar',
        string $bookingStatus = 'Aktif',
        ?string $leaseStatus = 'Aktif',
    ): array {
        $role = Role::firstOrCreate(
            ['slug' => 'penghuni'],
            ['name' => 'Penghuni', 'description' => 'Penghuni kost']
        );
        $permission = Permission::firstOrCreate(
            ['slug' => 'create-keluhan'],
            ['name' => 'Kirim Keluhan', 'module' => 'Keluhan', 'description' => 'Mengirim keluhan']
        );
        $role->permissions()->syncWithoutDetaching([$permission->id]);
        $user = User::factory()->create([
            'role_id' => $role->id,
            'status' => 'Aktif',
        ]);

        $tipeKamar = TipeKamar::create([
            'nama_tipe' => 'Tipe Uji Keluhan',
            'slug' => 'tipe-uji-keluhan',
            'harga_bulanan' => 1000000,
        ]);
        $kamar = Kamar::create([
            'tipe_kamar_id' => $tipeKamar->id,
            'nomor_kamar' => 'Kamar Uji Keluhan',
            'lantai' => 1,
            'harga' => 1000000,
            'status' => 'Terisi',
        ]);
        $booking = Booking::create([
            'kode_booking' => 'BOOK-UJI-KELUHAN',
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'tanggal_mulai' => now()->toDateString(),
            'durasi_bulan' => 1,
            'tipe_pembayaran' => 'DP',
            'total_harga' => 1000000,
            'nominal_dp' => 300000,
            'status' => $bookingStatus,
        ]);
        $sewa = null;
        if ($leaseStatus !== null) {
            $sewa = Sewa::create([
                'user_id' => $user->id,
                'kamar_id' => $kamar->id,
                'booking_id' => $booking->id,
                'tanggal_mulai' => now()->toDateString(),
                'tanggal_selesai' => now()->addMonth()->toDateString(),
                'status' => $leaseStatus,
                'harga_per_bulan' => 1000000,
            ]);
        }
        $pembayaran = Pembayaran::create([
            'kode_pembayaran' => 'PAY-UJI-KELUHAN',
            'user_id' => $user->id,
            'booking_id' => $booking->id,
            'jenis_pembayaran' => 'Booking Awal',
            'nominal' => 300000,
            'metode_pembayaran' => 'QRIS',
            'status' => $paymentStatus,
        ]);

        return compact('user', 'kamar', 'booking', 'sewa', 'pembayaran');
    }
}
