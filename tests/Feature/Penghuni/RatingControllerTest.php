<?php

namespace Tests\Feature\Penghuni;

use App\Models\Booking;
use App\Models\Kamar;
use App\Models\Keluhan;
use App\Models\Pembayaran;
use App\Models\Permission;
use App\Models\Rating;
use App\Models\Role;
use App\Models\Sewa;
use App\Models\TipeKamar;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RatingControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_dp_dibayar_allows_rating_submission_for_an_active_booking_and_lease(): void
    {
        $records = $this->createRentalRecords();

        $response = $this->actingAs($records['user'])->post(route('penghuni.rating.store'), [
            'jenis_rating' => 'Kost',
            'skor' => 5,
            'komentar' => 'Kamar nyaman.',
        ]);

        $response->assertRedirect(route('penghuni.rating.index'));
        $this->assertDatabaseHas('ratings', [
            'user_id' => $records['user']->id,
            'sewa_id' => $records['sewa']->id,
            'jenis_rating' => 'Kost',
            'status' => 'Menunggu Validasi',
        ]);
        $this->assertSame('DP Dibayar', $records['pembayaran']->fresh()->status);
    }

    public function test_lunas_payment_allows_rating_for_an_owned_completed_complaint(): void
    {
        $records = $this->createRentalRecords('Lunas', 'Selesai');
        $keluhan = $this->createComplaint($records['user'], $records['kamar'], 'Selesai');

        $response = $this->actingAs($records['user'])->post(route('penghuni.rating.store'), [
            'jenis_rating' => 'Penanganan Keluhan',
            'keluhan_id' => $keluhan->id,
            'skor' => 4,
            'komentar' => 'Keluhan ditangani dengan baik.',
        ]);

        $response->assertRedirect(route('penghuni.rating.index'));
        $this->assertDatabaseHas('ratings', [
            'user_id' => $records['user']->id,
            'keluhan_id' => $keluhan->id,
            'jenis_rating' => 'Penanganan Keluhan',
            'status' => 'Disetujui',
        ]);
        $this->assertNotNull(Rating::where('keluhan_id', $keluhan->id)->firstOrFail()->disetujui_pada);
    }

    public function test_complaint_rating_then_kost_rating_can_be_submitted_for_the_same_lease(): void
    {
        $records = $this->createRentalRecords();
        $keluhan = $this->createComplaint($records['user'], $records['kamar'], 'Selesai');

        $complaintRatingResponse = $this->actingAs($records['user'])->post(route('penghuni.rating.store'), [
            'jenis_rating' => 'Penanganan Keluhan',
            'keluhan_id' => $keluhan->id,
            'skor' => 4,
        ]);
        $complaintRatingResponse->assertRedirect(route('penghuni.rating.index'));

        $kostRatingResponse = $this->actingAs($records['user'])->post(route('penghuni.rating.store'), [
            'jenis_rating' => 'Kost',
            'skor' => 5,
        ]);

        $kostRatingResponse->assertRedirect(route('penghuni.rating.index'));
        $this->assertDatabaseHas('ratings', [
            'user_id' => $records['user']->id,
            'sewa_id' => $records['sewa']->id,
            'keluhan_id' => $keluhan->id,
            'jenis_rating' => 'Penanganan Keluhan',
        ]);
        $this->assertDatabaseHas('ratings', [
            'user_id' => $records['user']->id,
            'sewa_id' => $records['sewa']->id,
            'keluhan_id' => null,
            'jenis_rating' => 'Kost',
        ]);
    }

    public function test_kost_rating_then_complaint_rating_can_be_submitted_for_the_same_lease(): void
    {
        $records = $this->createRentalRecords();
        $keluhan = $this->createComplaint($records['user'], $records['kamar'], 'Selesai');

        $kostRatingResponse = $this->actingAs($records['user'])->post(route('penghuni.rating.store'), [
            'jenis_rating' => 'Kost',
            'skor' => 5,
        ]);
        $kostRatingResponse->assertRedirect(route('penghuni.rating.index'));

        $complaintRatingResponse = $this->actingAs($records['user'])->post(route('penghuni.rating.store'), [
            'jenis_rating' => 'Penanganan Keluhan',
            'keluhan_id' => $keluhan->id,
            'skor' => 4,
        ]);

        $complaintRatingResponse->assertRedirect(route('penghuni.rating.index'));
        $this->assertDatabaseHas('ratings', [
            'user_id' => $records['user']->id,
            'sewa_id' => $records['sewa']->id,
            'keluhan_id' => null,
            'jenis_rating' => 'Kost',
        ]);
        $this->assertDatabaseHas('ratings', [
            'user_id' => $records['user']->id,
            'sewa_id' => $records['sewa']->id,
            'keluhan_id' => $keluhan->id,
            'jenis_rating' => 'Penanganan Keluhan',
        ]);
    }

    public function test_second_kost_rating_for_the_same_lease_is_rejected(): void
    {
        $records = $this->createRentalRecords();
        $payload = ['jenis_rating' => 'Kost', 'skor' => 5];

        $firstResponse = $this->actingAs($records['user'])->post(route('penghuni.rating.store'), $payload);
        $firstResponse->assertRedirect(route('penghuni.rating.index'));

        $secondResponse = $this->actingAs($records['user'])->post(route('penghuni.rating.store'), $payload);

        $secondResponse->assertRedirect(route('penghuni.rating.index'));
        $secondResponse->assertSessionHas('info', 'Anda sudah pernah memberi rating Kost untuk masa sewa aktif ini.');
        $this->assertDatabaseCount('ratings', 1);
    }

    public function test_second_complaint_rating_for_the_same_complaint_is_rejected(): void
    {
        $records = $this->createRentalRecords();
        $keluhan = $this->createComplaint($records['user'], $records['kamar'], 'Selesai');
        $payload = [
            'jenis_rating' => 'Penanganan Keluhan',
            'keluhan_id' => $keluhan->id,
            'skor' => 4,
        ];

        $firstResponse = $this->actingAs($records['user'])->post(route('penghuni.rating.store'), $payload);
        $firstResponse->assertRedirect(route('penghuni.rating.index'));

        $secondResponse = $this->actingAs($records['user'])->post(route('penghuni.rating.store'), $payload);

        $secondResponse->assertRedirect(route('penghuni.rating.index'));
        $secondResponse->assertSessionHas('info', 'Anda sudah pernah memberi rating untuk keluhan ini.');
        $this->assertDatabaseCount('ratings', 1);
    }

    public function test_different_completed_complaints_can_be_rated_during_the_same_lease(): void
    {
        $records = $this->createRentalRecords();
        $firstKeluhan = $this->createComplaint($records['user'], $records['kamar'], 'Selesai', 'A');
        $secondKeluhan = $this->createComplaint($records['user'], $records['kamar'], 'Selesai', 'B');

        foreach ([$firstKeluhan, $secondKeluhan] as $keluhan) {
            $response = $this->actingAs($records['user'])->post(route('penghuni.rating.store'), [
                'jenis_rating' => 'Penanganan Keluhan',
                'keluhan_id' => $keluhan->id,
                'skor' => 4,
            ]);

            $response->assertRedirect(route('penghuni.rating.index'));
        }

        $this->assertDatabaseCount('ratings', 2);
        $this->assertDatabaseHas('ratings', [
            'user_id' => $records['user']->id,
            'keluhan_id' => $firstKeluhan->id,
            'jenis_rating' => 'Penanganan Keluhan',
        ]);
        $this->assertDatabaseHas('ratings', [
            'user_id' => $records['user']->id,
            'keluhan_id' => $secondKeluhan->id,
            'jenis_rating' => 'Penanganan Keluhan',
        ]);
    }

    public function test_complaint_rating_requires_a_keluhan_id(): void
    {
        $records = $this->createRentalRecords();

        $response = $this->actingAs($records['user'])->post(route('penghuni.rating.store'), [
            'jenis_rating' => 'Penanganan Keluhan',
            'skor' => 5,
        ]);

        $response->assertInvalid(['keluhan_id']);
        $this->assertDatabaseCount('ratings', 0);
    }

    public function test_kost_rating_rejects_a_keluhan_id(): void
    {
        $records = $this->createRentalRecords();
        $keluhan = $this->createComplaint($records['user'], $records['kamar'], 'Selesai');

        $response = $this->actingAs($records['user'])->post(route('penghuni.rating.store'), [
            'jenis_rating' => 'Kost',
            'keluhan_id' => $keluhan->id,
            'skor' => 5,
        ]);

        $response->assertInvalid(['keluhan_id']);
        $this->assertDatabaseCount('ratings', 0);
    }

    public function test_pending_payment_does_not_allow_rating_submission(): void
    {
        $records = $this->createRentalRecords('Menunggu Validasi');

        $this->assertRatingSubmissionIsRejected($records);
    }

    public function test_unapproved_booking_does_not_allow_rating_submission(): void
    {
        $records = $this->createRentalRecords('DP Dibayar', 'Menunggu Pembayaran');

        $this->assertRatingSubmissionIsRejected($records);
    }

    public function test_missing_active_lease_does_not_allow_rating_submission(): void
    {
        $records = $this->createRentalRecords(leaseStatus: null);

        $this->assertRatingSubmissionIsRejected($records);
    }

    public function test_rating_rejects_another_tenants_completed_complaint(): void
    {
        $records = $this->createRentalRecords();
        $otherUser = User::factory()->create(['status' => 'Aktif']);
        $keluhan = $this->createComplaint($otherUser, $records['kamar'], 'Selesai');

        $response = $this->actingAs($records['user'])->post(route('penghuni.rating.store'), [
            'jenis_rating' => 'Penanganan Keluhan',
            'keluhan_id' => $keluhan->id,
            'skor' => 5,
        ]);

        $response->assertNotFound();
        $this->assertDatabaseMissing('ratings', ['user_id' => $records['user']->id]);
    }

    public function test_rating_rejects_an_owned_complaint_that_is_not_completed(): void
    {
        $records = $this->createRentalRecords();
        $keluhan = $this->createComplaint($records['user'], $records['kamar'], 'Diproses');

        $response = $this->actingAs($records['user'])->post(route('penghuni.rating.store'), [
            'jenis_rating' => 'Penanganan Keluhan',
            'keluhan_id' => $keluhan->id,
            'skor' => 5,
        ]);

        $response->assertNotFound();
        $this->assertDatabaseMissing('ratings', ['user_id' => $records['user']->id]);
    }

    /**
     * @param  array{user: User}  $records
     */
    private function assertRatingSubmissionIsRejected(array $records): void
    {
        $response = $this->actingAs($records['user'])->post(route('penghuni.rating.store'), [
            'jenis_rating' => 'Kost',
            'skor' => 5,
        ]);

        $response->assertRedirect(route('penghuni.dashboard'));
        $this->assertDatabaseMissing('ratings', ['user_id' => $records['user']->id]);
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
            ['slug' => 'create-rating'],
            ['name' => 'Beri Rating', 'module' => 'Rating', 'description' => 'Memberi rating']
        );
        $role->permissions()->syncWithoutDetaching([$permission->id]);
        $user = User::factory()->create([
            'role_id' => $role->id,
            'status' => 'Aktif',
        ]);

        $tipeKamar = TipeKamar::create([
            'nama_tipe' => 'Tipe Uji Rating',
            'slug' => 'tipe-uji-rating-endpoint',
            'harga_bulanan' => 1000000,
        ]);
        $kamar = Kamar::create([
            'tipe_kamar_id' => $tipeKamar->id,
            'nomor_kamar' => 'Kamar Uji Rating',
            'lantai' => 1,
            'harga' => 1000000,
            'status' => 'Terisi',
        ]);
        $booking = Booking::create([
            'kode_booking' => 'BOOK-UJI-RATING',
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
            'kode_pembayaran' => 'PAY-UJI-RATING',
            'user_id' => $user->id,
            'booking_id' => $booking->id,
            'jenis_pembayaran' => 'Booking Awal',
            'nominal' => 300000,
            'metode_pembayaran' => 'QRIS',
            'status' => $paymentStatus,
        ]);

        return compact('user', 'kamar', 'booking', 'sewa', 'pembayaran');
    }

    private function createComplaint(User $user, Kamar $kamar, string $status, string $suffix = 'A'): Keluhan
    {
        return Keluhan::create([
            'kode_keluhan' => 'KLH-UJI-'.$user->id.'-'.$suffix,
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'judul' => 'Keluhan uji rating',
            'isi' => 'Keluhan untuk menguji rating.',
            'status' => $status,
        ]);
    }
}
