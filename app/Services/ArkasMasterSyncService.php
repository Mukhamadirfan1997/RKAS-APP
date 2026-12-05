<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\KatalogMeta;
use App\Models\KodeBarang;
use App\Models\MasterKodeRekening;
use App\Models\MasterProgram;
use App\Models\TahunAnggaran;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ArkasMasterSyncService
{
    public const SNAPSHOT = 'app/arkas-snapshot.sqlite';

    public const SUMBER_DANA_DEFAULT = 1; // BOS Reguler

    public function snapshotPath(): string
    {
        $configured = config('database.connections.arkas.database');
        if (is_string($configured) && $configured !== '' && $configured !== ':memory:') {
            return $configured;
        }

        return storage_path(self::SNAPSHOT);
    }

    public function snapshotAda(): bool
    {
        return is_file($this->snapshotPath());
    }

    /**
     * @return array<string, mixed>
     */
    public function status(int $sumberDanaId = self::SUMBER_DANA_DEFAULT): array
    {
        $path = $this->snapshotPath();
        $ada = is_file($path);

        $status = [
            'snapshot_ada' => $ada,
            'snapshot_size' => $ada ? filesize($path) : 0,
            'snapshot_mtime' => $ada ? filemtime($path) : null,
            'tahun_aktif_karsa' => $this->tahunAktifKarsa(),
            'sumber_dana_id' => $sumberDanaId,
            'tahun_tersedia' => [],
            'tahun_referensi_terdeteksi' => null,
            'ringkasan_sumber' => [],
            'error' => null,
        ];

        if (! $ada) {
            return $status;
        }

        try {
            $this->assertSnapshotReadable();
            $status['tahun_tersedia'] = $this->tahunTersedia($sumberDanaId);
            $status['tahun_referensi_terdeteksi'] = $this->tahunReferensiTerdeteksi($sumberDanaId);
            $tahun = $status['tahun_referensi_terdeteksi'];
            if ($tahun) {
                $status['ringkasan_sumber'] = $this->ringkasanSumber($tahun, $sumberDanaId);
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal membaca status snapshot ARKAS', ['error' => $e->getMessage()]);
            $status['error'] = 'Snapshot ARKAS tidak dapat dibaca. Pastikan snapshot dibuat ulang dari aplikasi ARKAS.';
        }

        return $status;
    }

    public function tahunAktifKarsa(): ?int
    {
        $tahun = DB::table('tahun_anggaran')->where('is_active', true)->value('tahun');
        if ($tahun) {
            return (int) $tahun;
        }
        $tahun = DB::table('tahun_anggaran')->orderByDesc('tahun')->value('tahun');

        return $tahun ? (int) $tahun : null;
    }

    /**
     * @return array<int, int>
     */
    public function tahunTersedia(int $sumberDanaId = self::SUMBER_DANA_DEFAULT): array
    {
        $tahun = collect();

        foreach (['ref_kode', 'ref_rekening', 'ref_acuan_barang'] as $table) {
            if (! $this->arkasHasTable($table)) {
                continue;
            }
            $q = DB::connection('arkas')->table($table)->select('tahun')->distinct();
            if ($table === 'ref_kode') {
                $q->where('sumber_dana_id', $sumberDanaId);
            }
            $tahun = $tahun->merge($q->pluck('tahun')->map(fn ($v) => (int) $v));
        }

        return $tahun->filter(fn ($t) => $t > 2000)->unique()->sortDesc()->values()->all();
    }

    public function tahunReferensiTerdeteksi(int $sumberDanaId = self::SUMBER_DANA_DEFAULT): ?int
    {
        $tersedia = $this->tahunTersedia($sumberDanaId);

        return $tersedia[0] ?? null;
    }

    /**
     * @return array<string, int>
     */
    public function ringkasanSumber(int $tahun, int $sumberDanaId = self::SUMBER_DANA_DEFAULT): array
    {
        $ringkas = ['program' => 0, 'rekening' => 0, 'barang' => 0];
        $bentuk = $this->bentukPendidikanId();

        if ($this->arkasHasTable('ref_kode')) {
            $q = DB::connection('arkas')->table('ref_kode')
                ->where('tahun', $tahun)
                ->where('sumber_dana_id', $sumberDanaId)
                ->where('id_level_kode', 3)
                ->where(function ($q) {
                    $q->whereNull('expired_date')->orWhere('expired_date', '')->orWhere('expired_date', '0000-00-00 00:00:00.000');
                });
            if ($bentuk) {
                $q->where('bentuk_pendidikan_id', $bentuk);
            }
            $ringkas['program'] = (int) $q->count();
        }
        if ($this->arkasHasTable('ref_rekening')) {
            $ringkas['rekening'] = (int) DB::connection('arkas')->table('ref_rekening')
                ->where('tahun', $tahun)
                ->count();
        }
        if ($this->arkasHasTable('ref_acuan_barang')) {
            // Katalog ARKAS berisi seluruh OPD (mobil pemadam, excavator,
            // konstruksi). Hanya barang berkode rekening yang ada di master
            // sekolah ini yang relevan, dan hanya itu yang disinkronkan.
            $rekeningMaster = array_keys($this->kodeRekeningMaster());
            $ringkas['barang'] = $rekeningMaster === [] ? 0 : (int) DB::connection('arkas')->table('ref_acuan_barang')
                ->where('tahun', $tahun)
                ->whereIn('kode_rekening', $rekeningMaster)
                ->whereNotNull('id_barang')
                ->where('id_barang', '<>', '')
                ->count();
        }

        return $ringkas;
    }

    /**
     * @return array<string, mixed>
     */
    public function pratinjau(int $tahun, int $sumberDanaId = self::SUMBER_DANA_DEFAULT): array
    {
        $this->assertSnapshotReadable();

        $tahunAktif = $this->tahunAktifKarsa();
        $tahunTerdeteksi = $this->tahunReferensiTerdeteksi($sumberDanaId);
        $ringkasan = $this->ringkasanSumber($tahun, $sumberDanaId);

        $butuhKonfirmasi = $tahunAktif !== null && $tahun !== $tahunAktif;
        $lebihBaru = $tahunTerdeteksi !== null && $tahunAktif !== null && $tahunTerdeteksi > $tahunAktif;

        return [
            'snapshot_ada' => true,
            'snapshot_mtime' => @filemtime($this->snapshotPath()) ?: null,
            'tahun_aktif_karsa' => $tahunAktif,
            'tahun_referensi_terpilih' => $tahun,
            'tahun_referensi_terdeteksi' => $tahunTerdeteksi,
            'sumber_dana_id' => $sumberDanaId,
            'butuh_konfirmasi_tahun' => $butuhKonfirmasi,
            'referensi_lebih_baru' => $lebihBaru,
            'ringkasan_sumber' => $ringkasan,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function sinkronkan(int $tahun, int $sumberDanaId = self::SUMBER_DANA_DEFAULT, bool $konfirmasiTahun = false): array
    {
        $this->assertSnapshotReadable();

        $tahunAktif = $this->tahunAktifKarsa();
        $tahunTerdeteksi = $this->tahunReferensiTerdeteksi($sumberDanaId);

        if ($tahunAktif !== null && $tahun !== $tahunAktif && ! $konfirmasiTahun) {
            throw new \RuntimeException(
                "Referensi ARKAS tahun {$tahun} berbeda dengan Tahun Anggaran aktif KARSA ({$tahunAktif}). ".
                'Periksa/aktifkan Tahun Anggaran yang sesuai, lalu centang konfirmasi jika tetap ingin menerapkan referensi tahun ini.'
            );
        }

        $mulai = microtime(true);
        $hasil = [
            'tahun_referensi' => $tahun,
            'tahun_aktif_karsa' => $tahunAktif,
            'tahun_referensi_terdeteksi' => $tahunTerdeteksi,
            'sumber_dana_id' => $sumberDanaId,
            'program' => ['baru' => 0, 'diperbarui' => 0, 'tidak_berubah' => 0],
            'rekening' => ['baru' => 0, 'diperbarui' => 0, 'tidak_berubah' => 0],
            'barang' => ['baru' => 0, 'diperbarui' => 0, 'tidak_berubah' => 0, 'dilewati_tanpa_id' => 0, 'dilewati_rekening' => 0],
        ];

        DB::connection()->transaction(function () use ($tahun, $sumberDanaId, &$hasil) {
            $hasil['program'] = $this->sinkronProgram($tahun, $sumberDanaId);
            $hasil['rekening'] = $this->sinkronRekening($tahun);
            $hasil['barang'] = $this->sinkronBarang($tahun);

            // Tahun anggaran KARSA yang tahunnya sama memakai referensi ini,
            // sehingga pemilih barang & penilaian SSH memakai tahun yang benar.
            $hasil['tahun_anggaran_ditandai'] = TahunAnggaran::query()
                ->where('tahun', $tahun)
                ->update(['referensi_tahun' => $tahun, 'referensi_sumber' => 'arkas']);
        });

        KatalogMeta::sinkronkanJumlah();

        $hasil['durasi_detik'] = round(microtime(true) - $mulai, 2);

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'arkas.sinkron',
            'auditable_type' => 'arkas_master',
            'auditable_id' => 0,
            'old_values' => ['tahun_aktif_karsa' => $tahunAktif],
            'new_values' => $hasil,
        ]);

        return $hasil;
    }

    /**
     * @return array{baru:int,diperbarui:int,tidak_berubah:int}
     */
    private function sinkronProgram(int $tahun, int $sumberDanaId): array
    {
        $stat = ['baru' => 0, 'diperbarui' => 0, 'tidak_berubah' => 0];
        if (! $this->arkasHasTable('ref_kode')) {
            return $stat;
        }

        $bentuk = $this->bentukPendidikanId();

        $query = DB::connection('arkas')->table('ref_kode as k')
            ->leftJoin('ref_kode as p', function ($j) {
                $j->on('p.id_ref_kode', '=', 'k.parent_kode')
                    ->on('p.tahun', '=', 'k.tahun')
                    ->on('p.sumber_dana_id', '=', 'k.sumber_dana_id')
                    ->on('p.bentuk_pendidikan_id', '=', 'k.bentuk_pendidikan_id');
            })
            ->leftJoin('ref_kode as g', function ($j) {
                $j->on('g.id_ref_kode', '=', 'p.parent_kode')
                    ->on('g.tahun', '=', 'k.tahun')
                    ->on('g.sumber_dana_id', '=', 'k.sumber_dana_id')
                    ->on('g.bentuk_pendidikan_id', '=', 'k.bentuk_pendidikan_id');
            })
            ->where('k.tahun', $tahun)
            ->where('k.sumber_dana_id', $sumberDanaId)
            ->where('k.id_level_kode', 3)
            ->where(function ($q) {
                $q->whereNull('k.expired_date')->orWhere('k.expired_date', '')->orWhere('k.expired_date', '0000-00-00 00:00:00.000');
            });

        // Sama seperti ringkasanSumber/pratinjau: hanya jenjang sekolah ini,
        // agar jumlah pratinjau dan hasil sinkron selalu konsisten.
        if ($bentuk) {
            $query->where('k.bentuk_pendidikan_id', $bentuk);
        }

        $rows = $query->get([
            'k.id_kode', 'k.uraian_kode',
            'p.uraian_kode as sub_program',
            'g.uraian_kode as program',
        ]);

        foreach ($rows as $row) {
            $kode = $this->normalKode($row->id_kode ?? '');
            $nama = $this->normalTeks($row->uraian_kode ?? '');
            if ($kode === '' || $nama === '') {
                continue;
            }

            $payload = [
                'kode' => $kode,
                'nama' => $nama,
                'program' => $this->normalTeks($row->program ?? ''),
                'sub_program' => $this->normalTeks($row->sub_program ?? ''),
                'standar_snp' => $this->normalTeks($row->program ?? ''),
                'level' => 4,
            ];

            $existing = MasterProgram::where('kode', $kode)->first();
            if (! $existing) {
                MasterProgram::create($payload);
                $stat['baru']++;

                continue;
            }

            $dirty = false;
            foreach (['nama', 'program', 'sub_program', 'standar_snp', 'level'] as $field) {
                $old = $field === 'level' ? (int) $existing->{$field} : (string) ($existing->{$field} ?? '');
                $new = $field === 'level' ? (int) $payload[$field] : (string) ($payload[$field] ?? '');
                if ($old !== $new) {
                    $existing->{$field} = $payload[$field];
                    $dirty = true;
                }
            }
            if ($dirty) {
                $existing->save();
                $stat['diperbarui']++;
            } else {
                $stat['tidak_berubah']++;
            }
        }

        return $stat;
    }

    /**
     * @return array{baru:int,diperbarui:int,tidak_berubah:int}
     */
    private function sinkronRekening(int $tahun): array
    {
        $stat = ['baru' => 0, 'diperbarui' => 0, 'tidak_berubah' => 0];
        if (! $this->arkasHasTable('ref_rekening')) {
            return $stat;
        }

        $resolver = app(JenisBelanjaResolver::class);
        $jenisMap = DB::table('jenis_belanja')->pluck('id', 'nama')->all();

        DB::connection('arkas')->table('ref_rekening')
            ->where('tahun', $tahun)
            ->orderBy('kode_rekening')
            ->chunk(500, function ($rows) use (&$stat, $resolver, $jenisMap) {
                foreach ($rows as $row) {
                    $kode = $this->normalKode($row->kode_rekening ?? '');
                    $nama = $this->normalTeks($row->rekening ?? '');
                    if ($kode === '' || $nama === '') {
                        continue;
                    }

                    $namaJenis = $resolver->namaRekening($kode);
                    $jenisId = $jenisMap[$namaJenis] ?? null;
                    $kategori = $resolver->legacyKategori($namaJenis);

                    $existing = MasterKodeRekening::where('kode', $kode)->first();
                    if (! $existing) {
                        MasterKodeRekening::create([
                            'kode' => $kode,
                            'nama' => $nama,
                            'kategori_belanja' => $kategori,
                            'jenis_belanja_id' => $jenisId,
                        ]);
                        $stat['baru']++;

                        continue;
                    }

                    $dirty = false;
                    foreach (['nama' => $nama, 'kategori_belanja' => $kategori, 'jenis_belanja_id' => $jenisId] as $field => $value) {
                        $old = $existing->{$field};
                        if ($field === 'jenis_belanja_id') {
                            $old = $old === null ? null : (int) $old;
                            $value = $value === null ? null : (int) $value;
                        } else {
                            $old = (string) ($old ?? '');
                            $value = (string) ($value ?? '');
                        }
                        if ($old !== $value) {
                            $existing->{$field} = $value;
                            $dirty = true;
                        }
                    }
                    if ($dirty) {
                        $existing->save();
                        $stat['diperbarui']++;
                    } else {
                        $stat['tidak_berubah']++;
                    }
                }
            });

        return $stat;
    }

    /**
     * @return array{baru:int,diperbarui:int,tidak_berubah:int,dilewati_tanpa_id:int,dilewati_rekening:int}
     */
    private function sinkronBarang(int $tahun): array
    {
        $stat = [
            'baru' => 0,
            'diperbarui' => 0,
            'tidak_berubah' => 0,
            'dilewati_tanpa_id' => 0,
            'dilewati_rekening' => 0,
        ];
        if (! $this->arkasHasTable('ref_acuan_barang')) {
            return $stat;
        }

        $rekeningMaster = $this->kodeRekeningMaster();
        if ($rekeningMaster === []) {
            return $stat;
        }

        // 1. Kumpulkan hanya barang yang rekeningnya ada di master sekolah.
        //    Penyaringan dilakukan di PHP (satu putaran baca) agar jumlah baris
        //    yang dilewati bisa dilaporkan apa adanya.
        $siap = [];
        $barisSumber = DB::connection('arkas')->table('ref_acuan_barang')
            ->where('tahun', $tahun)
            ->whereNotNull('id_barang')
            ->where('id_barang', '<>', '')
            ->select([
                'id_barang', 'kode_rekening', 'nama_barang', 'satuan',
                'harga_barang', 'batas_bawah', 'batas_atas', 'kode_belanja', 'kategori_id',
            ])
            ->cursor();

        foreach ($barisSumber as $row) {
            $idBarang = trim((string) ($row->id_barang ?? ''));
            $nama = $this->normalTeks($row->nama_barang ?? '');
            if ($idBarang === '' || $nama === '') {
                continue;
            }
            $kodeRekening = $this->normalKode($row->kode_rekening ?? '');
            if ($kodeRekening === '' || ! isset($rekeningMaster[$kodeRekening])) {
                $stat['dilewati_rekening']++;

                continue;
            }

            $siap[$idBarang] = [
                'id_barang_arkas' => $idBarang,
                'tahun' => $tahun,
                'kode' => $idBarang,
                'kode_rekening' => $kodeRekening,
                'nama' => $nama,
                'satuan_default' => $this->normalTeks($row->satuan ?? ''),
                'harga_acuan' => $this->normalUang($row->harga_barang ?? 0),
                'harga_min' => $this->normalUang($row->batas_bawah ?? 0),
                'harga_max' => $this->normalUang($row->batas_atas ?? 0),
                'kode_belanja' => trim((string) ($row->kode_belanja ?? '')),
                'kategori' => trim((string) ($row->kategori_id ?? '')),
                'sumber' => 'arkas',
            ];
        }
        unset($barisSumber);

        // 2. Bandingkan & simpan per batch (upsert) agar tidak lambat
        //    (sebelumnya satu query per baris: 4+ menit untuk katalog besar).
        //    Kunci baris = (id_barang_arkas, tahun): referensi tahun lain tidak
        //    pernah tertimpa, sehingga item tahun lama tetap dinilai dengan
        //    SSH tahunnya sendiri.
        foreach (array_chunk(array_keys($siap), 500) as $ids) {
            $ada = KodeBarang::where('tahun', $tahun)
                ->whereIn('id_barang_arkas', $ids)
                ->get()
                ->keyBy('id_barang_arkas');

            $baris = [];
            foreach ($ids as $id) {
                $payload = $siap[$id];
                $existing = $ada->get($id);

                if (! $existing) {
                    $baris[] = $payload;
                    $stat['baru']++;

                    continue;
                }

                $dirty = false;
                foreach ($payload as $field => $value) {
                    if (in_array($field, ['id_barang_arkas', 'tahun'], true)) {
                        continue;
                    }
                    if (in_array($field, ['harga_acuan', 'harga_min', 'harga_max'], true)) {
                        if (abs(((float) $existing->{$field}) - ((float) $value)) > 0.009) {
                            $dirty = true;
                            break;
                        }

                        continue;
                    }
                    if ((string) ($existing->{$field} ?? '') !== (string) ($value ?? '')) {
                        $dirty = true;
                        break;
                    }
                }

                if ($dirty) {
                    $baris[] = $payload;
                    $stat['diperbarui']++;
                } else {
                    $stat['tidak_berubah']++;
                }
            }

            if ($baris !== []) {
                KodeBarang::upsert(
                    $baris,
                    ['id_barang_arkas', 'tahun'],
                    ['kode', 'kode_rekening', 'nama', 'satuan_default', 'harga_acuan', 'harga_min', 'harga_max', 'kode_belanja', 'kategori', 'sumber']
                );
            }
        }

        // Barang tanpa ID ARKAS (custom sekolah & referensi Dinas) tidak
        // pernah disentuh: hanya baris ber-ID ARKAS yang dicocokkan.
        $stat['dilewati_tanpa_id'] = (int) KodeBarang::whereNull('id_barang_arkas')
            ->orWhere('id_barang_arkas', '')
            ->count();

        return $stat;
    }

    /**
     * Bersihkan referensi yang tidak lagi ada di ARKAS.
     *
     * Aturan aman (lihat AGENTS.md sesi 05 Des 2026):
     * - HANYA baris yang tidak dipakai satu pun `rkas_item` yang boleh dihapus.
     *   FK `rkas_item` memakai `SET NULL`, sehingga menghapus baris yang masih
     *   dipakai akan mengosongkan kegiatan/rekening/katalog pada item.
     * - Katalog tahun lama (tahun < tahun referensi) TIDAK dihapus: itulah
     *   dasar penilaian SSH/KONTROL untuk RKAS tahun tersebut.
     * - Baris tanpa ID ARKAS (custom sekolah / referensi Dinas) tidak disentuh.
     * - Bila isi snapshot tidak terbaca wajar (himpunan kosong), tidak ada
     *   penghapusan sama sekali (gagal-aman).
     *
     * @return array{program:int,rekening:int,barang:int,dilewati_dipakai:int,dilewati_katalog:int}
     */
    public function bersihkanReferensiUsang(int $tahun, int $sumberDanaId = self::SUMBER_DANA_DEFAULT): array
    {
        $hasil = [
            'program' => 0,
            'rekening' => 0,
            'barang' => 0,
            'dilewati_dipakai' => 0,
            'dilewati_katalog' => 0,
            'dilewati_sumber' => false,
        ];

        if (! $this->snapshotAda()) {
            return $hasil;
        }

        $validProgram = $this->kodeProgramSumber($tahun, $sumberDanaId);
        $validRekening = $this->kodeRekeningSumber($tahun);
        $validBarang = $this->idBarangSumber($tahun);

        // Gagal-aman: pembersihan hanya dijalankan bila snapshot memuat referensi
        // dalam jumlah wajar. Snapshot rusak/terpotong (mis. hasil ekspor gagal
        // separuh) tidak boleh menghapus master sekolah secara massal.
        if (count($validProgram) < 20 || count($validRekening) < 20 || count($validBarang) < 50) {
            Log::warning('Pembersihan referensi usang dilewati: isi snapshot tidak wajar', [
                'tahun' => $tahun,
                'program' => count($validProgram),
                'rekening' => count($validRekening),
                'barang' => count($validBarang),
            ]);

            $hasil['dilewati_sumber'] = true;

            return $hasil;
        }

        DB::connection()->transaction(function () use (&$hasil, $tahun, $validProgram, $validRekening, $validBarang) {
            if ($validProgram !== []) {
                MasterProgram::query()->select('id', 'kode')->orderBy('id')->chunkById(200, function ($rows) use (&$hasil, $validProgram) {
                    foreach ($rows as $row) {
                        if (isset($validProgram[$this->normalKode($row->kode)])) {
                            continue;
                        }
                        if (DB::table('rkas_item')->where('master_program_id', $row->id)->exists()) {
                            $hasil['dilewati_dipakai']++;
                            $this->tandaiItemUsang('master_program_id', $row->id, $row->kode, 'kegiatan');

                            continue;
                        }
                        MasterProgram::whereKey($row->id)->delete();
                        $hasil['program']++;
                    }
                });
            }

            if ($validRekening !== []) {
                MasterKodeRekening::query()->select('id', 'kode')->orderBy('id')->chunkById(200, function ($rows) use (&$hasil, $validRekening) {
                    foreach ($rows as $row) {
                        $kode = $this->normalKode($row->kode);
                        if (isset($validRekening[$kode])) {
                            continue;
                        }
                        if (DB::table('rkas_item')->where('master_kode_rekening_id', $row->id)->exists()) {
                            $hasil['dilewati_dipakai']++;
                            $this->tandaiItemUsang('master_kode_rekening_id', $row->id, $kode, 'rekening');

                            continue;
                        }
                        // Katalog yang masih menunjuk rekening ini membuat
                        // rekening tetap perlu ada agar barang tidak "yatim".
                        if (DB::table('kode_barang')->where('kode_rekening', $kode)->exists()) {
                            $hasil['dilewati_katalog']++;

                            continue;
                        }
                        MasterKodeRekening::whereKey($row->id)->delete();
                        $hasil['rekening']++;
                    }
                });
            }

            // Katalog: hanya baris hasil sinkron ARKAS pada tahun referensi ini.
            // Tahun lama & baris non-ARKAS sengaja tidak disentuh.
            if ($validBarang !== []) {
                KodeBarang::query()
                    ->where('sumber', 'arkas')
                    ->where('tahun', $tahun)
                    ->whereNotNull('id_barang_arkas')
                    ->where('id_barang_arkas', '<>', '')
                    ->select('id', 'id_barang_arkas')
                    ->orderBy('id')
                    ->chunkById(500, function ($rows) use (&$hasil, $validBarang) {
                        foreach ($rows as $row) {
                            if (isset($validBarang[$row->id_barang_arkas])) {
                                continue;
                            }
                            if (DB::table('rkas_item')->where('kode_barang_id', $row->id)->exists()) {
                                $hasil['dilewati_dipakai']++;
                                $this->tandaiItemUsang('kode_barang_id', $row->id, (string) $row->id_barang_arkas, 'katalog barang');

                                continue;
                            }
                            KodeBarang::whereKey($row->id)->delete();
                            $hasil['barang']++;
                        }
                    });
            }
        });

        if ($hasil['barang'] > 0) {
            KatalogMeta::sinkronkanJumlah();
        }

        $dihapus = $hasil['program'] + $hasil['rekening'] + $hasil['barang'];
        if ($dihapus > 0) {
            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'arkas.bersih-referensi',
                'auditable_type' => 'arkas_master',
                'auditable_id' => 0,
                'old_values' => ['tahun_referensi' => $tahun],
                'new_values' => $hasil,
            ]);
        }

        Log::info('Pembersihan referensi usang ARKAS', ['tahun' => $tahun] + $hasil);

        return $hasil;
    }

    /**
     * Tandai item RKAS yang memakai referensi usang agar operator melihatnya
     * di halaman Penyesuaian Referensi. Harga & alokasi bulan TIDAK diubah.
     */
    private function tandaiItemUsang(string $kolom, int $id, string $kode, string $label): void
    {
        $catatan = "Referensi {$label} {$kode} sudah tidak ada di ARKAS terbaru — padankan lewat halaman Penyesuaian Referensi.";

        DB::table('rkas_item')->where($kolom, $id)->update(['perlu_tinjau' => true]);
        DB::table('rkas_item')
            ->where($kolom, $id)
            ->where(function ($q) {
                $q->whereNull('catatan_referensi')->orWhere('catatan_referensi', '');
            })
            ->update(['catatan_referensi' => $catatan]);
    }

    /**
     * @return array<string, true>
     */
    private function kodeProgramSumber(int $tahun, int $sumberDanaId): array
    {
        if (! $this->arkasHasTable('ref_kode')) {
            return [];
        }

        $query = DB::connection('arkas')->table('ref_kode')
            ->where('tahun', $tahun)
            ->where('sumber_dana_id', $sumberDanaId)
            ->where('id_level_kode', 3)
            ->where(function ($q) {
                $q->whereNull('expired_date')->orWhere('expired_date', '')->orWhere('expired_date', '0000-00-00 00:00:00.000');
            });

        $bentuk = $this->bentukPendidikanId();
        if ($bentuk) {
            $query->where('bentuk_pendidikan_id', $bentuk);
        }

        $hasil = [];
        foreach ($query->pluck('id_kode') as $kode) {
            $bersih = $this->normalKode($kode);
            if ($bersih !== '') {
                $hasil[$bersih] = true;
            }
        }

        return $hasil;
    }

    /**
     * @return array<string, true>
     */
    private function kodeRekeningSumber(int $tahun): array
    {
        if (! $this->arkasHasTable('ref_rekening')) {
            return [];
        }

        $hasil = [];
        foreach (DB::connection('arkas')->table('ref_rekening')->where('tahun', $tahun)->pluck('kode_rekening') as $kode) {
            $bersih = $this->normalKode($kode);
            if ($bersih !== '') {
                $hasil[$bersih] = true;
            }
        }

        return $hasil;
    }

    /**
     * @return array<string, true>
     */
    private function idBarangSumber(int $tahun): array
    {
        if (! $this->arkasHasTable('ref_acuan_barang')) {
            return [];
        }

        $hasil = [];
        foreach (DB::connection('arkas')->table('ref_acuan_barang')->where('tahun', $tahun)->pluck('id_barang') as $id) {
            $bersih = trim((string) $id);
            if ($bersih !== '') {
                $hasil[$bersih] = true;
            }
        }

        return $hasil;
    }

    /**
     * Kode rekening master sekolah, siap dipakai sebagai himpunan pencarian.
     *
     * @return array<string, string>
     */
    private function kodeRekeningMaster(): array
    {
        $hasil = [];
        foreach (MasterKodeRekening::query()->pluck('kode') as $kode) {
            $bersih = $this->normalKode($kode);
            if ($bersih !== '') {
                $hasil[$bersih] = $bersih;
            }
        }

        return $hasil;
    }

    private function assertSnapshotReadable(): void
    {
        if (! $this->snapshotAda()) {
            throw new \RuntimeException('Snapshot ARKAS belum tersedia. Buat snapshot dari ARKAS terlebih dahulu.');
        }

        DB::connection('arkas')->getPdo();
        DB::connection('arkas')->select('SELECT name FROM sqlite_master LIMIT 1');
    }

    private function arkasHasTable(string $table): bool
    {
        try {
            $row = DB::connection('arkas')->select("SELECT name FROM sqlite_master WHERE type='table' AND name = ? LIMIT 1", [$table]);

            return ! empty($row);
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function normalKode(mixed $value): string
    {
        $kode = trim((string) $value);
        $kode = preg_replace('/\.+$/', '', $kode) ?? $kode;

        return trim($kode);
    }

    private function normalTeks(mixed $value): string
    {
        $text = trim((string) $value);
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return $text;
    }

    private function normalUang(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        return (float) $value;
    }

    private function bentukPendidikanId(): ?int
    {
        try {
            $row = DB::connection('arkas')->select('SELECT bentuk_pendidikan_id FROM mst_sekolah LIMIT 1');
            if (! empty($row) && isset($row[0]->bentuk_pendidikan_id)) {
                $id = (int) $row[0]->bentuk_pendidikan_id;

                return $id > 0 ? $id : null;
            }
        } catch (\Throwable $e) {
            // fallback: tanpa filter bentuk
        }

        return null;
    }
}
