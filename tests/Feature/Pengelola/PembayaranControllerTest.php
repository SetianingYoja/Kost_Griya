<?php

namespace Tests\Feature\Pengelola;

use App\Models\Kamar;
use App\Models\Pembayaran;
use App\Models\Role;
use App\Models\Tagihan;
use App\Models\TipeKamar;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PembayaranControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_qris_payment_cannot_be_approved_manually(): void
    {
        $admin = $this->createSuperAdmin();
        $user = User::factory()->create();
        $pembayaran = Pembayaran::create([
            'kode_pembayaran' => 'PAY-QRIS-APPROVE-TEST',
            'user_id' => $user->id,
            'jenis_pembayaran' => 'Tagihan Bulanan',
            'nominal' => 350000,
            'metode_pembayaran' => 'QRIS',
            'midtrans_transaction_id' => 'trx-qris-approve-test',
            'status' => 'DP Dibayar',
        ]);

        $response = $this->actingAs($admin)
            ->from(route('pengelola.pembayaran.show', $pembayaran->id))
            ->patch(route('pengelola.pembayaran.approve', $pembayaran->id));

        $response->assertRedirect(route('pengelola.pembayaran.show', $pembayaran->id));
        $response->assertSessionHas('error', 'Pembayaran QRIS Midtrans dikonfirmasi otomatis dan tidak dapat divalidasi secara manual.');
        $this->assertDatabaseHas('pembayarans', [
            'id' => $pembayaran->id,
            'status' => 'DP Dibayar',
        ]);
    }

    public function test_qris_payment_cannot_be_rejected_manually(): void
    {
        $admin = $this->createSuperAdmin();
        $user = User::factory()->create();
        $pembayaran = Pembayaran::create([
            'kode_pembayaran' => 'PAY-QRIS-REJECT-TEST',
            'user_id' => $user->id,
            'jenis_pembayaran' => 'Tagihan Bulanan',
            'nominal' => 350000,
            'metode_pembayaran' => 'QRIS',
            'midtrans_transaction_id' => 'trx-qris-reject-test',
            'status' => 'Menunggu Validasi',
        ]);

        $response = $this->actingAs($admin)
            ->from(route('pengelola.pembayaran.show', $pembayaran->id))
            ->patch(route('pengelola.pembayaran.reject', $pembayaran->id));

        $response->assertRedirect(route('pengelola.pembayaran.show', $pembayaran->id));
        $response->assertSessionHas('error', 'Pembayaran QRIS Midtrans dikonfirmasi otomatis dan tidak dapat ditolak secara manual.');
        $this->assertDatabaseHas('pembayarans', [
            'id' => $pembayaran->id,
            'status' => 'Menunggu Validasi',
        ]);
    }

    public function test_bank_transfer_can_still_be_approved_manually(): void
    {
        $admin = $this->createSuperAdmin();
        $user = User::factory()->create();
        $tipeKamar = TipeKamar::firstOrCreate(
            ['slug' => 'transfer-test'],
            ['nama_tipe' => 'Transfer Test', 'harga_bulanan' => 500000]
        );
        $kamar = Kamar::create([
            'tipe_kamar_id' => $tipeKamar->id,
            'nomor_kamar' => 'TR-'.uniqid(),
            'lantai' => 1,
            'harga' => 500000,
            'status' => 'Terisi',
            'fasilitas' => 'AC',
            'deskripsi' => 'Kamar untuk pengujian transfer.',
        ]);
        $tagihan = Tagihan::create([
            'nomor_tagihan' => 'INV-TRANSFER-TEST',
            'user_id' => $user->id,
            'kamar_id' => $kamar->id,
            'periode' => 'November 2026',
            'bulan_ke' => 1,
            'nominal' => 500000,
            'potongan_dp' => 0,
            'total_bayar' => 500000,
            'tanggal_jatuh_tempo' => now()->toDateString(),
            'status' => 'Menunggu Validasi',
        ]);
        $pembayaran = Pembayaran::create([
            'kode_pembayaran' => 'PAY-TRANSFER-TEST',
            'user_id' => $user->id,
            'tagihan_id' => $tagihan->id,
            'jenis_pembayaran' => 'Tagihan Bulanan',
            'nominal' => 500000,
            'metode_pembayaran' => 'Transfer Bank',
            'status' => 'Menunggu Validasi',
        ]);

        $response = $this->actingAs($admin)
            ->from(route('pengelola.pembayaran.show', $pembayaran->id))
            ->patch(route('pengelola.pembayaran.approve', $pembayaran->id));

        $response->assertRedirect(route('pengelola.pembayaran.show', $pembayaran->id));
        $this->assertDatabaseHas('pembayarans', [
            'id' => $pembayaran->id,
            'status' => 'Lunas',
        ]);
        $this->assertDatabaseHas('tagihans', [
            'id' => $tagihan->id,
            'status' => 'Lunas',
        ]);
    }

    public function test_qris_payment_details_do_not_show_manual_validation_actions(): void
    {
        $admin = $this->createSuperAdmin();
        $user = User::factory()->create();
        $pembayaran = Pembayaran::create([
            'kode_pembayaran' => 'PAY-QRIS-DETAIL-TEST',
            'user_id' => $user->id,
            'jenis_pembayaran' => 'Tagihan Bulanan',
            'nominal' => 350000,
            'metode_pembayaran' => 'QRIS',
            'midtrans_transaction_id' => 'trx-qris-detail-test',
            'status' => 'Menunggu Validasi',
        ]);

        $this->actingAs($admin)
            ->get(route('pengelola.pembayaran.show', $pembayaran->id))
            ->assertOk()
            ->assertSeeText('dikonfirmasi otomatis melalui webhook')
            ->assertDontSeeText('Validasi Sebagai LUNAS');
    }

    private function createSuperAdmin(): User
    {
        $role = Role::firstOrCreate(
            ['slug' => 'super-admin'],
            ['name' => 'Super Admin', 'description' => 'Full access']
        );

        return User::factory()->create([
            'role_id' => $role->id,
            'status' => 'Aktif',
        ]);
    }
}
