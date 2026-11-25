<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menyelaraskan `katalog_meta.jumlah_barang` dengan jumlah baris nyata pada
 * tabel `kode_barang`.
 *
 * Latar: meta hanya diperbarui saat paket katalog dipasang lewat halaman
 * Pengaturan, sedangkan impor referensi dinas (10.095 baris) hanya menambah
 * `kode_barang`. Akibatnya halaman Katalog menampilkan "Meta: 81.062" padahal
 * katalog nyata sudah 91.157 baris (dilaporkan pengguna 25 Nov 2026).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('katalog_meta') || ! Schema::hasTable('kode_barang')) {
            return;
        }

        $jumlah = (int) DB::table('kode_barang')->count();

        DB::table('katalog_meta')->update([
            'jumlah_barang' => $jumlah,
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Tidak dibalik: angka lama (81.062) tidak mencerminkan isi katalog.
    }
};
