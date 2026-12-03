<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penanda hasil "Penyesuaian Referensi" pada item anggaran.
 *
 * Katalog kini ber-tahun (lihat 2026_12_03_000001). Saat referensi tahun baru
 * disinkronkan, item tahun lama bisa menunjuk katalog tahun berbeda. Operator
 * perlu bisa menandai baris yang memang disengaja dipertahankan agar tidak
 * ditanyakan berulang dan bisa disaring saat pemeriksaan kesiapan.
 *
 * - `perlu_tinjau`       : item sudah diperiksa & sengaja dipertahankan apa adanya
 * - `catatan_referensi`  : alasan singkat yang ditulis operator
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rkas_item', function (Blueprint $table) {
            $table->boolean('perlu_tinjau')->default(false);
            $table->string('catatan_referensi', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('rkas_item', function (Blueprint $table) {
            $table->dropColumn(['perlu_tinjau', 'catatan_referensi']);
        });
    }
};
