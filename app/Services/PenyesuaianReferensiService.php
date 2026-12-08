<?php

namespace App\Services;

use App\Models\KodeBarang;
use App\Models\RkasItem;
use App\Models\TahunAnggaran;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Penyesuaian Referensi Katalog (2026-12-03).
 *
 * Katalog barang kini disimpan per tahun (`kode_barang.tahun`). Item anggaran
 * yang disusun memakai referensi tahun sebelumnya tetap sah, tetapi perlu
 * dicocokkan dengan referensi tahun anggaran yang aktif agar bisa diselaraskan
 * dengan ARKAS.
 *
 * Prinsip yang disepakati:
 *  - Harga anggaran (`rkas_item.harga_satuan`, `jumlah`, alokasi bulan) TIDAK
 *    diubah otomatis. Yang diperbarui hanya acuan/SSH katalog.
 *  - Tidak ada penghapusan data. Item yang tidak punya padanan hanya ditandai.
 *  - Pemadanan otomatis hanya bila kuncinya kuat: nama ternormalisasi sama
 *    DAN kode rekening sama, serta hasilnya tunggal (tidak ambigu).
 */
class PenyesuaianReferensiService
{
    /** Status per item. */
    public const COCOK = 'cocok';

    public const KATALOG_TAHUN_LAIN = 'katalog_tahun_lain';

    public const TANPA_KATALOG = 'tanpa_katalog';

    public const MANUAL = 'manual';

    /**
     * Status satu baris anggaran terhadap referensi katalog tahun anggaran.
     * Dipakai bersama oleh halaman Penyesuaian Referensi dan lembar kerja
     * (agar keduanya tidak pernah berbeda aturan).
     */
    public static function statusBarang(?KodeBarang $barang, ?int $refTahun): string
    {
        if (! $barang) {
            return self::TANPA_KATALOG;
        }
        if ($barang->tahun === null) {
            return self::MANUAL;
        }
        if ($refTahun === null) {
            return self::COCOK;
        }

        return (int) $barang->tahun === (int) $refTahun ? self::COCOK : self::KATALOG_TAHUN_LAIN;
    }

    /** Label pendek untuk badge di lembar kerja. */
    public static function labelStatus(string $status, ?int $tahunKatalog = null, ?int $refTahun = null): string
    {
        return match ($status) {
            self::COCOK => 'Referensi terbaru'.($tahunKatalog ? ' '.$tahunKatalog : ''),
            self::KATALOG_TAHUN_LAIN => 'Referensi lama'.($tahunKatalog ? ' '.$tahunKatalog : ''),
            self::MANUAL => 'Entri manual',
            default => 'Tanpa katalog',
        };
    }

    public function __construct(protected ?TahunAnggaran $tahun = null) {}

    public function tahun(): TahunAnggaran
    {
        if ($this->tahun) {
            return $this->tahun;
        }

        $aktif = TahunAnggaran::where('is_active', true)->first();
        if ($aktif) {
            return $this->tahun = $aktif;
        }

        return $this->tahun = TahunAnggaran::orderByDesc('tahun')->firstOrFail();
    }

    /**
     * Tahun referensi yang dipakai TA ini.
     */
    public function tahunReferensi(): int
    {
        $ta = $this->tahun();

        return (int) ($ta->referensi_tahun ?: $ta->tahun);
    }

    /**
     * Ringkasan + daftar baris yang perlu diperiksa.
     *
     * @return array{
     *     tahun_anggaran:int,
     *     tahun_referensi:int,
     *     total_item:int,
     *     total_rupiah:float,
     *     ringkasan: array<string, int>,
     *     baris: array<int, array<string, mixed>>
     * }
     */
    public function evaluasi(?string $status = null, ?string $cari = null): array
    {
        $ta = $this->tahun();
        $refTahun = $this->tahunReferensi();

        $items = RkasItem::with(['barang', 'kodeRekening'])
            ->where('tahun_anggaran_id', $ta->id)
            ->orderBy('no_urut')
            ->get();

        // Peta kandidat padanan otomatis: "nama|rekening" => id (hanya unik).
        $peta = $this->petaPadanan($items, $refTahun);

        $ringkasan = [
            self::COCOK => 0,
            self::KATALOG_TAHUN_LAIN => 0,
            self::TANPA_KATALOG => 0,
            self::MANUAL => 0,
            'di_atas_ssh' => 0,
            'ada_padanan_otomatis' => 0,
            'ditandai_tinjau' => 0,
        ];

        $baris = [];

        foreach ($items as $item) {
            $barang = $item->barang;
            $rekening = trim((string) ($item->kodeRekening->kode ?? ''));

            if ($item->kode_barang_id === null || ! $barang) {
                $kodeStatus = self::TANPA_KATALOG;
            } else {
                $kodeStatus = self::statusBarang($barang, $refTahun);
            }

            $batasAtas = (float) ($barang->harga_max ?? 0);
            $diAtasSsh = $batasAtas > 0 && (float) $item->harga_satuan > $batasAtas + 0.009;

            $kunci = $this->kunci($barang->nama ?? '', $rekening);
            // Padanan otomatis hanya dicari untuk item yang masih menunjuk
            // katalog tahun lain. Item tanpa katalog dipilih manual (uraian
            // bebas operator bukan nama resmi katalog).
            $padananOtomatis = $kodeStatus === self::KATALOG_TAHUN_LAIN
                ? ($peta[$kunci] ?? null)
                : null;

            $ringkasan[$kodeStatus]++;
            $ringkasan['di_atas_ssh'] += $diAtasSsh ? 1 : 0;
            $ringkasan['ada_padanan_otomatis'] += $padananOtomatis ? 1 : 0;
            $ringkasan['ditandai_tinjau'] += $item->perlu_tinjau ? 1 : 0;

            $baris[] = [
                'id' => $item->id,
                'no_urut' => $item->no_urut,
                'uraian' => $item->uraian,
                'keterangan_kustom' => $item->keterangan_kustom,
                'rekening' => $rekening,
                'rekening_nama' => $item->kodeRekening->nama ?? '',
                'volume' => (float) $item->volume,
                'satuan' => $item->satuan,
                'harga_satuan' => (float) $item->harga_satuan,
                'jumlah' => (float) $item->jumlah_koreksi,
                'status' => $kodeStatus,
                'kode_barang_id' => $item->kode_barang_id,
                'kode_barang_tahun' => $barang?->tahun !== null ? (int) $barang->tahun : null,
                'kode_barang_nama' => $barang->nama ?? '',
                'harga_acuan' => $barang ? $barang->acuan_efektif : 0.0,
                'batas_atas' => $batasAtas,
                'di_atas_ssh' => $diAtasSsh,
                'padanan_otomatis_id' => $padananOtomatis,
                'perlu_tinjau' => (bool) $item->perlu_tinjau,
                'catatan_referensi' => $item->catatan_referensi,
            ];
        }

        // Filter tampilan
        $baris = collect($baris)
            ->when($status === 'perlu_tindakan', fn (Collection $c) => $c->filter(
                fn (array $r) => in_array($r['status'], [self::KATALOG_TAHUN_LAIN, self::TANPA_KATALOG], true) && ! $r['perlu_tinjau']
            ))
            ->when($status === 'di_atas_ssh', fn (Collection $c) => $c->filter(fn (array $r) => $r['di_atas_ssh']))
            ->when($status === 'ditandai', fn (Collection $c) => $c->filter(fn (array $r) => $r['perlu_tinjau']))
            ->when($cari !== null && trim($cari) !== '', function (Collection $c) use ($cari) {
                $q = Str::lower(trim($cari));

                return $c->filter(fn (array $r) => str_contains(Str::lower($r['uraian'].' '.$r['kode_barang_nama'].' '.$r['rekening']), $q));
            })
            ->values()
            ->all();

        return [
            'tahun_anggaran' => (int) $ta->tahun,
            'tahun_referensi' => $refTahun,
            'total_item' => $items->count(),
            'total_rupiah' => (float) $items->sum(fn (RkasItem $i) => $i->jumlah_koreksi),
            'ringkasan' => $ringkasan,
            'baris' => $baris,
        ];
    }

    /**
     * Kandidat katalog tahun referensi untuk satu item (dipakai modal).
     *
     * Pencarian mengikuti pola live search form tambah anggaran: kata kunci
     * bebas (boleh beberapa kata, urutan bebas, mencocokkan nama / kode barang /
     * kode rekening), selalu dibatasi ke katalog tahun referensi (katalog
     * terbaru). `$hanyaRekening` menyaring ke kode rekening item agar saran yang
     * muncul benar-benar satu rekening belanja.
     *
     * @return array<int, array<string, mixed>>
     */
    public function kandidat(RkasItem $item, int $batas = 20, ?string $cari = null, bool $hanyaRekening = false): array
    {
        return $this->queryKandidat($item, $cari, $hanyaRekening)
            ->limit($batas)
            ->get()
            ->map(fn (KodeBarang $b) => [
                'id' => $b->id,
                'kode' => $b->kode,
                'nama' => $b->nama,
                'satuan' => $b->satuan_default,
                'kode_rekening' => $b->kode_rekening,
                'harga_acuan' => $b->acuan_efektif,
                'batas_atas' => (float) $b->harga_max,
                'rekening_sama' => trim((string) $b->kode_rekening) === trim((string) ($item->kodeRekening->kode ?? '')),
            ])
            ->all();
    }

    /** Jumlah kandidat (tanpa batas) untuk ditampilkan di kepala modal. */
    public function jumlahKandidat(RkasItem $item, ?string $cari = null, bool $hanyaRekening = false): int
    {
        return $this->queryKandidat($item, $cari, $hanyaRekening)->count();
    }

    /**
     * Query dasar kandidat (dipakai kandidat() & jumlahKandidat()).
     *
     * @return Builder<KodeBarang>
     */
    private function queryKandidat(RkasItem $item, ?string $cari, bool $hanyaRekening)
    {
        $refTahun = $this->tahunReferensi();
        $rekening = trim((string) ($item->kodeRekening->kode ?? ''));

        $query = KodeBarang::query()->where('tahun', $refTahun);

        if ($hanyaRekening && $rekening !== '') {
            $query->where('kode_rekening', $rekening);
        }

        $kataKunci = $cari !== null && trim($cari) !== ''
            ? trim($cari)
            : (string) ($item->barang->nama ?? $item->uraian);

        // Pisahkan kata; buang wildcard agar '%'/'_' tidak menjadi pola aneh.
        $kata = collect(preg_split('/\s+/', $kataKunci, -1, PREG_SPLIT_NO_EMPTY))
            ->map(fn ($t) => trim(str_replace(['%', '_'], '', Str::lower($t))))
            ->filter(fn ($t) => mb_strlen($t) >= 2)
            ->take(6)
            ->values();

        if ($kata->isNotEmpty()) {
            // AND antar kata, OR antar kolom: semua kata harus muncul.
            $query->where(function ($q) use ($kata) {
                foreach ($kata as $t) {
                    $q->where(function ($w) use ($t) {
                        $w->whereRaw('LOWER(nama) LIKE ?', ['%'.$t.'%'])
                            ->orWhereRaw('LOWER(kode) LIKE ?', ['%'.$t.'%'])
                            ->orWhere('kode_rekening', 'like', '%'.$t.'%');
                    });
                }
            });
        }

        // Rekening item lebih dulu, lalu yang berawalan kata kunci pertama.
        $utama = (string) ($kata->first() ?? '');
        $query->orderByRaw('CASE WHEN kode_rekening = ? THEN 0 ELSE 1 END', [$rekening]);
        if ($utama !== '') {
            $query->orderByRaw(
                'CASE WHEN LOWER(nama) LIKE ? THEN 0 WHEN LOWER(nama) LIKE ? THEN 1 ELSE 2 END',
                [$utama.'%', '% '.$utama.'%']
            );
        }

        return $query->orderBy('nama')->orderBy('id');
    }

    /**
     * Padankan item ke katalog tahun referensi.
     *
     * Harga anggaran operator tidak diubah kecuali $sesuaikanHarga = true
     * (dipakai tombol "Pakai acuan" pada baris di atas batas atas SSH).
     *
     * Uraian, keterangan khusus, dan volume tidak pernah diubah kecuali operator
     * mencentang $sesuaikanUraian = true (default mati): uraian diganti nama
     * katalog dan satuan diganti satuan katalog, termasuk satuan pada alokasi
     * bulan agar lembar kerja tetap konsisten.
     */
    public function padankan(
        RkasItem $item,
        int $kodeBarangId,
        bool $sesuaikanHarga = false,
        bool $sesuaikanUraian = false,
    ): array {
        $barang = KodeBarang::findOrFail($kodeBarangId);
        $sebelum = [
            'kode_barang_id' => $item->kode_barang_id,
            'kode_barang_tahun' => $item->barang?->tahun,
            'uraian' => $item->uraian,
            'satuan' => $item->satuan,
            'harga_satuan' => (float) $item->harga_satuan,
            'harga_satuan_arkas' => (float) $item->harga_satuan_arkas,
        ];

        $item->kode_barang_id = $barang->id;
        $item->harga_satuan_arkas = $barang->acuan_efektif;

        $hargaBaru = null;
        if ($sesuaikanHarga) {
            $kandidatHarga = $barang->acuan_efektif;
            if ($kandidatHarga > 0) {
                $hargaBaru = $kandidatHarga;
                $item->harga_satuan = $hargaBaru;
                $item->jumlah = round((float) $item->volume * $hargaBaru, 2);
            }
        }

        $satuanBaru = null;
        if ($sesuaikanUraian) {
            $namaBaru = trim((string) $barang->nama);
            if ($namaBaru !== '') {
                $item->uraian = mb_substr($namaBaru, 0, 500);
            }

            $kandidatSatuan = trim((string) $barang->satuan_default);
            if ($kandidatSatuan !== '') {
                $satuanBaru = $kandidatSatuan;
                $item->satuan = $satuanBaru;
            }
        }

        // Sudah dipadankan = tidak perlu ditinjau lagi.
        $item->perlu_tinjau = false;
        $item->catatan_referensi = null;
        $item->save();

        if ($hargaBaru !== null || $satuanBaru !== null) {
            foreach ($item->alokasiBulan as $alokasi) {
                $berubah = false;
                if ($hargaBaru !== null) {
                    $alokasi->jumlah = round((float) $alokasi->volume * $hargaBaru, 2);
                    $berubah = true;
                }
                if ($satuanBaru !== null && $alokasi->satuan !== $satuanBaru) {
                    $alokasi->satuan = $satuanBaru;
                    $berubah = true;
                }
                if ($berubah) {
                    $alokasi->save();
                }
            }
        }

        return [
            'sebelum' => $sebelum,
            'sesudah' => [
                'kode_barang_id' => $item->kode_barang_id,
                'kode_barang_tahun' => $barang->tahun,
                'uraian' => $item->uraian,
                'satuan' => $item->satuan,
                'harga_satuan' => (float) $item->harga_satuan,
                'harga_satuan_arkas' => (float) $item->harga_satuan_arkas,
            ],
            'sesuaikan_harga' => $sesuaikanHarga,
            'sesuaikan_uraian' => $sesuaikanUraian,
        ];
    }

    /**
     * Tandai item "diperiksa & dipertahankan apa adanya".
     */
    public function tandaiTinjau(RkasItem $item, ?string $catatan = null): void
    {
        $item->perlu_tinjau = true;
        $item->catatan_referensi = $catatan !== null ? mb_substr($catatan, 0, 255) : null;
        $item->save();
    }

    /**
     * Lepas tautan katalog (item tetap ada, hanya tidak terhubung katalog).
     */
    public function lepaskanKatalog(RkasItem $item): void
    {
        $item->kode_barang_id = null;
        $item->harga_satuan_arkas = 0;
        $item->save();
    }

    /**
     * Pratinjau pemadanan massal: hanya padanan tunggal (nama + rekening sama).
     *
     * @return array{jumlah:int, dampak:float, baris: array<int, array<string, mixed>>}
     */
    public function pratinjauPadananMassal(): array
    {
        $ta = $this->tahun();
        $refTahun = $this->tahunReferensi();

        $items = RkasItem::with(['barang', 'kodeRekening'])
            ->where('tahun_anggaran_id', $ta->id)
            ->where('perlu_tinjau', false)
            ->get()
            ->filter(fn (RkasItem $i) => $i->barang
                && $i->barang->tahun !== null
                && (int) $i->barang->tahun !== $refTahun);

        $peta = $this->petaPadanan($items, $refTahun);

        $baris = [];
        $dampak = 0.0;

        foreach ($items as $item) {
            $kunci = $this->kunci((string) ($item->barang->nama ?? ''), trim((string) ($item->kodeRekening->kode ?? '')));
            $idBaru = $peta[$kunci] ?? null;
            if (! $idBaru) {
                continue;
            }

            $baru = KodeBarang::find($idBaru);
            if (! $baru) {
                continue;
            }

            $baris[] = [
                'id' => $item->id,
                'uraian' => $item->uraian,
                'kode_barang_id' => $idBaru,
                'nama_baru' => $baru->nama,
                'acuan_lama' => (float) $item->harga_satuan_arkas,
                'acuan_baru' => $baru->acuan_efektif,
            ];
            $dampak += $baru->acuan_efektif - (float) $item->harga_satuan_arkas;
        }

        return ['jumlah' => count($baris), 'dampak' => round($dampak, 2), 'baris' => $baris];
    }

    /**
     * Terapkan pemadanan massal (idempoten).
     *
     * @return array{jumlah:int, dampak:float, baris: array<int, array<string, mixed>>}
     */
    public function terapkanPadananMassal(): array
    {
        $pratinjau = $this->pratinjauPadananMassal();

        foreach ($pratinjau['baris'] as $row) {
            $item = RkasItem::find($row['id']);
            if (! $item) {
                continue;
            }
            $this->padankan($item, (int) $row['kode_barang_id'], false);
        }

        return $pratinjau;
    }

    /**
     * Peta "nama|rekening" => id katalog tahun referensi (hanya yang tunggal).
     *
     * @param  Collection<int, RkasItem>  $items
     * @return array<string, int>
     */
    protected function petaPadanan(Collection $items, int $refTahun): array
    {
        $rekening = $items
            ->map(fn (RkasItem $i) => trim((string) ($i->kodeRekening->kode ?? '')))
            ->filter()
            ->unique()
            ->values();

        if ($rekening->isEmpty()) {
            return [];
        }

        $peta = [];
        $ganda = [];

        KodeBarang::query()
            ->where('tahun', $refTahun)
            ->whereIn('kode_rekening', $rekening->all())
            ->select(['id', 'nama', 'kode_rekening'])
            ->chunk(2000, function ($rows) use (&$peta, &$ganda) {
                foreach ($rows as $row) {
                    $kunci = $this->kunci((string) $row->nama, (string) $row->kode_rekening);
                    if (isset($peta[$kunci])) {
                        $ganda[$kunci] = true;

                        continue;
                    }
                    $peta[$kunci] = (int) $row->id;
                }
            });

        foreach (array_keys($ganda) as $kunci) {
            unset($peta[$kunci]);
        }

        return $peta;
    }

    protected function kunci(string $nama, string $rekening): string
    {
        return Str::lower(Str::squish($nama)).'|'.trim($rekening);
    }
}
