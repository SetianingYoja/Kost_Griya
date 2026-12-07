<?php

namespace App\Http\Controllers\Penghuni;

use App\Http\Controllers\Controller;
use App\Models\Keluhan;
use App\Models\Rating;
use App\Models\RiwayatAktivitas;
use App\Models\Sewa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RatingController extends Controller
{
    private function getEligibleActiveSewa(): ?Sewa
    {
        $sewa = Sewa::with(['kamar', 'booking.pembayarans'])
            ->where('user_id', Auth::id())
            ->where('status', 'Aktif')
            ->latest()
            ->first();

        if (! $sewa) {
            return null;
        }

        $booking = $sewa->booking;

        // Booking berstatus 'Aktif' berasal dari jalur QRIS/Midtrans (otomatis aktif setelah settlement).
        // Booking berstatus 'Selesai' berasal dari jalur transfer manual yang divalidasi Pengelola.
        // Keduanya merupakan kondisi sewa yang sah dan berhak memberi rating.
        $hasApprovedBooking = $booking && in_array($booking->status, ['Aktif', 'Selesai'], true);
        $hasValidPayment = $booking && $booking->pembayarans()
            ->whereIn('status', ['Lunas', 'DP Dibayar'])
            ->exists();

        if (! $hasApprovedBooking || ! $hasValidPayment) {
            return null;
        }

        return $sewa;
    }

    public function index(Request $request)
    {
        $user = Auth::user();
        $fromDate = $request->query('from_date');
        $toDate = $request->query('to_date');

        $query = Rating::with('keluhan')->where('user_id', $user->id);

        if ($fromDate) {
            $query->whereDate('created_at', '>=', $fromDate);
        }

        if ($toDate) {
            $query->whereDate('created_at', '<=', $toDate);
        }

        $ratings = $query->latest()->paginate(10)->withQueryString();
        $completedKeluhansWithoutRating = Keluhan::where('user_id', $user->id)
            ->where('status', 'Selesai')
            ->whereDoesntHave('rating')
            ->get();

        return view('penghuni.rating.index', compact('ratings', 'completedKeluhansWithoutRating', 'fromDate', 'toDate'));
    }

    public function create(Request $request)
    {
        $activeSewa = $this->getEligibleActiveSewa();

        if (! $activeSewa) {
            return redirect()->route('penghuni.dashboard')
                ->with('error', 'Anda belum dapat memberi rating. Pastikan booking Anda telah disetujui, pembayaran booking (DP atau lunas) sudah berhasil, dan Anda memiliki sewa aktif.');
        }

        $keluhan = null;
        if ($request->filled('keluhan_id')) {
            $keluhan = Keluhan::where('user_id', Auth::id())
                ->where('kamar_id', $activeSewa->kamar_id)
                ->where('status', 'Selesai')
                ->findOrFail($request->keluhan_id);
        }

        return view('penghuni.rating.create', compact('keluhan', 'activeSewa'));
    }

    public function store(Request $request)
    {
        $activeSewa = $this->getEligibleActiveSewa();

        if (! $activeSewa) {
            return redirect()->route('penghuni.dashboard')
                ->with('error', 'Anda belum memenuhi syarat untuk memberi rating. Pastikan booking Anda telah disetujui, pembayaran booking (DP atau lunas) sudah berhasil, dan sewa aktif sudah berjalan.');
        }

        $validated = $request->validate([
            'skor' => ['required', 'integer', 'min:1', 'max:5'],
            'komentar' => ['nullable', 'string', 'max:1000'],
            'jenis_rating' => ['required', 'in:Kost,Penanganan Keluhan'],
            'keluhan_id' => [
                'required_if:jenis_rating,Penanganan Keluhan',
                'prohibited_if:jenis_rating,Kost',
                'exists:keluhans,id',
            ],
        ], [
            'skor.required' => 'Bintang penilaian (skor 1 - 5) wajib dipilih.',
            'skor.min' => 'Penilaian minimal 1 bintang.',
            'skor.max' => 'Penilaian maksimal 5 bintang.',
        ]);

        $keluhan = null;

        if ($validated['jenis_rating'] === 'Penanganan Keluhan') {
            $keluhan = Keluhan::where('user_id', Auth::id())
                ->where('kamar_id', $activeSewa->kamar_id)
                ->where('status', 'Selesai')
                ->findOrFail($validated['keluhan_id']);
        }

        $existingRatingQuery = Rating::where('user_id', Auth::id())
            ->where('jenis_rating', $validated['jenis_rating']);

        if ($validated['jenis_rating'] === 'Kost') {
            $existingRatingQuery->where('sewa_id', $activeSewa->id);
            $duplicateMessage = 'Anda sudah pernah memberi rating Kost untuk masa sewa aktif ini.';
        } else {
            $existingRatingQuery->where('keluhan_id', $keluhan->id);
            $duplicateMessage = 'Anda sudah pernah memberi rating untuk keluhan ini.';
        }

        if ($existingRatingQuery->exists()) {
            return redirect()->route('penghuni.rating.index')->with('info', $duplicateMessage);
        }

        $rating = Rating::create([
            'user_id' => Auth::id(),
            'kamar_id' => $activeSewa->kamar_id,
            'sewa_id' => $activeSewa->id,
            'keluhan_id' => $keluhan?->id,
            'jenis_rating' => $validated['jenis_rating'],
            'skor' => $validated['skor'],
            'komentar' => $validated['komentar'] ?? null,
            'status' => $validated['jenis_rating'] === 'Penanganan Keluhan'
                ? 'Disetujui'
                : 'Menunggu Validasi',
            'disetujui_pada' => $validated['jenis_rating'] === 'Penanganan Keluhan'
                ? now()
                : null,
        ]);

        RiwayatAktivitas::catat(
            Auth::id(),
            'Memberikan Rating',
            'Memberikan penilaian '.$validated['skor'].' bintang untuk '.$validated['jenis_rating'],
            'success'
        );

        return redirect()->route('penghuni.rating.index')
            ->with('success', 'Terima kasih atas ulasan dan penilaian Anda untuk Kost Putri Griya Ayu!');
    }
}
