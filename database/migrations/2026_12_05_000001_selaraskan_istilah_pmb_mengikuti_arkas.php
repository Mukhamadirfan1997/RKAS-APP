<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Menyelaraskan istilah kegiatan 03.01.01 dengan ARKAS (sumber referensi resmi).
 *
 * Riwayat:
 *   - 11 Nov 2026 migrasi `..._11_000001` mengganti "PPDB" menjadi "SPMB"
 *     (mengikuti Permendikdasmen No. 3 Tahun 2025).
 *   - 2 Des 2026 sinkronisasi master dari ARKAS (snapshot asli TA 2027) menulis
 *     ulang nama kegiatan ini menjadi "Pelaksanaan Pendaftaran Murid Baru (PMB)".
 *   - 5 Des 2026 keputusan pengguna: master KARSA harus mengikuti ARKAS apa
 *     adanya, jadi istilah resmi yang dipakai adalah versi ARKAS ("PMB").
 *     Setelah migrasi ini tidak ada lagi penyeragaman istilah pasca-sinkron:
 *     apa pun yang ditulis ARKAS itulah yang tampil di KARSA.
 *
 * Bukti sumber (snapshot ARKAS, tabel `ref_kode`, tahun 2026 & 2027):
 *   id_kode "03.01.01." -> uraian "Pelaksanaan Pendaftaran Murid Baru (PMB)"
 *   id_kode "03.01."    -> uraian "Penerimaan Murid Baru" (tahun 2027)
 *
 * Idempotent: aman dijalankan berulang.
 */
return new class extends Migration
{
    private const KODE_PMB = '03.01.01';

    private const NAMA_PMB = 'Pelaksanaan Pendaftaran Murid Baru (PMB)';

    private const NAMA_LAMA_SPMB = 'Pelaksanaan Pendaftaran Murid Baru (SPMB)';

    public function up(): void
    {
        DB::table('master_program')
            ->where('kode', self::KODE_PMB)
            ->where(function ($q) {
                $q->where('nama', self::NAMA_LAMA_SPMB)
                    ->orWhere('nama', 'like', '%PPDB%');
            })
            ->update([
                'nama' => self::NAMA_PMB,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        DB::table('master_program')
            ->where('kode', self::KODE_PMB)
            ->where('nama', self::NAMA_PMB)
            ->update([
                'nama' => self::NAMA_LAMA_SPMB,
                'updated_at' => now(),
            ]);
    }
};
