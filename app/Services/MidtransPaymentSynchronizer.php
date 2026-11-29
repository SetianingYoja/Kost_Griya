<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Pembayaran;
use App\Models\Perpanjangan;
use App\Models\Tagihan;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MidtransPaymentSynchronizer
{
    public function __construct(private readonly MidtransService $midtransService) {}

    /**
     * @return array{status: string, message: string}
     */
    public function synchronize(string $orderId): array
    {
        $status = $this->midtransService->getTransactionStatus($orderId);

        if ((string) ($status->status_code ?? '') !== '200') {
            throw new RuntimeException('Midtrans status API did not return a successful response.');
        }

        if (($status->order_id ?? null) !== $orderId) {
            return ['status' => 'order_mismatch', 'message' => 'Midtrans returned a different order ID; no database changes were made.'];
        }

        if (strtolower((string) ($status->transaction_status ?? '')) !== 'settlement') {
            return ['status' => 'not_settled', 'message' => 'Midtrans transaction is not settled; no database changes were made.'];
        }

        $paymentType = strtolower((string) ($status->payment_type ?? ''));
        if ($paymentType !== 'qris') {
            return ['status' => 'not_qris', 'message' => 'Transaction is not QRIS; no database changes were made.'];
        }

        $transactionId = (string) ($status->transaction_id ?? '');
        $grossAmount = (string) ($status->gross_amount ?? '');
        if ($transactionId === '' || ! is_numeric($grossAmount)) {
            return ['status' => 'invalid_status', 'message' => 'Midtrans status is missing a transaction ID or valid gross amount.'];
        }

        return DB::transaction(function () use ($orderId, $status, $paymentType, $transactionId, $grossAmount): array {
            $paymentDetails = $this->resolvePaymentDetails($orderId, $transactionId);

            if (! $paymentDetails) {
                return ['status' => 'payment_not_found', 'message' => 'No matching QRIS payment record was found; no database changes were made.'];
            }

            if (abs(round($paymentDetails['expected_amount']) - (float) $grossAmount) > 0.01) {
                return ['status' => 'amount_mismatch', 'message' => 'Midtrans gross amount does not match the related booking, bill, or extension; no database changes were made.'];
            }

            $paidAt = Carbon::parse(
                (string) ($status->settlement_time ?? $status->transaction_time ?? now())
            );
            $payment = $paymentDetails['payment'];
            $payment->nominal = $paymentDetails['expected_amount'];
            $payment->metode_pembayaran = 'QRIS';
            $payment->midtrans_transaction_id = $transactionId;
            $payment->midtrans_payment_type = $paymentType;
            $payment->tanggal_bayar = $paidAt->toDateString();
            $payment->diverifikasi_pada = $paidAt;
            $payment->status = $paymentDetails['payment_status'];
            $payment->catatan_penghuni = "Pembayaran QRIS via Midtrans (Order ID: {$orderId})";
            $payment->save();

            if ($paymentDetails['tagihan']) {
                $paymentDetails['tagihan']->status = 'Lunas';
                $paymentDetails['tagihan']->save();
            }

            return [
                'status' => 'updated',
                'message' => "Payment {$payment->kode_pembayaran} updated to {$payment->status}."
                    .($paymentDetails['tagihan'] ? " Tagihan {$paymentDetails['tagihan']->nomor_tagihan} updated to Lunas." : ''),
            ];
        });
    }

    /**
     * @return array{
     *     payment: Pembayaran,
     *     expected_amount: float,
     *     payment_status: string,
     *     tagihan: Tagihan|null
     * }|null
     */
    private function resolvePaymentDetails(string $orderId, string $transactionId): ?array
    {
        if (preg_match('/^BILL-(\d+)-\d+$/', $orderId, $matches) === 1) {
            $tagihan = Tagihan::query()
                ->whereKey((int) $matches[1])
                ->lockForUpdate()
                ->first();

            if (! $tagihan) {
                return null;
            }

            $payment = $this->findExistingQrisPayment(
                'tagihan_id',
                $tagihan->id,
                $tagihan->user_id,
                'Tagihan Bulanan',
                $transactionId,
                $orderId
            );

            return $payment ? [
                'payment' => $payment,
                'expected_amount' => (float) $tagihan->total_bayar,
                'payment_status' => 'Lunas',
                'tagihan' => $tagihan,
            ] : null;
        }

        if (preg_match('/^EXT-(\d+)-\d+$/', $orderId, $matches) === 1) {
            $perpanjangan = Perpanjangan::query()
                ->whereKey((int) $matches[1])
                ->lockForUpdate()
                ->first();

            if (! $perpanjangan) {
                return null;
            }

            $isLunas = $perpanjangan->tipe_pembayaran === 'Lunas';
            $payment = $this->findExistingQrisPayment(
                'perpanjangan_id',
                $perpanjangan->id,
                $perpanjangan->user_id,
                $isLunas ? 'Pelunasan Perpanjangan' : 'DP Perpanjangan',
                $transactionId,
                $orderId
            );

            return $payment ? [
                'payment' => $payment,
                'expected_amount' => (float) ($isLunas ? $perpanjangan->nominal_total : $perpanjangan->nominal_dp),
                'payment_status' => $isLunas ? 'Lunas' : 'DP Dibayar',
                'tagihan' => null,
            ] : null;
        }

        $booking = Booking::query()
            ->where('midtrans_order_id', $orderId)
            ->lockForUpdate()
            ->first();

        if (! $booking) {
            return null;
        }

        $isLunas = $booking->tipe_pembayaran === 'Lunas';
        $payment = $this->findExistingQrisPayment(
            'booking_id',
            $booking->id,
            $booking->user_id,
            'Booking Awal',
            $transactionId,
            $orderId
        );
        $payment ??= Pembayaran::query()
            ->where('booking_id', $booking->id)
            ->where('user_id', $booking->user_id)
            ->where('jenis_pembayaran', 'Booking Awal')
            ->where('metode_pembayaran', 'QRIS')
            ->where('midtrans_transaction_id', 'TRX-'.$booking->kode_booking)
            ->lockForUpdate()
            ->first();

        return $payment ? [
            'payment' => $payment,
            'expected_amount' => (float) ($isLunas ? $booking->total_harga : $booking->nominal_dp),
            'payment_status' => $isLunas ? 'Lunas' : 'DP Dibayar',
            'tagihan' => null,
        ] : null;
    }

    private function findExistingQrisPayment(
        string $relationColumn,
        int $relationId,
        int $userId,
        string $paymentKind,
        string $transactionId,
        string $orderId
    ): ?Pembayaran {
        $query = fn () => Pembayaran::query()
            ->where($relationColumn, $relationId)
            ->where('user_id', $userId)
            ->where('jenis_pembayaran', $paymentKind)
            ->where('metode_pembayaran', 'QRIS');

        $payment = $query()
            ->where('midtrans_transaction_id', $transactionId)
            ->lockForUpdate()
            ->first();

        if ($payment) {
            return $payment;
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
}
