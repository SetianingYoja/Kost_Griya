<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Kamar;
use App\Models\Keluhan;
use App\Models\Pembayaran;
use App\Models\Rating;
use App\Models\Sewa;
use App\Models\TipeKamar;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RatingPublicDisplayTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_display_approved_ratings_for_active_and_completed_bookings_without_owner_reply(): void
    {
        $kamar = $this->createKamar();
        $activeBookingRating = $this->createRatingForPublicDisplay($kamar, 'active-booking');
        $completedBookingRating = $this->createRatingForPublicDisplay($kamar, 'completed-booking', 'Selesai');

        $homeResponse = $this->get(route('home'));
        $reviewsResponse = $this->get(route('ulasan.index'));

        foreach ([$homeResponse, $reviewsResponse] as $response) {
            $response->assertSeeText($activeBookingRating->komentar);
            $response->assertSeeText($completedBookingRating->komentar);
        }
    }

    public function test_public_pages_display_approved_rating_with_dp_dibayar_payment(): void
    {
        $kamar = $this->createKamar();
        $dpRating = $this->createRatingForPublicDisplay(
            $kamar,
            'dp-payment',
            paymentStatus: 'DP Dibayar'
        );

        $homeResponse = $this->get(route('home'));
        $reviewsResponse = $this->get(route('ulasan.index'));

        foreach ([$homeResponse, $reviewsResponse] as $response) {
            $response->assertSeeText($dpRating->komentar);
        }
    }

    public function test_public_pages_hide_approved_complaint_ratings(): void
    {
        $kamar = $this->createKamar();
        $complaintRating = $this->createRatingForPublicDisplay(
            $kamar,
            'internal-complaint',
            ratingType: 'Penanganan Keluhan'
        );

        $homeResponse = $this->get(route('home'));
        $reviewsResponse = $this->get(route('ulasan.index'));

        foreach ([$homeResponse, $reviewsResponse] as $response) {
            $response->assertDontSeeText($complaintRating->komentar);
        }
    }

    public function test_public_pages_hide_ratings_without_approval_active_lease_or_lunas_payment(): void
    {
        $kamar = $this->createKamar();
        $unapprovedRating = $this->createRatingForPublicDisplay(
            $kamar,
            'unapproved',
            ratingStatus: 'Menunggu Validasi'
        );
        $inactiveLeaseRating = $this->createRatingForPublicDisplay(
            $kamar,
            'inactive-lease',
            sewaStatus: 'Selesai'
        );
        $unpaidRating = $this->createRatingForPublicDisplay(
            $kamar,
            'unpaid',
            paymentStatus: 'Menunggu Validasi'
        );

        $homeResponse = $this->get(route('home'));
        $reviewsResponse = $this->get(route('ulasan.index'));

        foreach ([$homeResponse, $reviewsResponse] as $response) {
            $response->assertDontSeeText($unapprovedRating->komentar);
            $response->assertDontSeeText($inactiveLeaseRating->komentar);
            $response->assertDontSeeText($unpaidRating->komentar);
        }
    }

    private function createKamar(): Kamar
    {
        $tipeKamar = TipeKamar::create([
            'nama_tipe' => 'Tipe Uji Rating',
            'slug' => 'tipe-uji-rating',
            'harga_bulanan' => 1000000,
        ]);

        return Kamar::create([
            'tipe_kamar_id' => $tipeKamar->id,
            'nomor_kamar' => 'Kamar Uji Rating',
            'lantai' => 1,
            'harga' => 1000000,
            'status' => 'Terisi',
        ]);
    }

    private function createRatingForPublicDisplay(
        Kamar $kamar,
        string $label,
        string $bookingStatus = 'Aktif',
        string $sewaStatus = 'Aktif',
        string $paymentStatus = 'Lunas',
        string $ratingStatus = 'Disetujui',
        string $ratingType = 'Kost',
    ): Rating {
        $user = User::factory()->create();

        $booking = Booking::create([
            'kode_booking' => 'BOOK-'.$label,
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'tanggal_mulai' => now()->toDateString(),
            'durasi_bulan' => 1,
            'total_harga' => 1000000,
            'status' => $bookingStatus,
        ]);

        $sewa = Sewa::create([
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'booking_id' => $booking->id,
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->addMonth()->toDateString(),
            'status' => $sewaStatus,
            'harga_per_bulan' => 1000000,
        ]);

        Pembayaran::create([
            'kode_pembayaran' => 'PAY-'.$label,
            'user_id' => $user->id,
            'booking_id' => $booking->id,
            'jenis_pembayaran' => 'Booking Awal',
            'nominal' => 1000000,
            'status' => $paymentStatus,
        ]);

        $keluhan = null;
        if ($ratingType === 'Penanganan Keluhan') {
            $keluhan = Keluhan::create([
                'kode_keluhan' => 'KLH-'.$label,
                'user_id' => $user->id,
                'kamar_id' => $kamar->id,
                'judul' => 'Keluhan uji rating '.$label,
                'isi' => 'Keluhan untuk menguji tampilan rating.',
                'status' => 'Selesai',
            ]);
        }

        return Rating::create([
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'sewa_id' => $sewa->id,
            'keluhan_id' => $keluhan?->id,
            'jenis_rating' => $ratingType,
            'skor' => 5,
            'komentar' => 'Public review '.$label,
            'status' => $ratingStatus,
            'balasan' => null,
        ]);
    }
}
