<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Kamar;
use App\Models\Pembayaran;
use App\Models\Perpanjangan;
use App\Models\RiwayatAktivitas;
use App\Models\Sewa;
use App\Models\Tagihan;
use App\Notifications\BusinessNotification;
use App\Services\MidtransService;
use App\Services\Notifications\NotificationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MidtransWebhookController extends Controller
{
    public function __construct(
        private readonly MidtransService $midtransService,
        private readonly NotificationService $notificationService
    ) {}

    /**
     * Handle Midtrans payment notification webhook.
     */
    public function handleNotification(Request $request): JsonResponse
    {
        $payload = $request->all();
        Log::info('Midtrans Webhook: Notification received', [
            'order_id' => $payload['order_id'] ?? null,
            'transaction_status' => $payload['transaction_status'] ?? null,
            'payment_type' => $payload['payment_type'] ?? null,
            'gross_amount' => $payload['gross_amount'] ?? null,
            'status_code' => $payload['status_code'] ?? null,
            'transaction_id' => $payload['transaction_id'] ?? null,
        ]);

        $orderId = $payload['order_id'] ?? null;
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');
        $inputSignature = $payload['signature_key'] ?? null;
        $transactionStatus = $payload['transaction_status'] ?? null;
        $fraudStatus = $payload['fraud_status'] ?? null;
        $transactionId = $payload['transaction_id'] ?? null;
        $paymentType = $payload['payment_type'] ?? null;
        $paymentType = is_string($paymentType) ? strtolower($paymentType) : null;

        if (! $orderId || ! $statusCode || ! $grossAmount || ! $inputSignature) {
            Log::warning('Midtrans Webhook: Missing required signature fields', ['order_id' => $orderId]);

            return response()->json(['status' => 'error', 'message' => 'Missing required notification signature fields'], 400);
        }

        if (! $this->midtransService->isValidSignature($orderId, $statusCode, $grossAmount, $inputSignature)) {
            Log::warning('Midtrans Webhook: Invalid signature key detected!', ['order_id' => $orderId]);

            return response()->json(['status' => 'error', 'message' => 'Invalid signature key'], 401);
        }

        $isSuccessStatus = $transactionStatus === 'settlement' || ($transactionStatus === 'capture' && $fraudStatus === 'accept');

        if ($isSuccessStatus && $paymentType !== 'qris') {
            Log::warning('Midtrans Webhook: Successful notification is not a QRIS payment', [
                'order_id' => $orderId,
                'payment_type' => $paymentType,
            ]);

            return response()->json(['status' => 'error', 'message' => 'Only QRIS payments are processed automatically'], 400);
        }

        if ($isSuccessStatus && ! $transactionId) {
            Log::warning('Midtrans Webhook: Missing transaction ID for successful payment', ['order_id' => $orderId]);

            return response()->json(['status' => 'error', 'message' => 'Missing transaction ID'], 400);
        }

        try {
            $response = null;
            DB::transaction(function () use (
                $orderId,
                $payload,
                $transactionStatus,
                $isSuccessStatus,
                $transactionId,
                $paymentType,
                $grossAmount,
                &$response
            ) {
                $isPerpanjangan = str_starts_with($orderId, 'EXT-');
                $isTagihan = str_starts_with($orderId, 'BILL-');

                // ------------------- Perpanjangan -------------------
                if ($isPerpanjangan) {
                    $parts = explode('-', $orderId);
                    $perpanjanganId = $parts[1] ?? null;
                    $perpanjangan = Perpanjangan::with(['sewa.kamar', 'user'])
                        ->where('id', $perpanjanganId)
                        ->lockForUpdate()
                        ->first();

                    if (! $perpanjangan) {
                        $response = response()->json(['status' => 'error', 'message' => 'Perpanjangan not found'], 404);

                        return;
                    }

                    $isLunas = $perpanjangan->tipe_pembayaran === 'Lunas';
                    $jenisPembayaran = $isLunas ? 'Pelunasan Perpanjangan' : 'DP Perpanjangan';

                    // Verify amount for perpanjangan (DP vs Lunas)
                    $expectedNominal = $isLunas ? (float) $perpanjangan->nominal_total : (float) $perpanjangan->nominal_dp;
                    if (abs(round($expectedNominal) - (float) $grossAmount) > 0.01) {
                        $response = response()->json(['status' => 'error', 'message' => 'Gross amount mismatch for perpanjangan'], 400);

                        return;
                    }

                    $existing = $this->findExistingQrisPayment(
                        'perpanjangan_id',
                        $perpanjangan->id,
                        $perpanjangan->user_id,
                        $jenisPembayaran,
                        $transactionId,
                        $orderId
                    );

                    if ($existing && in_array($existing->status, ['Lunas', 'DP Dibayar'])) {
                        if (! $isSuccessStatus) {
                            $response = response()->json(['status' => 'success', 'message' => 'Ignored delayed webhook'], 200);

                            return;
                        }
                        $paidAt = isset($payload['settlement_time']) ? Carbon::parse($payload['settlement_time']) : Carbon::now();
                        $nominal = $isLunas ? (float) $perpanjangan->nominal_total : (float) $perpanjangan->nominal_dp;
                        $label = $isLunas ? 'Lunas' : 'DP';
                        $this->markPaymentSettled(
                            $existing,
                            (string) $transactionId,
                            (string) $paymentType,
                            $paidAt,
                            $nominal,
                            $isLunas ? 'Lunas' : 'DP Dibayar',
                            "Pembayaran {$label} QRIS via Midtrans (Order ID: {$orderId})"
                        );
                        $this->activateApprovedPerpanjangan($perpanjangan);
                        $response = response()->json(['status' => 'success', 'message' => 'Notification already processed (idempotent)'], 200);

                        return;
                    }

                    if (! $isSuccessStatus) {
                        $response = response()->json(['status' => 'success', 'message' => 'Notification acknowledged; payment is not settled'], 200);

                        return;
                    }

                    if ($isSuccessStatus) {
                        $paidAt = isset($payload['settlement_time']) ? Carbon::parse($payload['settlement_time']) : Carbon::now();
                        $isApproved = $perpanjangan->status === 'Menunggu Pembayaran DP';

                        $nominal = $isLunas ? (float) $perpanjangan->nominal_total : (float) $perpanjangan->nominal_dp;
                        $label = $isLunas ? 'Lunas' : 'DP';

                        $pembayaran = $existing;

                        if (! $pembayaran) {
                            $kode = 'PAY-'.date('Ymd').'-'.strtoupper(Str::random(5));
                            $pembayaran = new Pembayaran;
                            $pembayaran->kode_pembayaran = $kode;
                            $pembayaran->user_id = $perpanjangan->user_id;
                            $pembayaran->perpanjangan_id = $perpanjangan->id;
                            $pembayaran->jenis_pembayaran = $jenisPembayaran;
                            $pembayaran->nominal = $nominal;
                            $pembayaran->metode_pembayaran = 'QRIS';
                        }

                        $this->markPaymentSettled(
                            $pembayaran,
                            (string) $transactionId,
                            (string) $paymentType,
                            $paidAt,
                            $nominal,
                            $isLunas ? 'Lunas' : 'DP Dibayar',
                            "Pembayaran {$label} QRIS via Midtrans (Order ID: {$orderId})"
                        );

                        if ($isApproved) {
                            $this->activateApprovedPerpanjangan($perpanjangan);
                        }

                        $nomorKamar = $perpanjangan->sewa->kamar->nomor_kamar ?? '-';
                        RiwayatAktivitas::catat(
                            $perpanjangan->user_id,
                            "Pembayaran {$label} QRIS Perpanjangan Diterima",
                            "Pembayaran {$label} QRIS perpanjangan kamar {$nomorKamar} ({$perpanjangan->durasi_bulan} Bulan) sebesar Rp ".number_format($nominal, 0, ',', '.').' telah dikonfirmasi otomatis oleh Midtrans.'.($isApproved ? ' Pengajuan yang telah disetujui kini aktif.' : ' Persetujuan perpanjangan tetap diproses terpisah.'),
                            'success'
                        );

                        $notification = new BusinessNotification(
                            'perpanjangan',
                            $isApproved ? 'aktif' : 'menunggu_validasi',
                            "Pembayaran {$label} QRIS Perpanjangan Diterima",
                            "Pembayaran {$label} QRIS perpanjangan kamar {$nomorKamar} telah dikonfirmasi otomatis oleh Midtrans.".($isApproved ? ' Pengajuan yang telah disetujui kini aktif.' : ' Persetujuan perpanjangan tetap diproses terpisah.'),
                            "perpanjangan:{$perpanjangan->id}:".($isApproved ? 'aktif' : 'menunggu_validasi'),
                            ['entity_type' => 'perpanjangan', 'entity_id' => $perpanjangan->id, 'actor_id' => $perpanjangan->user_id]
                        );
                        $this->notificationService->sendToRoleAfterCommit('pengelola', $notification, $perpanjangan->user_id);
                        $this->notificationService->sendToRoleAfterCommit('super-admin', $notification, $perpanjangan->user_id);
                        $response = response()->json(['status' => 'success', 'message' => 'Perpanjangan payment processed'], 200);

                        return;
                    }
                }

                // ------------------- Tagihan -------------------
                if ($isTagihan) {
                    $parts = explode('-', $orderId);
                    $tagihanId = $parts[1] ?? null;
                    $tagihan = Tagihan::with(['kamar', 'user'])
                        ->where('id', $tagihanId)
                        ->lockForUpdate()
                        ->first();

                    if (! $tagihan) {
                        $response = response()->json(['status' => 'error', 'message' => 'Tagihan not found'], 404);

                        return;
                    }

                    // Verify amount for tagihan (gross amount must match total_bayar)
                    if (abs(round((float) $tagihan->total_bayar) - (float) $grossAmount) > 0.01) {
                        Log::warning('Midtrans Webhook: Gross amount mismatch for tagihan', [
                            'order_id' => $orderId,
                            'expected_amount' => round((float) $tagihan->total_bayar),
                            'received_amount' => $grossAmount,
                        ]);
                        $response = response()->json(['status' => 'error', 'message' => 'Gross amount mismatch for Tagihan'], 400);

                        return;
                    }

                    $existing = $this->findExistingQrisPayment(
                        'tagihan_id',
                        $tagihan->id,
                        $tagihan->user_id,
                        'Tagihan Bulanan',
                        $transactionId,
                        $orderId
                    );

                    if ($existing && in_array($existing->status, ['Lunas', 'DP Dibayar'])) {
                        if (! $isSuccessStatus) {
                            $response = response()->json(['status' => 'success', 'message' => 'Ignored delayed webhook'], 200);

                            return;
                        }
                        if ($tagihan->status !== 'Lunas') {
                            $tagihan->status = 'Lunas';
                            $tagihan->save();
                        }
                        $paidAt = isset($payload['settlement_time']) ? Carbon::parse($payload['settlement_time']) : Carbon::now();
                        $this->markPaymentSettled(
                            $existing,
                            (string) $transactionId,
                            (string) $paymentType,
                            $paidAt,
                            (float) $tagihan->total_bayar,
                            'Lunas',
                            "Pembayaran Tagihan Bulanan QRIS via Midtrans (Order ID: {$orderId})"
                        );
                        $response = response()->json(['status' => 'success', 'message' => 'Notification already processed (idempotent)'], 200);

                        return;
                    }

                    if (! $isSuccessStatus) {
                        $response = response()->json(['status' => 'success', 'message' => 'Notification acknowledged; payment is not settled'], 200);

                        return;
                    }

                    if ($isSuccessStatus) {
                        $paidAt = isset($payload['settlement_time']) ? Carbon::parse($payload['settlement_time']) : Carbon::now();
                        $tagihan->status = 'Lunas';
                        $tagihan->save();

                        $pembayaran = $existing;

                        if (! $pembayaran) {
                            $kode = 'PAY-'.date('Ymd').'-'.strtoupper(Str::random(5));
                            $pembayaran = new Pembayaran;
                            $pembayaran->kode_pembayaran = $kode;
                            $pembayaran->user_id = $tagihan->user_id;
                            $pembayaran->tagihan_id = $tagihan->id;
                            $pembayaran->jenis_pembayaran = 'Tagihan Bulanan';
                            $pembayaran->nominal = $tagihan->total_bayar;
                            $pembayaran->metode_pembayaran = 'QRIS';
                        }

                        $this->markPaymentSettled(
                            $pembayaran,
                            (string) $transactionId,
                            (string) $paymentType,
                            $paidAt,
                            (float) $tagihan->total_bayar,
                            'Lunas',
                            "Pembayaran Tagihan Bulanan QRIS via Midtrans (Order ID: {$orderId})"
                        );

                        $nomorKamar = $tagihan->kamar->nomor_kamar ?? '-';
                        // Activity log for Tagihan: payment confirmed automatically by Midtrans, tagihan now Lunas
                        RiwayatAktivitas::catat(
                            $tagihan->user_id,
                            'Pembayaran Tagihan QRIS Dikonfirmasi',
                            "Pembayaran QRIS Tagihan {$tagihan->periode} ({$tagihan->nomor_tagihan}) sebesar Rp ".number_format($tagihan->total_bayar, 0, ',', '.').' telah dikonfirmasi otomatis oleh Midtrans dan tagihan kini berstatus Lunas.',
                            'success'
                        );

                        // Notification for approved Tagihan QRIS
                        $notification = new BusinessNotification(
                            'pembayaran',
                            'disetujui',
                            'Pembayaran Tagihan QRIS Disetujui',
                            "Pembayaran QRIS Tagihan {$tagihan->periode} ({$tagihan->nomor_tagihan}) telah otomatis dikonfirmasi oleh Midtrans dan tagihan kini berstatus Lunas.",
                            "tagihan:{$tagihan->id}:disetujui",
                            ['entity_type' => 'tagihan', 'entity_id' => $tagihan->id, 'actor_id' => $tagihan->user_id]
                        );
                        $this->notificationService->sendToRoleAfterCommit('pengelola', $notification, $tagihan->user_id);
                        $this->notificationService->sendToRoleAfterCommit('super-admin', $notification, $tagihan->user_id);
                        $response = response()->json(['status' => 'success', 'message' => 'Tagihan payment processed'], 200);

                        return;
                    }
                }

                // ------------------- Booking (default) -------------------
                $booking = Booking::where('midtrans_order_id', $orderId)->lockForUpdate()->first();
                if (! $booking) {
                    $response = response()->json(['status' => 'error', 'message' => 'Booking not found'], 404);

                    return;
                }

                // Determine if booking is Lunas for status decisions
                $isLunas = $booking->tipe_pembayaran === 'Lunas';

                // Verify amount for booking
                $expected = $isLunas ? (float) $booking->total_harga : (float) $booking->nominal_dp;
                if (abs(round($expected) - (float) $grossAmount) > 0.01) {
                    Log::warning('Midtrans Webhook: Gross amount mismatch for booking', [
                        'order_id' => $orderId,
                        'expected_amount' => round($expected),
                        'received_amount' => $grossAmount,
                    ]);
                    $response = response()->json(['status' => 'error', 'message' => 'Gross amount does not match expected payment amount'], 400);

                    return;
                }

                // Idempotency for booking payments
                $existing = $this->findExistingQrisPayment(
                    'booking_id',
                    $booking->id,
                    $booking->user_id,
                    'Booking Awal',
                    $transactionId,
                    $orderId
                );
                $existing ??= Pembayaran::query()
                    ->where('booking_id', $booking->id)
                    ->where('user_id', $booking->user_id)
                    ->where('jenis_pembayaran', 'Booking Awal')
                    ->where('metode_pembayaran', 'QRIS')
                    ->where('midtrans_transaction_id', 'TRX-'.$booking->kode_booking)
                    ->lockForUpdate()
                    ->first();

                if ($existing && in_array($existing->status, ['Lunas', 'DP Dibayar'])) {
                    if (! $isSuccessStatus) {
                        $response = response()->json(['status' => 'success', 'message' => 'Ignored delayed webhook'], 200);

                        return;
                    }
                }

                if ($transactionStatus === 'pending') {
                    $booking->status = 'Menunggu Pembayaran';
                    $booking->save();
                    $response = response()->json(['status' => 'success', 'message' => 'Pending webhook recorded'], 200);

                    return;
                }

                if ($isSuccessStatus) {
                    $paidAt = isset($payload['settlement_time']) ? Carbon::parse($payload['settlement_time']) : Carbon::now();
                    $booking->midtrans_status = $transactionStatus;
                    $booking->status = 'Aktif';
                    $booking->midtrans_paid_at = $paidAt;
                    $booking->save();

                    $pembayaran = $existing;
                    if (! $pembayaran) {
                        $kode = 'PAY-'.date('Ymd').'-'.strtoupper(Str::random(5));
                        $pembayaran = new Pembayaran;
                        $pembayaran->kode_pembayaran = $kode;
                        $pembayaran->user_id = $booking->user_id;
                        $pembayaran->booking_id = $booking->id;
                        $pembayaran->jenis_pembayaran = 'Booking Awal';
                        $pembayaran->metode_pembayaran = 'QRIS';
                    }

                    $this->markPaymentSettled(
                        $pembayaran,
                        (string) $transactionId,
                        (string) $paymentType,
                        $paidAt,
                        $expected,
                        $isLunas ? 'Lunas' : 'DP Dibayar',
                        "Pembayaran QRIS Booking via Midtrans (Order ID: {$orderId})"
                    );

                    $kamar = Kamar::lockForUpdate()->find($booking->kamar_id);
                    if ($kamar) {
                        $kamar->status = 'Terisi';
                        $kamar->save();
                    }

                    $sewa = Sewa::where('booking_id', $booking->id)->lockForUpdate()->first();
                    if (! $sewa && $kamar) {
                        $sewa = Sewa::create([
                            'user_id' => $booking->user_id,
                            'kamar_id' => $booking->kamar_id,
                            'booking_id' => $booking->id,
                            'status' => 'Aktif',
                            'harga_per_bulan' => $kamar->harga,
                            'tanggal_mulai' => $booking->tanggal_mulai,
                            'tanggal_selesai' => Carbon::parse($booking->tanggal_mulai)
                                ->addMonths($booking->durasi_bulan)
                                ->subDay(),
                        ]);
                    }

                    Booking::ensureActiveBookingIntegrity($booking);

                    $response = response()->json(['status' => 'success', 'message' => 'Booking payment processed'], 200);

                    return;
                }

                // Other statuses (expire, cancel, deny, failure)
                if (in_array($transactionStatus, ['expire', 'cancel', 'deny', 'failure'])) {
                    $booking->status = 'Dibatalkan';
                    $booking->save();
                    $response = response()->json(['status' => 'success', 'message' => 'Booking cancelled/expired'], 200);

                    return;
                }
            });

            if ($response) {
                Log::info('Midtrans Webhook: Notification response sent', [
                    'order_id' => $orderId,
                    'transaction_status' => $transactionStatus,
                    'http_status' => $response->getStatusCode(),
                ]);

                return $response;
            }
        } catch (\Throwable $e) {
            Log::error('Midtrans Webhook: Error processing notification', ['order_id' => $orderId, 'error' => $e->getMessage()]);

            return response()->json(['status' => 'error', 'message' => 'Internal server error while processing webhook'], 500);
        }

        return response()->json(['status' => 'success', 'message' => 'Notification processed successfully'], 200);
    }

    private function activateApprovedPerpanjangan(Perpanjangan $perpanjangan): void
    {
        if ($perpanjangan->status !== 'Menunggu Pembayaran DP') {
            return;
        }

        $sewa = $perpanjangan->sewa;
        if (! $sewa) {
            throw new \RuntimeException('Data kontrak sewa aktif terkait perpanjangan tidak ditemukan.');
        }

        $durasiBulan = (int) $perpanjangan->durasi_bulan;
        $hargaPerBulan = (float) ($sewa->harga_per_bulan ?? 0);
        $nominalTotal = (float) $perpanjangan->nominal_total;
        $nominalDp = (float) $perpanjangan->nominal_dp;
        $tanggalMulaiBaru = $perpanjangan->tanggal_mulai_baru
            ? Carbon::parse($perpanjangan->tanggal_mulai_baru)
            : null;
        $tanggalSelesaiBaru = $perpanjangan->tanggal_selesai_baru
            ? Carbon::parse($perpanjangan->tanggal_selesai_baru)
            : null;
        $isLunas = $perpanjangan->tipe_pembayaran === 'Lunas';

        if ($durasiBulan <= 0 || $hargaPerBulan <= 0 || $nominalTotal <= 0 || (! $isLunas && $nominalDp <= 0) || ! $tanggalMulaiBaru || ! $tanggalSelesaiBaru) {
            throw new \RuntimeException('Data perpanjangan atau tarif sewa tidak valid untuk proses aktivasi.');
        }

        $perpanjangan->status = 'Aktif';
        $perpanjangan->save();

        $sewa->tanggal_selesai = $tanggalSelesaiBaru;
        $sewa->status = 'Aktif';
        $sewa->save();

        if (Tagihan::where('perpanjangan_id', $perpanjangan->id)->exists()) {
            return;
        }

        for ($bulan = 1; $bulan <= $durasiBulan; $bulan++) {
            $tanggalJatuhTempo = $tanggalMulaiBaru->copy()->addMonths($bulan - 1);
            $nominalBulanan = $isLunas
                ? 0
                : max(0, $hargaPerBulan - ($bulan === 1 ? $nominalDp : 0));

            Tagihan::create([
                'nomor_tagihan' => 'INV-EXT-'.date('Ymd').'-'.strtoupper(Str::random(4)).'-'.$bulan,
                'user_id' => $perpanjangan->user_id,
                'kamar_id' => $sewa->kamar_id,
                'sewa_id' => $sewa->id,
                'perpanjangan_id' => $perpanjangan->id,
                'periode' => 'Perpanjangan ('.$tanggalJatuhTempo->translatedFormat('F Y').')',
                'bulan_ke' => $bulan,
                'nominal' => $hargaPerBulan,
                'potongan_dp' => $isLunas || $bulan > 1 ? 0 : $nominalDp,
                'total_bayar' => $nominalBulanan,
                'tanggal_jatuh_tempo' => $tanggalJatuhTempo,
                'status' => $nominalBulanan <= 0 ? 'Lunas' : 'Belum Dibayar',
            ]);
        }
    }

    private function findExistingQrisPayment(
        string $relationColumn,
        int $relationId,
        int $userId,
        string $paymentKind,
        ?string $transactionId,
        string $orderId
    ): ?Pembayaran {
        $query = fn () => Pembayaran::query()
            ->where($relationColumn, $relationId)
            ->where('user_id', $userId)
            ->where('jenis_pembayaran', $paymentKind)
            ->where('metode_pembayaran', 'QRIS');

        if ($transactionId) {
            $payment = $query()
                ->where('midtrans_transaction_id', $transactionId)
                ->lockForUpdate()
                ->first();

            if ($payment) {
                return $payment;
            }
        }

        $payment = $query()
            ->where('catatan_penghuni', 'like', '%'.$orderId.'%')
            ->lockForUpdate()
            ->first();

        if ($payment) {
            return $payment;
        }

        $legacyPayments = $query()
            ->whereNull('midtrans_transaction_id')
            ->where(function ($builder) {
                $builder->whereNull('catatan_penghuni')
                    ->orWhere('catatan_penghuni', 'not like', '%Order ID:%');
            })
            ->lockForUpdate()
            ->limit(2)
            ->get();

        return $legacyPayments->count() === 1 ? $legacyPayments->first() : null;
    }

    private function markPaymentSettled(
        Pembayaran $pembayaran,
        string $transactionId,
        string $paymentType,
        Carbon $paidAt,
        float $nominal,
        string $status,
        string $note
    ): void {
        $pembayaran->metode_pembayaran = 'QRIS';
        $pembayaran->nominal = $nominal;
        $pembayaran->midtrans_transaction_id = $transactionId;
        $pembayaran->midtrans_payment_type = $paymentType;
        $pembayaran->tanggal_bayar = $paidAt->toDateString();
        $pembayaran->diverifikasi_pada = $paidAt;
        $pembayaran->status = $status;
        $pembayaran->catatan_penghuni = $note;
        $pembayaran->save();
    }
}
