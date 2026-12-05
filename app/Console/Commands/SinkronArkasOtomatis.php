<?php

namespace App\Console\Commands;

use App\Services\ArkasAutoSyncService;
use Illuminate\Console\Command;

/**
 * Dipanggil otomatis oleh peluncur desktop (src-tauri/src/lib.rs) setiap
 * aplikasi dibuka, SETELAH migrasi database selesai dan setelah snapshot
 * ARKAS diperbarui bila `arkas.db` berubah.
 *
 * Aman dijalankan berulang: sinkron bersifat tambah/ubah (idempoten), dan
 * referensi usang hanya dihapus bila tidak dipakai satu pun item RKAS.
 */
class SinkronArkasOtomatis extends Command
{
    protected $signature = 'arkas:sinkron-otomatis
        {--paksa : Terapkan referensi yang tersedia walau berbeda dari Tahun Anggaran aktif}
        {--tanpa-bersih : Jangan bersihkan referensi usang}
        {--sumber-mtime= : Waktu ubah arkas.db (detik) dari peluncur desktop}
        {--sumber-size= : Ukuran arkas.db dari peluncur desktop}
        {--snapshot-gagal= : Pesan kegagalan pembuatan snapshot dari peluncur desktop}';

    protected $description = 'Ambil dan terapkan referensi ARKAS terbaru secara otomatis (hanya bila tahunnya sesuai Tahun Anggaran aktif).';

    public function handle(ArkasAutoSyncService $auto): int
    {
        $hasil = $auto->jalankan(
            (bool) $this->option('paksa'),
            ! (bool) $this->option('tanpa-bersih'),
            [
                'mtime' => $this->option('sumber-mtime') !== null ? (int) $this->option('sumber-mtime') : null,
                'size' => $this->option('sumber-size') !== null ? (int) $this->option('sumber-size') : null,
                'snapshot_gagal' => $this->option('snapshot-gagal') ?: null,
            ]
        );

        $this->line($hasil['pesan']);

        return 0;
    }
}
