<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('pembayarans', function (Blueprint $table) {
            $table->enum('status', [
                'Menunggu Validasi',
                'Lunas',
                'Ditolak',
                'DP Dibayar',
            ])->default('Menunggu Validasi')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('pembayarans')->where('status', 'DP Dibayar')->exists()) {
            throw new RuntimeException('Cannot remove DP Dibayar while payment records still use that status.');
        }

        Schema::table('pembayarans', function (Blueprint $table) {
            $table->enum('status', [
                'Menunggu Validasi',
                'Lunas',
                'Ditolak',
            ])->default('Menunggu Validasi')->change();
        });
    }
};
