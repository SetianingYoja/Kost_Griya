<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Kamar extends Model
{
    use HasFactory;

    protected $table = 'kamar';

    protected $fillable = [
        'tipe_kamar_id',
        'nomor_kamar',
        'lantai',
        'harga',
        'fasilitas',
        'deskripsi',
        'foto',
        'status',
    ];

    protected $casts = [
        'harga' => 'decimal:2',
        'lantai' => 'integer',
    ];

    public function tipeKamar(): BelongsTo
    {
        return $this->belongsTo(TipeKamar::class, 'tipe_kamar_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function sewas(): HasMany
    {
        return $this->hasMany(Sewa::class);
    }

    public function currentSewa(): HasOne
    {
        return $this->hasOne(Sewa::class)->where('status', 'Aktif')->latestOfMany();
    }

    public function keluhans(): HasMany
    {
        return $this->hasMany(Keluhan::class);
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(Rating::class);
    }

    public function galleryImages(): HasMany
    {
        return $this->hasMany(KamarFoto::class)->orderBy('urutan')->orderBy('id');
    }

    public function coverImage(): HasOne
    {
        return $this->hasOne(KamarFoto::class)->where('is_cover', true)->orderBy('urutan')->orderBy('id');
    }

    public function scopeTersedia($query)
    {
        return $query->where('status', 'Tersedia');
    }

    public function scopeSedangDiproses($query)
    {
        return $query->where('status', 'Sedang Diproses');
    }

    /**
     * Memeriksa apakah kamar dapat dibooking (status 'Tersedia' dan tidak ada sewa aktif atau booking dalam proses).
     */
    public function isAvailableForBooking(): bool
    {
        // 1. Maintenance status stays as‑is.
        if ($this->status === 'Tidak tersedia') {
            return false;
        }

        // 2. If there is an active lease, the room is occupied.
        $hasActiveSewa = $this->sewas()->where('status', 'Aktif')->exists();
        if ($hasActiveSewa) {
            return false;
        }

        // 3. Blocking booking: in‑process and not linked to a finished lease.
        $hasBlockingBooking = $this->bookings()
            ->whereIn('status', ['Menunggu Pembayaran', 'Menunggu Validasi', 'Aktif'])
            ->whereDoesntHave('sewa', fn ($q) => $q->where('status', 'Selesai'))
            ->where(function ($q) {
                $q->whereNull('batas_pembayaran')
                    ->orWhere('batas_pembayaran', '>', Carbon::now());
            })
            ->exists();

        if ($hasBlockingBooking) {
            return false;
        }

        // 4. Room is effectively free – allow booking regardless of legacy raw status.
        return true;
    }

    /**
     * Mendapatkan status operasional riil dari kamar dengan mempertimbangkan sewa aktif dan booking dalam proses.
     */
    public function getEffectiveStatusAttribute(): string
    {
        // 1. Manual maintenance status stays as‑is.
        if ($this->status === 'Tidak tersedia') {
            return $this->status;
        }

        // 2. Active lease makes the room "Terisi".
        if ($this->sewas()->where('status', 'Aktif')->exists()) {
            return 'Terisi';
        }

        // 3. Booking still in process and not linked to a finished lease blocks the room.
        $hasBlockingBooking = $this->bookings()
            ->whereIn('status', ['Menunggu Pembayaran', 'Menunggu Validasi', 'Aktif'])
            ->whereDoesntHave('sewa', fn ($q) => $q->where('status', 'Selesai'))
            ->where(function ($q) {
                $q->whereNull('batas_pembayaran')
                    ->orWhere('batas_pembayaran', '>', Carbon::now());
            })
            ->exists();

        if ($hasBlockingBooking) {
            return 'Sedang Diproses';
        }

        // 4. No active lease and no blocking booking → free.
        return 'Tersedia';
    }

    /**
     * Nama kamar terformat agar rapi dan tidak menghasilkan duplikasi seperti "Kamar kamar 20".
     */
    public function getDisplayNameAttribute(): string
    {
        return preg_match('/^kamar\s+/i', $this->nomor_kamar)
            ? ucfirst($this->nomor_kamar)
            : 'Kamar '.$this->nomor_kamar;
    }

    /**
     * Mengembalikan status kamar ke 'Tersedia' hanya jika tidak ada sewa aktif,
     * tidak ada pembayaran yang sah/menunggu validasi, dan tidak ada booking aktif lainnya.
     */
    public function releaseIfAvailable(?int $excludeBookingId = null): bool
    {
        // 1. Manual maintenance status stays as‑is.
        if ($this->status === 'Tidak tersedia') {
            return false;
        }

        // 2. Active lease keeps the room as "Terisi".
        $hasActiveSewa = $this->sewas()->where('status', 'Aktif')->exists();
        if ($hasActiveSewa) {
            if ($this->status !== 'Terisi') {
                $this->status = 'Terisi';
                $this->save();
            }

            return false;
        }

        // 3. Blocking booking: in‑process and not linked to a finished lease.
        $hasBlockingBooking = $this->bookings()
            ->when($excludeBookingId, fn ($q) => $q->where('id', '!=', $excludeBookingId))
            ->whereIn('status', ['Menunggu Pembayaran', 'Menunggu Validasi', 'Aktif'])
            ->whereDoesntHave('sewa', fn ($q) => $q->where('status', 'Selesai'))
            ->where(function ($q) {
                $q->whereNull('batas_pembayaran')
                    ->orWhere('batas_pembayaran', '>', Carbon::now());
            })
            ->exists();

        if ($hasBlockingBooking) {
            if ($this->status !== 'Sedang Diproses') {
                $this->status = 'Sedang Diproses';
                $this->save();
            }

            return false;
        }

        // 4. No active lease and no blocking booking → free the room.
        if ($this->status !== 'Tersedia') {
            $this->status = 'Tersedia';
            $this->save();
        }

        return true;
    }

    public function getFotoUrlAttribute(): string
    {
        if ($this->foto && file_exists(public_path('storage/'.$this->foto))) {
            return asset('storage/'.$this->foto);
        }

        $cover = $this->coverImage()->first();
        if ($cover && $cover->foto_url) {
            return $cover->foto_url;
        }

        return asset('images/kamar-default.svg');
    }

    public function getGalleryFotoUrlsAttribute(): array
    {
        $images = $this->galleryImages()->get();

        if ($images->isEmpty()) {
            $primary = $this->foto ? ['foto' => $this->foto] : [];

            return $primary ? [asset('storage/'.$primary['foto'])] : [asset('images/kamar-default.svg')];
        }

        return $images
            ->map(fn ($item) => $item->foto_url ?: null)
            ->filter()
            ->values()
            ->all();
    }
}
