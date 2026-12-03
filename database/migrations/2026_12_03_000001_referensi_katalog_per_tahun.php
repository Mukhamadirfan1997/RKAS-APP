<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Referensi katalog per tahun anggaran.
 *
 * Sebelumnya `kode_barang.id_barang_arkas` unik secara global dan harga
 * (acuan/min/max) hanya tersimpan satu nilai. Akibatnya sinkron referensi
 * tahun baru (mis. 2027) menimpa harga baris tahun lama, sehingga item RKAS
 * tahun sebelumnya ikut dinilai dengan SSH tahun baru — tanpa jejak.
 *
 * Perubahan:
 *  - `kode_barang.tahun`         : tahun referensi (null = entri manual sekolah,
 *                                  berlaku untuk semua tahun)
 *  - unique id_barang_arkas      : diganti unique komposit (id_barang_arkas, tahun)
 *  - `tahun_anggaran.referensi_tahun` / `referensi_sumber`
 *
 * Pengisian awal (backfill) bersifat konservatif dan tidak menghapus data:
 *  - baris hasil sinkron ARKAS   -> tahun anggaran terbaru (tahun sinkron terakhir)
 *  - katalog resmi dari xlsm     -> 2026 (sumber berkasnya kertas kerja TA 2026)
 *  - baris referensi Dinas       -> 2026 (berkas referensi Dinas TA 2026)
 *  - baris manual (tanpa ID)     -> null (berlaku di semua tahun)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kode_barang', function (Blueprint $table) {
            $table->integer('tahun')->nullable()->index();
        });

        Schema::table('tahun_anggaran', function (Blueprint $table) {
            $table->integer('referensi_tahun')->nullable();
            $table->string('referensi_sumber', 20)->nullable();
        });

        // 1. Baris hasil sinkron ARKAS mengikuti tahun sinkron terakhir.
        $tahunArkas = (int) (DB::table('tahun_anggaran')->max('tahun') ?: 0);
        if ($tahunArkas > 0) {
            DB::table('kode_barang')->where('sumber', 'arkas')->update(['tahun' => $tahunArkas]);
        }

        // 2. Katalog resmi ARKAS dari berkas xlsm = kertas kerja TA 2026.
        DB::table('kode_barang')
            ->whereNull('tahun')
            ->whereNotNull('id_barang_arkas')
            ->where('id_barang_arkas', '<>', '')
            ->update(['tahun' => 2026]);

        // 3. Baris referensi Dinas (impor 2026) juga milik TA 2026.
        DB::table('kode_barang')
            ->whereNull('tahun')
            ->where('sumber', 'referensi_dinas')
            ->update(['tahun' => 2026]);

        // 4. Tahun referensi tiap tahun anggaran = tahunnya sendiri.
        DB::table('tahun_anggaran')->update([
            'referensi_tahun' => DB::raw('tahun'),
            'referensi_sumber' => 'arkas',
        ]);

        // 5. Kunci unik per tahun: ID barang ARKAS bisa dipakai lagi di tahun lain.
        Schema::table('kode_barang', function (Blueprint $table) {
            $table->dropUnique('kode_barang_id_barang_arkas_unique');
            $table->unique(['id_barang_arkas', 'tahun'], 'kode_barang_id_arkas_tahun_unique');
        });
    }

    public function down(): void
    {
        Schema::table('kode_barang', function (Blueprint $table) {
            $table->dropUnique('kode_barang_id_arkas_tahun_unique');
        });

        // Kembalikan kunci lama; bila sudah ada ID ganda antar tahun, baris
        // tahun lama dipertahankan dan duplikat dibiarkan (tidak dihapus).
        DB::table('kode_barang')
            ->whereNotNull('id_barang_arkas')
            ->where('id_barang_arkas', '<>', '')
            ->update(['tahun' => null]);

        Schema::table('kode_barang', function (Blueprint $table) {
            $table->unique('id_barang_arkas', 'kode_barang_id_barang_arkas_unique');
            $table->dropColumn('tahun');
        });

        Schema::table('tahun_anggaran', function (Blueprint $table) {
            $table->dropColumn(['referensi_tahun', 'referensi_sumber']);
        });
    }
};
