<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Kamar;
use App\Models\Sewa;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoomAvailabilitySyncTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function room_becomes_available_after_lease_finished()
    {
        // Create a room with status Terisi (legacy) and an active lease.
        $kamar = Kamar::factory()->create([
            'status' => 'Terisi',
        ]);

        // Active lease ending yesterday.
        $sewa = Sewa::factory()->create([
            'kamar_id' => $kamar->id,
            'status' => 'Aktif',
            'tanggal_mulai' => Carbon::now()->subMonths(2),
            'tanggal_selesai' => Carbon::now()->subDay(),
        ]);

        // Run the command that expires leases (simulate).
        $sewa->update(['status' => 'Selesai']);

        // After lease is finished, the room should be considered available for booking.
        $this->assertTrue($kamar->isAvailableForBooking(), 'Room should be available after lease is finished');
    }

    /** @test */
    public function room_is_not_available_when_active_lease_exists()
    {
        $kamar = Kamar::factory()->create(['status' => 'Terisi']);
        Sewa::factory()->create([
            'kamar_id' => $kamar->id,
            'status' => 'Aktif',
            'tanggal_mulai' => Carbon::now()->subDay(),
            'tanggal_selesai' => Carbon::now()->addMonth(),
        ]);
        $this->assertFalse($kamar->isAvailableForBooking(), 'Room with active lease must not be available');
    }

    /** @test */
    public function room_is_not_available_when_blocking_booking_exists()
    {
        $kamar = Kamar::factory()->create(['status' => 'Terisi']);
        // Booking in process, no linked lease yet.
        Booking::factory()->create([
            'kamar_id' => $kamar->id,
            'status' => 'Menunggu Pembayaran',
            'batas_pembayaran' => Carbon::now()->addHour(),
        ]);
        $this->assertFalse($kamar->isAvailableForBooking(), 'Room with blocking booking must not be available');
    }
}
