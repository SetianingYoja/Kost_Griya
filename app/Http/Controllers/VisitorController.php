<?php

namespace App\Http\Controllers;

use App\Models\Kamar;
use App\Models\KostInfo;
use App\Models\Rating;
use App\Models\TipeKamar;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class VisitorController extends Controller
{
    public function home()
    {
        $kostInfo = KostInfo::first();
        $tipeKamars = TipeKamar::withCount('kamars')->get();
        $kamarUnggulan = Kamar::with('tipeKamar')->latest()->take(6)->get();
        // Count rooms whose effective status is 'Tersedia', ignoring manual maintenance.
        $totalTersedia = Kamar::where('status', '!=', 'Tidak tersedia')
            ->get()
            ->filter(fn ($k) => $k->effective_status === 'Tersedia')
            ->count();
        $totalKamar = Kamar::count();

        $recentRatings = Rating::with(['user', 'kamar'])
            ->validForDisplay()
            ->where('jenis_rating', 'Kost')
            ->latest()
            ->take(4)
            ->get();

        $avgRating = Rating::validForDisplay()->where('jenis_rating', 'Kost')->avg('skor') ?? 0;
        $totalReviews = Rating::validForDisplay()->where('jenis_rating', 'Kost')->count();

        return view('visitor.home', compact(
            'kostInfo',
            'tipeKamars',
            'kamarUnggulan',
            'totalTersedia',
            'totalKamar',
            'recentRatings',
            'avgRating',
            'totalReviews'
        ));
    }

    public function kamarIndex(Request $request)
    {
        $query = Kamar::with('tipeKamar');

        // Filter tipe
        if ($request->filled('tipe')) {
            $query->where('tipe_kamar_id', $request->tipe);
        }

        // Filter lantai
        if ($request->filled('lantai')) {
            $query->where('lantai', $request->lantai);
        }

        // Search nomor kamar / fasilitas
        if ($request->filled('q')) {
            $search = $request->q;
            $query->where(function ($q) use ($search) {
                $q->where('nomor_kamar', 'like', "%{$search}%")
                    ->orWhere('fasilitas', 'like', "%{$search}%")
                    ->orWhere('deskripsi', 'like', "%{$search}%");
            });
        }

        $isDurationFilterActive = $request->filled('start_date') && $request->filled('duration');

        // Filter status statis hanya digunakan jika filter tanggal TIDAK diisi
        if ($request->filled('status') && ! $isDurationFilterActive) {
            // status filter handled later using effective_status
            // $query->where('status', $request->status);

        }

        // Filter by availability period
        if ($isDurationFilterActive) {
            $start = Carbon::parse($request->start_date)->startOfDay();
            $duration = (int) $request->duration;
            $end = (clone $start)->addMonths($duration)->endOfDay();

            if ($start->gt($end)) {
                return back()->withErrors(['duration' => 'Durasi harus lebih dari 0 dan tanggal selesai harus setelah tanggal mulai.']);
            }

            // Exclude rooms that are physically unavailable
            $query->where('status', '!=', 'Tidak tersedia');

            // Exclude rooms with active leases overlapping the period
            $query->whereDoesntHave('sewas', function ($q) use ($start, $end) {
                $q->where('status', 'Aktif')
                    ->where('tanggal_mulai', '<=', $end)
                    ->where('tanggal_selesai', '>=', $start);
            });

            // Exclude rooms with bookings that occupy the period
            $query->whereDoesntHave('bookings', function ($q) use ($start, $end) {
                $q->whereDoesntHave('sewa')
                    ->where(function ($statusQuery) {
                        $statusQuery->whereIn('status', ['Menunggu Validasi', 'Disetujui', 'Aktif'])
                            ->orWhere(function ($pendingQuery) {
                                $pendingQuery->where('status', 'Menunggu Pembayaran')
                                    ->where(function ($bpQuery) {
                                        $bpQuery->whereNull('batas_pembayaran')
                                            ->orWhere('batas_pembayaran', '>', Carbon::now());
                                    });
                            });
                    })
                    ->where(function ($sub) use ($start, $end) {
                        $sub->where('tanggal_mulai', '<=', $end);
                        if (DB::connection()->getDriverName() === 'sqlite') {
                            $sub->whereRaw("date(tanggal_mulai, '+' || durasi_bulan || ' month') >= ?", [$start->toDateString()]);
                        } else {
                            $sub->whereRaw('DATE_ADD(tanggal_mulai, INTERVAL durasi_bulan MONTH) >= ?', [$start]);
                        }
                    });
            });
        }

        // Get collection
        $allKamar = $query->get();

        // Apply static status filter using effective_status if provided
        if ($request->filled('status') && ! $isDurationFilterActive) {
            $allKamar = $allKamar->filter(fn ($k) => $k->effective_status === $request->status);
        }

        // If a duration filter is active, we only want rooms whose effective status is Tersedia
        if ($isDurationFilterActive) {
            $allKamar = $allKamar->filter(fn ($k) => $k->effective_status === 'Tersedia');
        }

        // Manual pagination of the filtered collection
        $perPage = 9;
        $page = LengthAwarePaginator::resolveCurrentPage();
        $pagedItems = $allKamar->slice(($page - 1) * $perPage, $perPage)->values();
        $kamars = new LengthAwarePaginator(
            $pagedItems,
            $allKamar->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );

        $tipeKamars = TipeKamar::all();

        return view('visitor.kamar.index', compact('kamars', 'tipeKamars'));
    }

    public function kamarDetail(Request $request, $id)
    {
        $kamar = Kamar::with('tipeKamar')->findOrFail($id);
        $kostInfo = KostInfo::first();
        // Fetch three other rooms that are effectively available.
        $kamarLain = Kamar::with('tipeKamar')
            ->where('id', '!=', $id)
            ->get()
            ->filter(fn ($k) => $k->effective_status === 'Tersedia')
            ->take(3)
            ->values();

        $kamarRatings = Rating::with('user')
            ->validForDisplay()
            ->where('kamar_id', $kamar->id)
            ->where('jenis_rating', 'Kost')
            ->latest()
            ->get();

        $avgKamarRating = $kamarRatings->avg('skor') ?? 0;
        $totalKamarReviews = $kamarRatings->count();

        // Determine booking availability based on query parameters
        $startDate = $request->query('start_date');
        $duration = $request->query('duration');
        $hasDate = $startDate && $duration;

        $canBook = ! $hasDate && $kamar->effective_status === 'Tersedia';

        if ($hasDate && $kamar->effective_status !== 'Tidak tersedia') {
            $start = Carbon::parse($startDate)->startOfDay();
            $end = (clone $start)->addMonths((int) $duration)->endOfDay();

            $leaseOverlap = $kamar->sewas()
                ->where('status', 'Aktif')
                ->where('tanggal_mulai', '<=', $end)
                ->where('tanggal_selesai', '>=', $start)
                ->exists();

            $bookingOverlap = $kamar->bookings()
                ->whereIn('status', ['Menunggu Pembayaran', 'Menunggu Validasi', 'Aktif'])
                ->where(function ($q) {
                    $q->whereNull('batas_pembayaran')
                        ->orWhere('batas_pembayaran', '>', Carbon::now());
                })
                ->where(function ($q) use ($start, $end) {
                    $q->where('tanggal_mulai', '<=', $end);
                    if (DB::connection()->getDriverName() === 'sqlite') {
                        $q->whereRaw("date(tanggal_mulai, '+' || durasi_bulan || ' month') >= ?", [$start->toDateString()]);
                    } else {
                        $q->whereRaw('DATE_ADD(tanggal_mulai, INTERVAL durasi_bulan MONTH) >= ?', [$start]);
                    }
                })
                ->exists();

            $canBook = ! ($leaseOverlap || $bookingOverlap);
        }

        return view('visitor.kamar.detail', compact(
            'kamar', 'kostInfo', 'kamarLain', 'kamarRatings', 'avgKamarRating', 'totalKamarReviews', 'canBook', 'startDate', 'duration', 'hasDate'
        ));
    }

    public function ulasanIndex(Request $request)
    {
        $kostInfo = KostInfo::first();

        $baseQuery = Rating::with(['user', 'kamar'])
            ->validForDisplay()
            ->where('jenis_rating', 'Kost');

        $totalReviews = (clone $baseQuery)->count();
        $avgRating = (clone $baseQuery)->avg('skor') ?? 0;

        $starCounts = [
            5 => (clone $baseQuery)->where('skor', 5)->count(),
            4 => (clone $baseQuery)->where('skor', 4)->count(),
            3 => (clone $baseQuery)->where('skor', 3)->count(),
            2 => (clone $baseQuery)->where('skor', 2)->count(),
            1 => (clone $baseQuery)->where('skor', 1)->count(),
        ];

        $filterRating = $request->query('rating');
        if ($filterRating && in_array((int) $filterRating, [1, 2, 3, 4, 5], true)) {
            $baseQuery->where('skor', (int) $filterRating);
        }

        $ratings = $baseQuery->latest()->paginate(12);

        return view('visitor.ulasan.index', compact(
            'kostInfo',
            'ratings',
            'totalReviews',
            'avgRating',
            'starCounts',
            'filterRating'
        ));
    }

    public function tentang()
    {
        $kostInfo = KostInfo::first();
        $tipeKamars = TipeKamar::all();

        return view('visitor.tentang', compact('kostInfo', 'tipeKamars'));
    }
}
