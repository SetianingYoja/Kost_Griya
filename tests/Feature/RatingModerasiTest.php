<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Rating;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RatingModerasiTest extends TestCase
{
    use RefreshDatabase;

    private User $pemilik;

    private User $penghuni;

    protected function setUp(): void
    {
        parent::setUp();

        $rolePengelola = Role::firstOrCreate(
            ['slug' => 'pengelola'],
            ['name' => 'Pengelola', 'description' => 'Pengelola operasional kost']
        );

        $rolePenghuni = Role::firstOrCreate(
            ['slug' => 'penghuni'],
            ['name' => 'Penghuni', 'description' => 'Tenant']
        );

        $perm = Permission::firstOrCreate(
            ['slug' => 'manage-rating'],
            ['name' => 'manage-rating', 'module' => 'General', 'description' => 'manage-rating']
        );
        $rolePengelola->permissions()->syncWithoutDetaching([$perm->id]);

        $this->pemilik = User::factory()->create([
            'role_id' => $rolePengelola->id,
            'status' => 'Aktif',
        ]);

        $this->penghuni = User::factory()->create([
            'role_id' => $rolePenghuni->id,
            'status' => 'Aktif',
        ]);
    }

    public function test_pemilik_can_access_rating_index(): void
    {
        $response = $this->actingAs($this->pemilik)->get(route('pengelola.rating.index'));
        $response->assertStatus(200);
        $response->assertSee('Rating & Ulasan Kepuasan Penghuni');
        $response->assertSee('Menunggu Validasi');
        $response->assertSee('/pengelola/rating/${id}/balas', false);
        $response->assertSee('/pengelola/rating/${id}/approve', false);
        $response->assertSee('/pengelola/rating/${id}/reject', false);
        $response->assertDontSee('/pemilik/rating/', false);
    }

    public function test_complaint_ratings_are_visible_for_internal_evaluation_but_excluded_from_validation_queue(): void
    {
        $pendingComplaintRating = Rating::create([
            'user_id' => $this->penghuni->id,
            'jenis_rating' => 'Penanganan Keluhan',
            'skor' => 4,
            'komentar' => 'Keluhan lama menunggu',
            'status' => 'Menunggu Validasi',
        ]);
        $approvedComplaintRating = Rating::create([
            'user_id' => $this->penghuni->id,
            'jenis_rating' => 'Penanganan Keluhan',
            'skor' => 5,
            'komentar' => 'Evaluasi penanganan keluhan',
            'status' => 'Disetujui',
        ]);

        $pendingResponse = $this->actingAs($this->pemilik)->get(route('pengelola.rating.index', [
            'status' => 'Menunggu Validasi',
        ]));
        $pendingResponse->assertDontSeeText($pendingComplaintRating->komentar);

        $allRatingsResponse = $this->actingAs($this->pemilik)->get(route('pengelola.rating.index'));
        $allRatingsResponse->assertSeeText($approvedComplaintRating->komentar);
        $allRatingsResponse->assertSeeText('Disetujui (Internal)');
        $allRatingsResponse->assertSeeText('Tidak ditampilkan di publik');
        $allRatingsResponse->assertDontSee('name="rating_ids[]" value="'.$approvedComplaintRating->id.'"', false);
        $allRatingsResponse->assertDontSee("submitSingleAction('approve', {$approvedComplaintRating->id}", false);

        $this->actingAs($this->pemilik)->post(route('pengelola.rating.approve-all'));

        $this->assertSame('Menunggu Validasi', $pendingComplaintRating->fresh()->status);
    }

    public function test_complaint_ratings_cannot_be_approved_rejected_or_bulk_moderated(): void
    {
        $rating = Rating::create([
            'user_id' => $this->penghuni->id,
            'jenis_rating' => 'Penanganan Keluhan',
            'skor' => 4,
            'komentar' => 'Evaluasi internal',
            'status' => 'Disetujui',
        ]);

        $this->actingAs($this->pemilik)
            ->patch(route('pengelola.rating.approve', $rating->id))
            ->assertNotFound();
        $this->actingAs($this->pemilik)
            ->patch(route('pengelola.rating.reject', $rating->id))
            ->assertNotFound();
        $this->actingAs($this->pemilik)
            ->post(route('pengelola.rating.bulk'), [
                'action' => 'reject',
                'rating_ids' => [$rating->id],
            ])
            ->assertSessionHasErrors('rating_ids');

        $this->assertSame('Disetujui', $rating->fresh()->status);
    }

    public function test_reply_does_not_change_complaint_rating_moderation_status(): void
    {
        $rating = Rating::create([
            'user_id' => $this->penghuni->id,
            'jenis_rating' => 'Penanganan Keluhan',
            'skor' => 4,
            'komentar' => 'Evaluasi internal',
            'status' => 'Menunggu Validasi',
        ]);

        $response = $this->actingAs($this->pemilik)->post(route('pengelola.rating.balas', $rating->id), [
            'balasan' => 'Tanggapan dicatat untuk evaluasi.',
            'setujui_sekaligus' => 1,
        ]);

        $response->assertRedirect();
        $this->assertSame('Menunggu Validasi', $rating->fresh()->status);
        $this->assertSame('Tanggapan dicatat untuk evaluasi.', $rating->fresh()->balasan);
    }

    public function test_pemilik_can_approve_rating(): void
    {
        $rating = Rating::create([
            'user_id' => $this->penghuni->id,
            'jenis_rating' => 'Kost',
            'skor' => 5,
            'komentar' => 'Kost bersih dan nyaman',
            'status' => 'Menunggu Validasi',
        ]);

        $response = $this->actingAs($this->pemilik)->patch(route('pengelola.rating.approve', $rating->id));
        $response->assertRedirect();

        $rating->refresh();
        $this->assertSame('Disetujui', $rating->status);
        $this->assertNotNull($rating->disetujui_pada);
    }

    public function test_pemilik_can_reject_rating(): void
    {
        $rating = Rating::create([
            'user_id' => $this->penghuni->id,
            'jenis_rating' => 'Kost',
            'skor' => 1,
            'komentar' => 'Spam ulasan',
            'status' => 'Menunggu Validasi',
        ]);

        $response = $this->actingAs($this->pemilik)->patch(route('pengelola.rating.reject', $rating->id));
        $response->assertRedirect();

        $rating->refresh();
        $this->assertSame('Ditolak', $rating->status);
    }

    public function test_pemilik_can_reply_to_rating(): void
    {
        $rating = Rating::create([
            'user_id' => $this->penghuni->id,
            'jenis_rating' => 'Kost',
            'skor' => 5,
            'komentar' => 'Layanan ramah',
            'status' => 'Menunggu Validasi',
        ]);

        $response = $this->actingAs($this->pemilik)->post(route('pengelola.rating.balas', $rating->id), [
            'balasan' => 'Terima kasih banyak atas kunjungannya!',
            'setujui_sekaligus' => 1,
        ]);
        $response->assertRedirect();

        $rating->refresh();
        $this->assertSame('Terima kasih banyak atas kunjungannya!', $rating->balasan);
        $this->assertSame('Disetujui', $rating->status);
        $this->assertNotNull($rating->dibalas_pada);
    }

    public function test_legacy_post_to_pemilik_rating_balas_is_redirected_to_pengelola(): void
    {
        $rating = Rating::create([
            'user_id' => $this->penghuni->id,
            'jenis_rating' => 'Kost',
            'skor' => 5,
            'komentar' => 'Layanan ramah',
            'status' => 'Menunggu Validasi',
        ]);

        $response = $this->actingAs($this->pemilik)->post('/pemilik/rating/'.$rating->id.'/balas', [
            'balasan' => 'Terima kasih!',
            'setujui_sekaligus' => 1,
        ]);
        $response->assertStatus(307);
        $response->assertRedirect('/pengelola/rating/'.$rating->id.'/balas');
    }

    public function test_pemilik_can_bulk_approve_ratings(): void
    {
        $rating1 = Rating::create([
            'user_id' => $this->penghuni->id,
            'jenis_rating' => 'Kost',
            'skor' => 4,
            'komentar' => 'Bagus 1',
            'status' => 'Menunggu Validasi',
        ]);

        $rating2 = Rating::create([
            'user_id' => $this->penghuni->id,
            'jenis_rating' => 'Kost',
            'skor' => 5,
            'komentar' => 'Bagus 2',
            'status' => 'Menunggu Validasi',
        ]);

        $response = $this->actingAs($this->pemilik)->post(route('pengelola.rating.bulk'), [
            'action' => 'approve',
            'rating_ids' => [$rating1->id, $rating2->id],
        ]);
        $response->assertRedirect();

        $this->assertSame('Disetujui', $rating1->fresh()->status);
        $this->assertSame('Disetujui', $rating2->fresh()->status);
    }

    public function test_pemilik_can_approve_all_pending_ratings(): void
    {
        Rating::create([
            'user_id' => $this->penghuni->id,
            'jenis_rating' => 'Kost',
            'skor' => 4,
            'komentar' => 'Ulasan 1',
            'status' => 'Menunggu Validasi',
        ]);

        Rating::create([
            'user_id' => $this->penghuni->id,
            'jenis_rating' => 'Kost',
            'skor' => 5,
            'komentar' => 'Ulasan 2',
            'status' => 'Menunggu Validasi',
        ]);

        $response = $this->actingAs($this->pemilik)->post(route('pengelola.rating.approve-all'));
        $response->assertRedirect();

        $this->assertSame(0, Rating::where('status', 'Menunggu Validasi')->count());
        $this->assertSame(2, Rating::where('status', 'Disetujui')->count());
    }
}
