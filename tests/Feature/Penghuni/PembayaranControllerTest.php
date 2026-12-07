<?php

namespace Tests\Feature\Penghuni;

use App\Models\Pembayaran;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PembayaranControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_dp_dibayar_is_rendered_in_list_and_detail_without_changing_payment_status(): void
    {
        $role = Role::firstOrCreate(
            ['slug' => 'penghuni'],
            ['name' => 'Penghuni', 'description' => 'Penghuni kost']
        );
        $permission = Permission::firstOrCreate(
            ['slug' => 'create-pembayaran'],
            ['name' => 'Upload Pembayaran', 'module' => 'Pembayaran', 'description' => 'Melihat pembayaran sendiri']
        );
        $role->permissions()->syncWithoutDetaching([$permission->id]);

        $user = User::factory()->create([
            'role_id' => $role->id,
            'status' => 'Aktif',
        ]);
        $pembayaran = Pembayaran::create([
            'kode_pembayaran' => 'PAY-DP-DISPLAY-TEST',
            'user_id' => $user->id,
            'jenis_pembayaran' => 'Booking Awal',
            'nominal' => 300000,
            'metode_pembayaran' => 'QRIS',
            'status' => 'DP Dibayar',
        ]);

        $this->actingAs($user)
            ->get(route('penghuni.pembayaran.index'))
            ->assertSeeText('DP Dibayar')
            ->assertDontSeeText('Menunggu Validasi');

        $this->actingAs($user)
            ->get(route('penghuni.pembayaran.show', $pembayaran->id))
            ->assertSeeText('DP Dibayar')
            ->assertDontSeeText('Menunggu Validasi');

        $pembayaran->refresh();
        $this->assertSame('DP Dibayar', $pembayaran->status);
    }
}
