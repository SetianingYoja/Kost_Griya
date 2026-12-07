<?php

namespace Tests\Feature\Penghuni;

use App\Models\Pembayaran;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_dp_dibayar_payment_is_displayed_with_its_actual_status(): void
    {
        [$user, $pembayaran] = $this->createTenantPayment('DP Dibayar');

        $response = $this->actingAs($user)->get(route('penghuni.dashboard'));

        $response->assertSeeText($pembayaran->kode_pembayaran);
        $response->assertSee('<span class="badge bg-info text-dark">DP Dibayar</span>', false);
        $this->assertDatabaseHas('pembayarans', [
            'id' => $pembayaran->id,
            'status' => 'DP Dibayar',
        ]);
    }

    public function test_lunas_payment_remains_displayed_as_lunas(): void
    {
        [$user, $pembayaran] = $this->createTenantPayment('Lunas');

        $response = $this->actingAs($user)->get(route('penghuni.dashboard'));

        $response->assertSeeText($pembayaran->kode_pembayaran);
        $response->assertSee('<span class="badge bg-success">Lunas</span>', false);
        $this->assertDatabaseHas('pembayarans', [
            'id' => $pembayaran->id,
            'status' => 'Lunas',
        ]);
    }

    public function test_pending_validation_payment_is_displayed_with_its_actual_status(): void
    {
        [$user, $pembayaran] = $this->createTenantPayment('Menunggu Validasi');

        $response = $this->actingAs($user)->get(route('penghuni.dashboard'));

        $response->assertSeeText($pembayaran->kode_pembayaran);
        $response->assertSee('<span class="badge bg-warning text-dark">Menunggu Validasi</span>', false);
        $this->assertDatabaseHas('pembayarans', [
            'id' => $pembayaran->id,
            'status' => 'Menunggu Validasi',
        ]);
    }

    /**
     * @return array{0: User, 1: Pembayaran}
     */
    private function createTenantPayment(string $status): array
    {
        $role = Role::firstOrCreate(
            ['slug' => 'penghuni'],
            ['name' => 'Penghuni', 'description' => 'Penghuni kost']
        );
        $user = User::factory()->create([
            'role_id' => $role->id,
            'status' => 'Aktif',
        ]);
        $pembayaran = Pembayaran::create([
            'kode_pembayaran' => 'PAY-DASHBOARD-'.$status,
            'user_id' => $user->id,
            'jenis_pembayaran' => 'Booking Awal',
            'nominal' => 300000,
            'metode_pembayaran' => 'QRIS',
            'status' => $status,
        ]);

        return [$user, $pembayaran];
    }
}
