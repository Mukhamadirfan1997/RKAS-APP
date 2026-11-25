<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class KatalogMeta extends Model
{
    protected $table = 'katalog_meta';

    protected $guarded = [];

    protected $casts = [
        'tanggal_update' => 'datetime',
        'jumlah_barang' => 'integer',
    ];

    /**
     * Selaraskan `jumlah_barang` dengan isi tabel `kode_barang` yang sebenarnya.
     *
     * Dipakai setelah impor katalog (referensi dinas) agar angka jumlah barang
     * di halaman Pengaturan -> Katalog tidak tertinggal dari katalog nyata.
     * Tidak membuat baris meta baru bila belum ada (halaman Katalog yang
     * membuat fallback-nya).
     */
    public static function sinkronkanJumlah(): void
    {
        $meta = static::latest('id')->first();

        if (! $meta) {
            return;
        }

        $jumlah = (int) DB::table('kode_barang')->count();

        if ((int) $meta->jumlah_barang !== $jumlah) {
            $meta->forceFill(['jumlah_barang' => $jumlah])->save();
        }
    }
}
