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
use Tests\TestCase;

class SyncMidtransPaymentStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_settled_monthly_qris_updates_existing_payment_and_tagihan(): void
    {
        $user = User::factory()->create();
        $kamar = $this->createKamar();
        $tagihan = Tagihan::create([
            'nomor_tagihan' => 'INV-SYNC-BILL',
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'periode' => 'November 2026',
            'bulan_ke' => 1,
            'nominal' => 350000,
            'potongan_dp' => 0,
            'total_bayar' => 350000,
            'tanggal_jatuh_tempo' => now()->toDateString(),
            'status' => 'Belum Dibayar',
        ]);
        $orderId = 'BILL-'.$tagihan->id.'-1795913057';
        $payment = Pembayaran::create([
            'kode_pembayaran' => 'PAY-SYNC-BILL',
            'user_id' => $user->id,
            'tagihan_id' => $tagihan->id,
            'jenis_pembayaran' => 'Tagihan Bulanan',
            'nominal' => 350000,
            'metode_pembayaran' => 'QRIS',
            'status' => 'Menunggu Validasi',
            'catatan_penghuni' => 'Pembayaran menunggu (Order ID: '.$orderId.')',
        ]);
        $this->mockMidtransStatus($orderId, $this->settledStatus($orderId, 350000, 'trx-sync-bill'), 2);

        $this->artisan('midtrans:sync-status', ['order_id' => $orderId])->assertSuccessful();
        $this->artisan('midtrans:sync-status', ['order_id' => $orderId])->assertSuccessful();

        $this->assertDatabaseHas('pembayarans', [
            'id' => $payment->id,
            'status' => 'Lunas',
            'midtrans_transaction_id' => 'trx-sync-bill',
            'midtrans_payment_type' => 'qris',
        ]);
        $this->assertDatabaseHas('tagihans', [
            'id' => $tagihan->id,
            'status' => 'Lunas',
        ]);
        $this->assertDatabaseCount('pembayarans', 1);
    }

    public function test_settled_booking_dp_updates_payment_without_changing_booking_status(): void
    {
        $user = User::factory()->create();
        $kamar = $this->createKamar();
        $orderId = 'QRIS-BKG-SYNC-'.uniqid();
        $booking = Booking::create([
            'kode_booking' => 'BKG-SYNC-'.uniqid(),
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'midtrans_order_id' => $orderId,
            'tipe_pembayaran' => 'DP',
            'total_harga' => 1000000,
            'nominal_dp' => 300000,
            'status' => 'Menunggu Pembayaran',
            'tanggal_mulai' => now()->toDateString(),
            'durasi_bulan' => 1,
        ]);
        $payment = Pembayaran::create([
            'kode_pembayaran' => 'PAY-SYNC-BOOKING',
            'user_id' => $user->id,
            'booking_id' => $booking->id,
            'jenis_pembayaran' => 'Booking Awal',
            'nominal' => 300000,
            'metode_pembayaran' => 'QRIS',
            'midtrans_transaction_id' => 'trx-sync-booking',
            'status' => 'Menunggu Validasi',
        ]);
        $this->mockMidtransStatus($orderId, $this->settledStatus($orderId, 300000, 'trx-sync-booking'));

        $this->artisan('midtrans:sync-status', ['order_id' => $orderId])->assertSuccessful();

        $this->assertDatabaseHas('pembayarans', [
            'id' => $payment->id,
            'status' => 'DP Dibayar',
            'midtrans_transaction_id' => 'trx-sync-booking',
        ]);
        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => 'Menunggu Pembayaran',
        ]);
    }

    public function test_settled_extension_dp_updates_payment_without_approving_extension(): void
    {
        $user = User::factory()->create();
        $kamar = $this->createKamar();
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
        $orderId = 'EXT-'.$perpanjangan->id.'-1795913057';
        $payment = Pembayaran::create([
            'kode_pembayaran' => 'PAY-SYNC-EXTENSION',
            'user_id' => $user->id,
            'perpanjangan_id' => $perpanjangan->id,
            'jenis_pembayaran' => 'DP Perpanjangan',
            'nominal' => 300000,
            'metode_pembayaran' => 'QRIS',
            'midtrans_transaction_id' => 'trx-sync-extension',
            'status' => 'Menunggu Validasi',
        ]);
        $this->mockMidtransStatus($orderId, $this->settledStatus($orderId, 300000, 'trx-sync-extension'));

        $this->artisan('midtrans:sync-status', ['order_id' => $orderId])->assertSuccessful();

        $this->assertDatabaseHas('pembayarans', [
            'id' => $payment->id,
            'status' => 'DP Dibayar',
        ]);
        $this->assertDatabaseHas('perpanjangans', [
            'id' => $perpanjangan->id,
            'status' => 'Menunggu Validasi',
        ]);
        $this->assertDatabaseMissing('tagihans', [
            'perpanjangan_id' => $perpanjangan->id,
        ]);
    }

    public function test_settled_booking_full_payment_updates_payment_to_lunas(): void
    {
        $user = User::factory()->create();
        $kamar = $this->createKamar();
        $orderId = 'QRIS-BKG-SYNC-FULL-'.uniqid();
        $booking = Booking::create([
            'kode_booking' => 'BKG-SYNC-FULL-'.uniqid(),
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'midtrans_order_id' => $orderId,
            'tipe_pembayaran' => 'Lunas',
            'total_harga' => 1000000,
            'nominal_dp' => 0,
            'status' => 'Menunggu Pembayaran',
            'tanggal_mulai' => now()->toDateString(),
            'durasi_bulan' => 1,
        ]);
        $payment = Pembayaran::create([
            'kode_pembayaran' => 'PAY-SYNC-BOOKING-FULL',
            'user_id' => $user->id,
            'booking_id' => $booking->id,
            'jenis_pembayaran' => 'Booking Awal',
            'nominal' => 1000000,
            'metode_pembayaran' => 'QRIS',
            'midtrans_transaction_id' => 'trx-sync-booking-full',
            'status' => 'Menunggu Validasi',
        ]);
        $this->mockMidtransStatus($orderId, $this->settledStatus($orderId, 1000000, 'trx-sync-booking-full'));

        $this->artisan('midtrans:sync-status', ['order_id' => $orderId])->assertSuccessful();

        $this->assertDatabaseHas('pembayarans', [
            'id' => $payment->id,
            'status' => 'Lunas',
        ]);
    }

    public function test_settled_extension_full_payment_updates_payment_without_approving_extension(): void
    {
        $user = User::factory()->create();
        $kamar = $this->createKamar();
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
            'tipe_pembayaran' => 'Lunas',
            'tanggal_mulai_baru' => now()->addMonth()->toDateString(),
            'tanggal_selesai_baru' => now()->addMonths(2)->subDay()->toDateString(),
            'nominal_total' => 1000000,
            'nominal_dp' => 0,
            'dp_persen' => 0,
            'status' => 'Menunggu Validasi',
        ]);
        $orderId = 'EXT-'.$perpanjangan->id.'-1795913057';
        $payment = Pembayaran::create([
            'kode_pembayaran' => 'PAY-SYNC-EXTENSION-FULL',
            'user_id' => $user->id,
            'perpanjangan_id' => $perpanjangan->id,
            'jenis_pembayaran' => 'Pelunasan Perpanjangan',
            'nominal' => 1000000,
            'metode_pembayaran' => 'QRIS',
            'midtrans_transaction_id' => 'trx-sync-extension-full',
            'status' => 'Menunggu Validasi',
        ]);
        $this->mockMidtransStatus($orderId, $this->settledStatus($orderId, 1000000, 'trx-sync-extension-full'));

        $this->artisan('midtrans:sync-status', ['order_id' => $orderId])->assertSuccessful();

        $this->assertDatabaseHas('pembayarans', [
            'id' => $payment->id,
            'status' => 'Lunas',
        ]);
        $this->assertDatabaseHas('perpanjangans', [
            'id' => $perpanjangan->id,
            'status' => 'Menunggu Validasi',
        ]);
    }

    public function test_midtrans_response_for_another_order_id_makes_no_database_changes(): void
    {
        $user = User::factory()->create();
        $kamar = $this->createKamar();
        $tagihan = Tagihan::create([
            'nomor_tagihan' => 'INV-SYNC-ORDER-MISMATCH',
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'periode' => 'November 2026',
            'bulan_ke' => 1,
            'nominal' => 350000,
            'potongan_dp' => 0,
            'total_bayar' => 350000,
            'tanggal_jatuh_tempo' => now()->toDateString(),
            'status' => 'Belum Dibayar',
        ]);
        $orderId = 'BILL-'.$tagihan->id.'-1795913057';
        $payment = Pembayaran::create([
            'kode_pembayaran' => 'PAY-SYNC-ORDER-MISMATCH',
            'user_id' => $user->id,
            'tagihan_id' => $tagihan->id,
            'jenis_pembayaran' => 'Tagihan Bulanan',
            'nominal' => 350000,
            'metode_pembayaran' => 'QRIS',
            'status' => 'Menunggu Validasi',
            'catatan_penghuni' => 'Order ID: '.$orderId,
        ]);
        $status = $this->settledStatus($orderId, 350000, 'trx-sync-order-mismatch');
        $status->order_id = 'BILL-999-1795913057';
        $this->mockMidtransStatus($orderId, $status);

        $this->artisan('midtrans:sync-status', ['order_id' => $orderId])->assertSuccessful();

        $this->assertDatabaseHas('pembayarans', [
            'id' => $payment->id,
            'status' => 'Menunggu Validasi',
            'midtrans_transaction_id' => null,
        ]);
        $this->assertDatabaseHas('tagihans', [
            'id' => $tagihan->id,
            'status' => 'Belum Dibayar',
        ]);
    }

    public function test_pending_midtrans_transaction_leaves_payment_and_tagihan_unchanged(): void
    {
        $user = User::factory()->create();
        $kamar = $this->createKamar();
        $tagihan = Tagihan::create([
            'nomor_tagihan' => 'INV-SYNC-PENDING',
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'periode' => 'November 2026',
            'bulan_ke' => 1,
            'nominal' => 350000,
            'potongan_dp' => 0,
            'total_bayar' => 350000,
            'tanggal_jatuh_tempo' => now()->toDateString(),
            'status' => 'Belum Dibayar',
        ]);
        $orderId = 'BILL-'.$tagihan->id.'-1795913057';
        $payment = Pembayaran::create([
            'kode_pembayaran' => 'PAY-SYNC-PENDING',
            'user_id' => $user->id,
            'tagihan_id' => $tagihan->id,
            'jenis_pembayaran' => 'Tagihan Bulanan',
            'nominal' => 350000,
            'metode_pembayaran' => 'QRIS',
            'status' => 'Menunggu Validasi',
            'catatan_penghuni' => 'Order ID: '.$orderId,
        ]);
        $status = $this->settledStatus($orderId, 350000, 'trx-sync-pending');
        $status->transaction_status = 'pending';
        $this->mockMidtransStatus($orderId, $status);

        $this->artisan('midtrans:sync-status', ['order_id' => $orderId])->assertSuccessful();

        $this->assertDatabaseHas('pembayarans', [
            'id' => $payment->id,
            'status' => 'Menunggu Validasi',
            'midtrans_transaction_id' => null,
        ]);
        $this->assertDatabaseHas('tagihans', [
            'id' => $tagihan->id,
            'status' => 'Belum Dibayar',
        ]);
    }

    public function test_settlement_with_wrong_amount_leaves_payment_and_tagihan_unchanged(): void
    {
        $user = User::factory()->create();
        $kamar = $this->createKamar();
        $tagihan = Tagihan::create([
            'nomor_tagihan' => 'INV-SYNC-WRONG-AMOUNT',
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'periode' => 'November 2026',
            'bulan_ke' => 1,
            'nominal' => 350000,
            'potongan_dp' => 0,
            'total_bayar' => 350000,
            'tanggal_jatuh_tempo' => now()->toDateString(),
            'status' => 'Belum Dibayar',
        ]);
        $orderId = 'BILL-'.$tagihan->id.'-1795913057';
        $payment = Pembayaran::create([
            'kode_pembayaran' => 'PAY-SYNC-WRONG-AMOUNT',
            'user_id' => $user->id,
            'tagihan_id' => $tagihan->id,
            'jenis_pembayaran' => 'Tagihan Bulanan',
            'nominal' => 350000,
            'metode_pembayaran' => 'QRIS',
            'status' => 'Menunggu Validasi',
            'catatan_penghuni' => 'Order ID: '.$orderId,
        ]);
        $this->mockMidtransStatus($orderId, $this->settledStatus($orderId, 349999, 'trx-sync-wrong-amount'));

        $this->artisan('midtrans:sync-status', ['order_id' => $orderId])->assertSuccessful();

        $this->assertDatabaseHas('pembayarans', [
            'id' => $payment->id,
            'status' => 'Menunggu Validasi',
            'midtrans_transaction_id' => null,
        ]);
        $this->assertDatabaseHas('tagihans', [
            'id' => $tagihan->id,
            'status' => 'Belum Dibayar',
        ]);
    }

    public function test_settlement_does_not_change_manual_transfer_payment(): void
    {
        $user = User::factory()->create();
        $kamar = $this->createKamar();
        $tagihan = Tagihan::create([
            'nomor_tagihan' => 'INV-SYNC-TRANSFER',
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'periode' => 'November 2026',
            'bulan_ke' => 1,
            'nominal' => 350000,
            'potongan_dp' => 0,
            'total_bayar' => 350000,
            'tanggal_jatuh_tempo' => now()->toDateString(),
            'status' => 'Menunggu Validasi',
        ]);
        $orderId = 'BILL-'.$tagihan->id.'-1795913057';
        $payment = Pembayaran::create([
            'kode_pembayaran' => 'PAY-SYNC-TRANSFER',
            'user_id' => $user->id,
            'tagihan_id' => $tagihan->id,
            'jenis_pembayaran' => 'Tagihan Bulanan',
            'nominal' => 350000,
            'metode_pembayaran' => 'Transfer Bank',
            'midtrans_transaction_id' => 'trx-sync-transfer',
            'status' => 'Menunggu Validasi',
            'catatan_penghuni' => 'Order ID: '.$orderId,
        ]);
        $this->mockMidtransStatus($orderId, $this->settledStatus($orderId, 350000, 'trx-sync-transfer'));

        $this->artisan('midtrans:sync-status', ['order_id' => $orderId])->assertSuccessful();

        $this->assertDatabaseHas('pembayarans', [
            'id' => $payment->id,
            'metode_pembayaran' => 'Transfer Bank',
            'status' => 'Menunggu Validasi',
        ]);
        $this->assertDatabaseHas('tagihans', [
            'id' => $tagihan->id,
            'status' => 'Menunggu Validasi',
        ]);
    }

    private function createKamar(): Kamar
    {
        $suffix = uniqid();
        $tipeKamar = TipeKamar::create([
            'nama_tipe' => 'Tipe '.$suffix,
            'slug' => 'tipe-'.$suffix,
            'harga_bulanan' => 1000000,
        ]);

        return Kamar::create([
            'tipe_kamar_id' => $tipeKamar->id,
            'nomor_kamar' => 'K-'.$suffix,
            'lantai' => 1,
            'harga' => 1000000,
            'status' => 'Terisi',
        ]);
    }

    private function mockMidtransStatus(string $orderId, object $status, int $calls = 1): void
    {
        $midtransService = Mockery::mock(MidtransService::class);
        $midtransService->shouldReceive('getTransactionStatus')
            ->times($calls)
            ->with($orderId)
            ->andReturn($status);

        $this->app->instance(MidtransService::class, $midtransService);
    }

    private function settledStatus(string $orderId, int $grossAmount, string $transactionId): object
    {
        return (object) [
            'status_code' => '200',
            'order_id' => $orderId,
            'transaction_status' => 'settlement',
            'payment_type' => 'qris',
            'gross_amount' => number_format($grossAmount, 2, '.', ''),
            'transaction_id' => $transactionId,
            'settlement_time' => '2026-11-29 12:00:00',
        ];
    }
}
