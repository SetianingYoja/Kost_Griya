<?php

namespace Tests\Feature;

use App\Models\Kamar;
use App\Models\Permission;
use App\Models\Role;
use App\Models\TipeKamar;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class KamarGalleryManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_edit_page_displays_saved_gallery_photos(): void
    {
        Storage::fake('public');
        $pengelola = $this->createPengelola();
        $kamar = $this->createKamar();
        $galleryImage = $kamar->galleryImages()->create(['foto' => 'kamar/lama.jpg']);
        $secondGalleryImage = $kamar->galleryImages()->create(['foto' => 'kamar/lama-kedua.jpg']);

        $response = $this->actingAs($pengelola)->get(route('pengelola.kamar.edit', $kamar->id));

        $response->assertSee('data-existing-gallery-card', false);
        $response->assertSee('value="'.$galleryImage->id.'"', false);
        $response->assertSee('value="'.$secondGalleryImage->id.'"', false);
    }

    public function test_updating_room_without_new_gallery_files_keeps_saved_photos(): void
    {
        Storage::fake('public');
        $pengelola = $this->createPengelola();
        $kamar = $this->createKamar();
        $galleryImage = $kamar->galleryImages()->create(['foto' => 'kamar/lama.jpg']);
        Storage::disk('public')->put($galleryImage->foto, 'gambar lama');

        $response = $this->actingAs($pengelola)->put(
            route('pengelola.kamar.update', $kamar->id),
            $this->validRoomData($kamar)
        );

        $response->assertRedirect(route('pengelola.kamar.index'));
        $this->assertDatabaseHas('kamar_fotos', ['id' => $galleryImage->id, 'kamar_id' => $kamar->id]);
        Storage::disk('public')->assertExists($galleryImage->foto);
        $this->assertSame(1, $kamar->galleryImages()->count());
    }

    public function test_updating_gallery_removes_selected_photo_and_appends_new_photo(): void
    {
        Storage::fake('public');
        $pengelola = $this->createPengelola();
        $kamar = $this->createKamar();
        $photoToDelete = $kamar->galleryImages()->create(['foto' => 'kamar/hapus.jpg']);
        $secondPhotoToDelete = $kamar->galleryImages()->create(['foto' => 'kamar/hapus-kedua.jpg']);
        $photoToKeep = $kamar->galleryImages()->create(['foto' => 'kamar/pertahankan.jpg']);
        Storage::disk('public')->put($photoToDelete->foto, 'foto yang dihapus');
        Storage::disk('public')->put($secondPhotoToDelete->foto, 'foto kedua yang dihapus');
        Storage::disk('public')->put($photoToKeep->foto, 'foto yang dipertahankan');
        $newPhoto = UploadedFile::fake()->image('baru.jpg');

        $response = $this->actingAs($pengelola)->put(
            route('pengelola.kamar.update', $kamar->id),
            array_merge($this->validRoomData($kamar), [
                'hapus_fotos' => [$photoToDelete->id, $secondPhotoToDelete->id],
                'fotos' => [$newPhoto],
            ])
        );

        $response->assertRedirect(route('pengelola.kamar.index'));
        $this->assertDatabaseMissing('kamar_fotos', ['id' => $photoToDelete->id]);
        $this->assertDatabaseMissing('kamar_fotos', ['id' => $secondPhotoToDelete->id]);
        $this->assertDatabaseHas('kamar_fotos', ['id' => $photoToKeep->id, 'kamar_id' => $kamar->id]);
        $this->assertDatabaseHas('kamar_fotos', [
            'kamar_id' => $kamar->id,
            'foto' => 'kamar/'.$newPhoto->hashName(),
        ]);
        $this->assertSame(2, $kamar->galleryImages()->count());
        Storage::disk('public')->assertMissing($photoToDelete->foto);
        Storage::disk('public')->assertMissing($secondPhotoToDelete->foto);
        Storage::disk('public')->assertExists($photoToKeep->foto);
        Storage::disk('public')->assertExists('kamar/'.$newPhoto->hashName());
    }

    public function test_gallery_photo_from_another_room_cannot_be_deleted(): void
    {
        Storage::fake('public');
        $pengelola = $this->createPengelola();
        $kamar = $this->createKamar();
        $otherKamar = $this->createKamar('Kamar 102');
        $otherGalleryImage = $otherKamar->galleryImages()->create(['foto' => 'kamar/ruang-lain.jpg']);
        Storage::disk('public')->put($otherGalleryImage->foto, 'foto ruang lain');

        $response = $this->actingAs($pengelola)->put(
            route('pengelola.kamar.update', $kamar->id),
            array_merge($this->validRoomData($kamar), [
                'hapus_fotos' => [$otherGalleryImage->id],
            ])
        );

        $response->assertSessionHasErrors('hapus_fotos.0');
        $this->assertDatabaseHas('kamar_fotos', ['id' => $otherGalleryImage->id]);
        Storage::disk('public')->assertExists($otherGalleryImage->foto);
    }

    public function test_gallery_rejects_files_larger_than_three_megabytes(): void
    {
        $pengelola = $this->createPengelola();
        $kamar = $this->createKamar();

        $response = $this->actingAs($pengelola)->put(
            route('pengelola.kamar.update', $kamar->id),
            array_merge($this->validRoomData($kamar), [
                'fotos' => [UploadedFile::fake()->image('terlalu-besar.jpg')->size(3073)],
            ])
        );

        $response->assertSessionHasErrors('fotos.0');
        $this->assertSame(0, $kamar->galleryImages()->count());
    }

    private function createPengelola(): User
    {
        $role = Role::firstOrCreate(
            ['slug' => 'pengelola'],
            ['name' => 'Pengelola', 'description' => 'Pengelola kost']
        );
        $permission = Permission::firstOrCreate(
            ['slug' => 'manage-kamar'],
            ['name' => 'Kelola Kamar', 'module' => 'Kamar', 'description' => 'Mengelola kamar']
        );
        $role->permissions()->syncWithoutDetaching([$permission->id]);

        return User::factory()->create([
            'role_id' => $role->id,
            'status' => 'Aktif',
        ]);
    }

    private function createKamar(string $nomorKamar = 'Kamar 101'): Kamar
    {
        $tipeKamar = TipeKamar::create([
            'nama_tipe' => 'Standar '.$nomorKamar,
            'slug' => strtolower(str_replace(' ', '-', $nomorKamar)),
            'harga_bulanan' => 1000000,
        ]);

        return Kamar::create([
            'tipe_kamar_id' => $tipeKamar->id,
            'nomor_kamar' => $nomorKamar,
            'lantai' => 1,
            'harga' => 1000000,
            'status' => 'Tersedia',
        ]);
    }

    private function validRoomData(Kamar $kamar): array
    {
        return [
            'nomor_kamar' => $kamar->nomor_kamar,
            'tipe_kamar_id' => $kamar->tipe_kamar_id,
            'lantai' => $kamar->lantai,
            'harga' => $kamar->harga,
            'status' => $kamar->status,
            'fasilitas' => $kamar->fasilitas,
            'deskripsi' => $kamar->deskripsi,
        ];
    }
}
