<?php

namespace App\Http\Controllers\Pengelola;

use App\Http\Controllers\Controller;
use App\Models\Kamar;
use App\Models\KamarFoto;
use App\Models\TipeKamar;
use App\Services\KamarCleanupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class KamarController extends Controller
{
    public function index(Request $request)
    {
        $query = Kamar::with('tipeKamar');

        if ($request->filled('tipe')) {
            $query->where('tipe_kamar_id', $request->tipe);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('q')) {
            $search = $request->q;
            $query->where(function ($q) use ($search) {
                $q->where('nomor_kamar', 'like', "%{$search}%")
                    ->orWhere('fasilitas', 'like', "%{$search}%");
            });
        }

        $kamars = $query->latest()->paginate(10)->withQueryString();
        $tipeKamars = TipeKamar::all();

        return view('pengelola.kamar.index', compact('kamars', 'tipeKamars'));
    }

    public function create()
    {
        $tipeKamars = TipeKamar::all();

        return view('pengelola.kamar.create', compact('tipeKamars'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nomor_kamar' => ['required', 'string', 'max:50', 'unique:kamar,nomor_kamar'],
            'tipe_kamar_id' => ['required', 'exists:tipe_kamar,id'],
            'lantai' => ['required', 'integer', 'min:1', 'max:10'],
            'status' => ['required', 'in:Tersedia,Sedang Diproses,Terisi,Tidak tersedia'],
            'fasilitas' => ['nullable', 'string'],
            'deskripsi' => ['nullable', 'string'],
            'foto' => ['nullable', 'image', 'mimes:jpeg,png,jpg', 'max:3072'],
            'fotos.*' => ['nullable', 'image', 'mimes:jpeg,png,jpg', 'max:3072'],
        ], [
            'nomor_kamar.unique' => 'Nomor kamar tersebut sudah terdaftar.',
            'tipe_kamar_id.required' => 'Tipe kamar wajib dipilih.',
        ]);

        $tipeKamar = TipeKamar::findOrFail($validated['tipe_kamar_id']);

        $path = null;
        if ($request->hasFile('foto')) {
            $path = $request->file('foto')->store('kamar', 'public');
        }

        $kamar = Kamar::create([
            'nomor_kamar' => $validated['nomor_kamar'],
            'tipe_kamar_id' => $validated['tipe_kamar_id'],
            'lantai' => $validated['lantai'],
            'harga' => $tipeKamar->harga_bulanan,
            'status' => $validated['status'],
            'fasilitas' => $validated['fasilitas'],
            'deskripsi' => $validated['deskripsi'],
            'foto' => $path,
        ]);

        $galleryFiles = $request->file('fotos', []);
        foreach ($galleryFiles as $index => $galleryFile) {
            if ($galleryFile && $galleryFile->isValid()) {
                $galleryPath = $galleryFile->store('kamar', 'public');
                $kamar->galleryImages()->create([
                    'foto' => $galleryPath,
                    'is_cover' => $index === 0 && ! $path,
                    'urutan' => $index,
                ]);
            }
        }

        if ($path) {
            $kamar->galleryImages()->where('foto', $path)->firstOrCreate([
                'foto' => $path,
                'is_cover' => true,
                'urutan' => 0,
            ]);
        }

        return redirect()->route('pengelola.kamar.index')
            ->with('success', 'Data kamar '.$validated['nomor_kamar'].' berhasil ditambahkan.');
    }

    public function show($id)
    {
        $kamar = Kamar::with(['tipeKamar', 'sewas.user', 'bookings.user', 'keluhans'])->findOrFail($id);

        return view('pengelola.kamar.show', compact('kamar'));
    }

    public function edit($id)
    {
        $kamar = Kamar::with('galleryImages')->findOrFail($id);
        $tipeKamars = TipeKamar::all();

        return view('pengelola.kamar.edit', compact('kamar', 'tipeKamars'));
    }

    public function update(Request $request, $id)
    {
        $kamar = Kamar::findOrFail($id);

        $validated = $request->validate([
            'nomor_kamar' => ['required', 'string', 'max:50', 'unique:kamar,nomor_kamar,'.$kamar->id],
            'tipe_kamar_id' => ['required', 'exists:tipe_kamar,id'],
            'lantai' => ['required', 'integer', 'min:1', 'max:10'],
            'harga' => ['required', 'numeric', 'min:0'],
            'status' => ['required', 'in:Tersedia,Sedang Diproses,Terisi,Tidak tersedia'],
            'fasilitas' => ['nullable', 'string'],
            'deskripsi' => ['nullable', 'string'],
            'foto' => ['nullable', 'image', 'mimes:jpeg,png,jpg', 'max:3072'],
            'fotos' => ['nullable', 'array'],
            'fotos.*' => ['nullable', 'image', 'mimes:jpeg,png,jpg', 'max:3072'],
            'hapus_fotos' => ['nullable', 'array'],
            'hapus_fotos.*' => [
                'integer',
                'distinct',
                'exists:kamar_fotos,id,kamar_id,'.$kamar->id,
            ],
        ]);

        if ($validated['status'] === 'Tersedia' && $kamar->sewas()->where('status', 'Aktif')->exists()) {
            return back()->withInput()->with('error', 'Status kamar tidak dapat diubah menjadi Tersedia karena kamar masih memiliki sewa aktif.');
        }

        $newGalleryPaths = [];

        try {
            $deletedGalleryPaths = DB::transaction(function () use ($request, $validated, $kamar, &$newGalleryPaths) {
                if ($request->hasFile('foto')) {
                    $path = $request->file('foto')->store('kamar', 'public');
                    $kamar->foto = $path;
                }

                $kamar->nomor_kamar = $validated['nomor_kamar'];
                $kamar->tipe_kamar_id = $validated['tipe_kamar_id'];
                $kamar->lantai = $validated['lantai'];
                $kamar->harga = $validated['harga'];
                $kamar->status = $validated['status'];
                $kamar->fasilitas = $validated['fasilitas'];
                $kamar->deskripsi = $validated['deskripsi'];
                $kamar->save();

                $deletedGalleryPaths = [];
                $deletedGalleryIds = $validated['hapus_fotos'] ?? [];

                if (! empty($deletedGalleryIds)) {
                    $galleryImagesToDelete = $kamar->galleryImages()
                        ->whereIn('id', $deletedGalleryIds)
                        ->get();

                    $deletedGalleryPaths = $galleryImagesToDelete
                        ->pluck('foto')
                        ->unique()
                        ->values()
                        ->all();

                    $kamar->galleryImages()
                        ->whereIn('id', $deletedGalleryIds)
                        ->delete();
                }

                $nextOrder = ($kamar->galleryImages()->max('urutan') ?? -1) + 1;

                foreach ($validated['fotos'] ?? [] as $galleryFile) {
                    $galleryPath = $galleryFile->store('kamar', 'public');

                    if (! $galleryPath) {
                        throw new \RuntimeException('Gagal menyimpan foto galeri kamar.');
                    }

                    $newGalleryPaths[] = $galleryPath;

                    $kamar->galleryImages()->create([
                        'foto' => $galleryPath,
                        'is_cover' => false,
                        'urutan' => $nextOrder++,
                    ]);
                }

                return $deletedGalleryPaths;
            });
        } catch (\Throwable $exception) {
            if (! empty($newGalleryPaths) && ! Storage::disk('public')->delete($newGalleryPaths)) {
                Log::warning('Gagal membersihkan foto galeri baru setelah pembaruan kamar dibatalkan.', [
                    'kamar_id' => $kamar->id,
                    'files' => $newGalleryPaths,
                ]);
            }

            throw $exception;
        }

        foreach ($deletedGalleryPaths as $deletedGalleryPath) {
            $isStillReferenced = KamarFoto::where('foto', $deletedGalleryPath)->exists()
                || Kamar::where('foto', $deletedGalleryPath)->exists();

            if (! $isStillReferenced && Storage::disk('public')->exists($deletedGalleryPath)
                && ! Storage::disk('public')->delete($deletedGalleryPath)) {
                throw new \RuntimeException('Gagal menghapus file foto galeri kamar.');
            }
        }

        return redirect()->route('pengelola.kamar.index')
            ->with('success', 'Data kamar '.$kamar->nomor_kamar.' berhasil diperbarui.');
    }

    public function previewDestroy($id, KamarCleanupService $cleanupService)
    {
        $kamar = Kamar::with('tipeKamar')->findOrFail($id);
        $preview = $cleanupService->preview($kamar);

        return response()->json($preview);
    }

    public function destroy($id, KamarCleanupService $cleanupService)
    {
        $kamar = Kamar::findOrFail($id);
        $actor = Auth::user();

        $result = $cleanupService->destroyWithRelated($kamar, $actor);

        $counts = $result['counts'];
        $detailMsg = sprintf(
            'Kamar %s beserta seluruh data terkait berhasil dibersihkan (%d booking, %d sewa, %d tagihan, %d perpanjangan, %d pembayaran, %d keluhan, %d rating, %d foto). Akun penghuni dihapus: %d.',
            $result['nomor_kamar'],
            $counts['bookings'],
            $counts['sewas'],
            $counts['tagihans'],
            $counts['perpanjangans'],
            $counts['pembayarans'],
            $counts['keluhans'],
            $counts['ratings'],
            $counts['fotos'],
            $counts['users_deleted']
        );

        return redirect()->route('pengelola.kamar.index')
            ->with('success', $detailMsg);
    }
}
