<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Kamar;
use App\Models\Pembayaran;
use App\Models\Perpanjangan;
use App\Models\Sewa;
use App\Models\Tagihan;
use App\Models\TipeKamar;
use App\Models\User;
use App\Services\MidtransService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class MidtransWebhookTest extends TestCase
{
    use RefreshDatabase;

    /** @var MockInterface */
    protected $midtransServiceMock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->midtransServiceMock = Mockery::mock(MidtransService::class);
        $this->app->instance(MidtransService::class, $this->midtransServiceMock);
    }

    protected function createKamar(string $status = 'Tersedia', float $harga = 1000000): Kamar
    {
        $tipe = TipeKamar::firstOrCreate(
            ['slug' => 'standar'],
            ['nama_tipe' => 'Standar', 'harga_bulanan' => $harga]
        );

        return Kamar::create([
            'tipe_kamar_id' => $tipe->id,
            'nomor_kamar' => 'K-'.uniqid(),
            'lantai' => 1,
            'harga' => $harga,
            'status' => $status,
            'fasilitas' => 'AC',
            'deskripsi' => 'Deskripsi',
        ]);
    }

    public function test_it_rejects_invalid_signature()
    {
        $this->midtransServiceMock->shouldReceive('isValidSignature')->once()->andReturn(false);
        $payload = [
            'order_id' => 'BKG-12345',
            'status_code' => '200',
            'gross_amount' => '500000',
            'signature_key' => 'invalid',
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
            'transaction_id' => 'trx-001',
            'payment_type' => 'qris',
        ];
        $response = $this->postJson('/midtrans/webhook', $payload);
        $response->assertStatus(401);
        $response->assertJson(['status' => 'error', 'message' => 'Invalid signature key']);
    }

    public function test_it_handles_successful_full_payment_and_activates_booking()
    {
        $this->midtransServiceMock->shouldReceive('isValidSignature')->once()->andReturn(true);
        $user = User::factory()->create();
        $kamar = $this->createKamar('Tersedia', 1000000);
        $booking = Booking::create([
            'kode_booking' => 'BKG-99999',
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'midtrans_order_id' => 'BKG-99999',
            'tipe_pembayaran' => 'Lunas',
            'total_harga' => 1000000,
            'status' => 'Menunggu Pembayaran',
            'tanggal_mulai' => now()->toDateString(),
            'durasi_bulan' => 1,
        ]);
        $payload = [
            'order_id' => $booking->midtrans_order_id,
            'status_code' => '200',
            'gross_amount' => (string) $booking->total_harga,
            'signature_key' => 'valid',
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
            'transaction_id' => 'trx-abc123',
            'payment_type' => 'qris',
        ];
        $response = $this->postJson('/midtrans/webhook', $payload);
        $response->assertStatus(200);
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'Aktif',
            'midtrans_status' => 'settlement',
        ]);
        $this->assertDatabaseHas('kamar', [
            'id' => $kamar->id,
            'status' => 'Terisi',
        ]);
        $this->assertDatabaseHas('pembayarans', [
            'booking_id' => $booking->id,
            'status' => 'Lunas',
            'midtrans_transaction_id' => 'trx-abc123',
        ]);
        $this->assertDatabaseHas('sewas', [
            'booking_id' => $booking->id,
            'status' => 'Aktif',
        ]);
    }

    public function test_it_is_idempotent_for_duplicate_success_webhook()
    {
        $this->midtransServiceMock->shouldReceive('isValidSignature')->twice()->andReturn(true);
        $user = User::factory()->create();
        $kamar = $this->createKamar('Tersedia', 1500000);
        $booking = Booking::create([
            'kode_booking' => 'BKG-77777',
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'midtrans_order_id' => 'BKG-77777',
            'tipe_pembayaran' => 'Lunas',
            'total_harga' => 1500000,
            'status' => 'Menunggu Pembayaran',
            'tanggal_mulai' => now()->toDateString(),
            'durasi_bulan' => 1,
        ]);
        $payload = [
            'order_id' => $booking->midtrans_order_id,
            'status_code' => '200',
            'gross_amount' => (string) $booking->total_harga,
            'signature_key' => 'valid',
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
            'transaction_id' => 'trx-dup',
            'payment_type' => 'qris',
        ];
        $this->postJson('/midtrans/webhook', $payload)->assertStatus(200);
        $this->postJson('/midtrans/webhook', $payload)->assertStatus(200);
        $this->assertEquals(1, Pembayaran::where('booking_id', $booking->id)->count());
    }

    public function test_settlement_updates_existing_monthly_qris_payment_and_tagihan(): void
    {
        $this->midtransServiceMock->shouldReceive('isValidSignature')->twice()->andReturn(true);

        $user = User::factory()->create();
        $kamar = $this->createKamar('Terisi', 500000);
        $tagihan = Tagihan::create([
            'nomor_tagihan' => 'INV-BILL-SETTLEMENT-TEST',
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'periode' => 'November 2026',
            'bulan_ke' => 1,
            'nominal' => 500000,
            'potongan_dp' => 0,
            'total_bayar' => 350000,
            'tanggal_jatuh_tempo' => now()->toDateString(),
            'status' => 'Belum Dibayar',
        ]);
        $unrelatedTagihan = Tagihan::create([
            'nomor_tagihan' => 'INV-BILL-OTHER-TEST',
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'periode' => 'Desember 2026',
            'bulan_ke' => 2,
            'nominal' => 500000,
            'potongan_dp' => 0,
            'total_bayar' => 350000,
            'tanggal_jatuh_tempo' => now()->addMonth()->toDateString(),
            'status' => 'Belum Dibayar',
        ]);
        $pembayaran = Pembayaran::create([
            'kode_pembayaran' => 'PAY-BILL-SETTLEMENT-TEST',
            'user_id' => $user->id,
            'tagihan_id' => $tagihan->id,
            'jenis_pembayaran' => 'Tagihan Bulanan',
            'nominal' => 350000,
            'metode_pembayaran' => 'QRIS',
            'midtrans_transaction_id' => 'trx-bill-settlement',
            'status' => 'Menunggu Validasi',
        ]);
        $unrelatedPembayaran = Pembayaran::create([
            'kode_pembayaran' => 'PAY-BILL-OTHER-TEST',
            'user_id' => $user->id,
            'tagihan_id' => $unrelatedTagihan->id,
            'jenis_pembayaran' => 'Tagihan Bulanan',
            'nominal' => 350000,
            'metode_pembayaran' => 'QRIS',
            'midtrans_transaction_id' => 'trx-other-bill',
            'status' => 'Menunggu Validasi',
        ]);
        $payload = [
            'order_id' => 'BILL-'.$tagihan->id.'-'.now()->timestamp,
            'status_code' => '200',
            'gross_amount' => '350000.00',
            'signature_key' => 'valid',
            'transaction_status' => 'settlement',
            'transaction_id' => 'trx-bill-settlement',
            'payment_type' => 'qris',
        ];

        $this->postJson('/midtrans/webhook', $payload)->assertOk();
        $this->postJson('/midtrans/webhook', $payload)->assertOk();

        $this->assertDatabaseHas('pembayarans', [
            'id' => $pembayaran->id,
            'status' => 'Lunas',
            'midtrans_transaction_id' => 'trx-bill-settlement',
        ]);
        $this->assertDatabaseHas('tagihans', [
            'id' => $tagihan->id,
            'status' => 'Lunas',
        ]);
        $this->assertDatabaseHas('pembayarans', [
            'id' => $unrelatedPembayaran->id,
            'status' => 'Menunggu Validasi',
        ]);
        $this->assertDatabaseHas('tagihans', [
            'id' => $unrelatedTagihan->id,
            'status' => 'Belum Dibayar',
        ]);
        $this->assertDatabaseCount('pembayarans', 2);
    }

    public function test_settlement_updates_the_integrity_repair_payment_with_the_real_transaction_id(): void
    {
        $this->midtransServiceMock->shouldReceive('isValidSignature')->once()->andReturn(true);

        $user = User::factory()->create();
        $kamar = $this->createKamar('Terisi', 1000000);
        $booking = Booking::create([
            'kode_booking' => 'BKG-INTEGRITY-TEST',
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'midtrans_order_id' => 'QRIS-BKG-INTEGRITY-TEST',
            'midtrans_status' => 'settlement',
            'tipe_pembayaran' => 'DP',
            'total_harga' => 1000000,
            'nominal_dp' => 300000,
            'status' => 'Aktif',
            'tanggal_mulai' => now()->toDateString(),
            'durasi_bulan' => 1,
        ]);

        Booking::ensureActiveBookingIntegrity($booking);
        $existingPayment = Pembayaran::where('booking_id', $booking->id)->firstOrFail();
        $this->assertNull($existingPayment->midtrans_transaction_id);
        $this->assertSame(
            'Pembayaran booking '.$booking->kode_booking.' via Midtrans (Order ID: '.$booking->midtrans_order_id.')',
            $existingPayment->catatan_penghuni
        );

        $existingPayment->midtrans_transaction_id = 'TRX-'.$booking->kode_booking;
        $existingPayment->catatan_penghuni = 'Pembayaran booking '.$booking->kode_booking;
        $existingPayment->save();

        $payload = [
            'order_id' => $booking->midtrans_order_id,
            'status_code' => '200',
            'gross_amount' => '300000.00',
            'signature_key' => 'valid',
            'transaction_status' => 'settlement',
            'transaction_id' => 'trx-integrity-booking',
            'payment_type' => 'qris',
        ];

        $this->postJson('/midtrans/webhook', $payload)->assertOk();

        $this->assertDatabaseHas('pembayarans', [
            'id' => $existingPayment->id,
            'midtrans_transaction_id' => 'trx-integrity-booking',
            'status' => 'DP Dibayar',
        ]);
        $this->assertDatabaseCount('pembayarans', 1);
    }

    public function test_non_qris_settlement_is_not_automatically_confirmed(): void
    {
        $this->midtransServiceMock->shouldReceive('isValidSignature')->once()->andReturn(true);

        $user = User::factory()->create();
        $kamar = $this->createKamar('Sedang Diproses', 1000000);
        $booking = Booking::create([
            'kode_booking' => 'BKG-NON-QRIS-TEST',
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'midtrans_order_id' => 'QRIS-BKG-NON-QRIS-TEST',
            'tipe_pembayaran' => 'Lunas',
            'total_harga' => 1000000,
            'status' => 'Menunggu Pembayaran',
            'tanggal_mulai' => now()->toDateString(),
            'durasi_bulan' => 1,
        ]);
        $payload = [
            'order_id' => $booking->midtrans_order_id,
            'status_code' => '200',
            'gross_amount' => '1000000.00',
            'signature_key' => 'valid',
            'transaction_status' => 'settlement',
            'transaction_id' => 'trx-non-qris',
            'payment_type' => 'bank_transfer',
        ];

        $this->postJson('/midtrans/webhook', $payload)->assertBadRequest();

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'Menunggu Pembayaran',
        ]);
        $this->assertDatabaseMissing('pembayarans', [
            'booking_id' => $booking->id,
        ]);
    }

    public function test_settlement_updates_existing_booking_dp_as_dp_dibayar(): void
    {
        $this->midtransServiceMock->shouldReceive('isValidSignature')->once()->andReturn(true);

        $user = User::factory()->create();
        $kamar = $this->createKamar('Sedang Diproses', 1000000);
        $booking = Booking::create([
            'kode_booking' => 'BKG-DP-TEST',
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'midtrans_order_id' => 'QRIS-BKG-DP-TEST',
            'tipe_pembayaran' => 'DP',
            'total_harga' => 1000000,
            'nominal_dp' => 300000,
            'status' => 'Menunggu Pembayaran',
            'tanggal_mulai' => now()->toDateString(),
            'durasi_bulan' => 1,
        ]);
        $pembayaran = Pembayaran::create([
            'kode_pembayaran' => 'PAY-BKG-DP-TEST',
            'user_id' => $user->id,
            'booking_id' => $booking->id,
            'jenis_pembayaran' => 'Booking Awal',
            'nominal' => 300000,
            'metode_pembayaran' => 'QRIS',
            'midtrans_transaction_id' => 'trx-booking-dp',
            'status' => 'Menunggu Validasi',
        ]);
        $payload = [
            'order_id' => $booking->midtrans_order_id,
            'status_code' => '200',
            'gross_amount' => '300000.00',
            'signature_key' => 'valid',
            'transaction_status' => 'settlement',
            'transaction_id' => 'trx-booking-dp',
            'payment_type' => 'qris',
        ];

        $this->postJson('/midtrans/webhook', $payload)->assertOk();

        $this->assertDatabaseHas('pembayarans', [
            'id' => $pembayaran->id,
            'status' => 'DP Dibayar',
        ]);
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'Aktif',
            'midtrans_status' => 'settlement',
        ]);
    }

    public function test_extension_dp_settlement_activates_a_preapproved_extension(): void
    {
        $this->midtransServiceMock->shouldReceive('isValidSignature')->once()->andReturn(true);

        $user = User::factory()->create();
        $kamar = $this->createKamar('Terisi', 1000000);
        $sewa = Sewa::create([
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->addMonth()->toDateString(),
            'status' => 'Aktif',
            'harga_per_bulan' => 1000000,
        ]);
        $perpanjangan = Perpanjangan::create([
            'sewa_id' => $sewa->id,
            'user_id' => $user->id,
            'durasi_bulan' => 1,
            'tipe_pembayaran' => 'DP',
            'tanggal_mulai_baru' => now()->addMonth()->toDateString(),
            'tanggal_selesai_baru' => now()->addMonths(2)->subDay()->toDateString(),
            'nominal_total' => 1000000,
            'nominal_dp' => 300000,
            'dp_persen' => 30,
            'status' => 'Menunggu Pembayaran DP',
        ]);
        $pembayaran = Pembayaran::create([
            'kode_pembayaran' => 'PAY-EXT-DP-TEST',
            'user_id' => $user->id,
            'perpanjangan_id' => $perpanjangan->id,
            'jenis_pembayaran' => 'DP Perpanjangan',
            'nominal' => 300000,
            'metode_pembayaran' => 'QRIS',
            'midtrans_transaction_id' => 'trx-extension-dp',
            'status' => 'Menunggu Validasi',
        ]);
        $payload = [
            'order_id' => 'EXT-'.$perpanjangan->id.'-'.now()->timestamp,
            'status_code' => '200',
            'gross_amount' => '300000.00',
            'signature_key' => 'valid',
            'transaction_status' => 'settlement',
            'transaction_id' => 'trx-extension-dp',
            'payment_type' => 'qris',
        ];

        $this->postJson('/midtrans/webhook', $payload)->assertOk();

        $this->assertDatabaseHas('pembayarans', [
            'id' => $pembayaran->id,
            'status' => 'DP Dibayar',
        ]);
        $this->assertDatabaseHas('perpanjangans', [
            'id' => $perpanjangan->id,
            'status' => 'Aktif',
        ]);
        $this->assertSame(
            now()->addMonths(2)->subDay()->toDateString(),
            Sewa::findOrFail($sewa->id)->tanggal_selesai->toDateString()
        );
        $this->assertDatabaseHas('tagihans', [
            'perpanjangan_id' => $perpanjangan->id,
            'total_bayar' => 700000,
            'status' => 'Belum Dibayar',
        ]);
    }

    public function test_extension_settlement_does_not_approve_a_pending_extension_application(): void
    {
        $this->midtransServiceMock->shouldReceive('isValidSignature')->once()->andReturn(true);

        $user = User::factory()->create();
        $kamar = $this->createKamar('Terisi', 1000000);
        $sewa = Sewa::create([
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->addMonth()->toDateString(),
            'status' => 'Aktif',
            'harga_per_bulan' => 1000000,
        ]);
        $perpanjangan = Perpanjangan::create([
            'sewa_id' => $sewa->id,
            'user_id' => $user->id,
            'durasi_bulan' => 1,
            'tipe_pembayaran' => 'DP',
            'tanggal_mulai_baru' => now()->addMonth()->toDateString(),
            'tanggal_selesai_baru' => now()->addMonths(2)->subDay()->toDateString(),
            'nominal_total' => 1000000,
            'nominal_dp' => 300000,
            'dp_persen' => 30,
            'status' => 'Menunggu Validasi',
        ]);
        $pembayaran = Pembayaran::create([
            'kode_pembayaran' => 'PAY-EXT-PENDING-TEST',
            'user_id' => $user->id,
            'perpanjangan_id' => $perpanjangan->id,
            'jenis_pembayaran' => 'DP Perpanjangan',
            'nominal' => 300000,
            'metode_pembayaran' => 'QRIS',
            'midtrans_transaction_id' => 'trx-extension-pending',
            'status' => 'Menunggu Validasi',
        ]);
        $payload = [
            'order_id' => 'EXT-'.$perpanjangan->id.'-'.now()->timestamp,
            'status_code' => '200',
            'gross_amount' => '300000.00',
            'signature_key' => 'valid',
            'transaction_status' => 'settlement',
            'transaction_id' => 'trx-extension-pending',
            'payment_type' => 'qris',
        ];

        $this->postJson('/midtrans/webhook', $payload)->assertOk();

        $this->assertDatabaseHas('pembayarans', [
            'id' => $pembayaran->id,
            'status' => 'DP Dibayar',
        ]);
        $this->assertDatabaseHas('perpanjangans', [
            'id' => $perpanjangan->id,
            'status' => 'Menunggu Validasi',
        ]);
        $this->assertSame(
            now()->addMonth()->toDateString(),
            Sewa::findOrFail($sewa->id)->tanggal_selesai->toDateString()
        );
        $this->assertDatabaseMissing('tagihans', [
            'perpanjangan_id' => $perpanjangan->id,
        ]);
    }

    public function test_active_booking_integrity_ensures_payment_sewa_and_room()
    {
        $user = User::factory()->create();
        $kamar = $this->createKamar('Sedang Diproses', 1200000);
        $booking = Booking::create([
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'kode_booking' => 'BKG-TEST-INTEGRITY',
            'midtrans_order_id' => 'QRIS-BKG-TEST-INTEGRITY',
            'tipe_pembayaran' => 'Lunas',
            'total_harga' => 1200000,
            'status' => 'Aktif',
            'midtrans_status' => 'settlement',
            'tanggal_mulai' => now()->toDateString(),
            'durasi_bulan' => 1,
        ]);

        // Prior to ensuring integrity: no payment, no sewa, room is not Terisi
        $this->assertNull($booking->sewa);
        $this->assertEquals(0, $booking->pembayarans()->count());
        $this->assertEquals('Sedang Diproses', $kamar->status);

        Booking::ensureActiveBookingIntegrity();

        $booking->refresh();
        $kamar->refresh();

        $this->assertNotNull($booking->sewa);
        $this->assertEquals('Aktif', $booking->sewa->status);
        $this->assertEquals('Terisi', $kamar->status);
        $this->assertEquals(1, $booking->pembayarans()->count());
        $this->assertEquals('Lunas', $booking->pembayarans()->first()->status);
    }
}
