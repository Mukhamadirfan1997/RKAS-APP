<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * Sinkronisasi master dari ARKAS secara otomatis saat aplikasi dibuka.
 *
 * Alur nyata:
 * 1. Peluncur desktop (src-tauri/src/lib.rs) mendeteksi perubahan `arkas.db`,
 *    membuat snapshot baru bila perlu, lalu memanggil
 *    `php artisan arkas:sinkron-otomatis`.
 * 2. Kelas ini memutuskan AMAN atau TIDAKNYA menerapkan snapshot itu:
 *    hanya diterapkan bila tahun referensi ARKAS sama dengan tahun referensi
 *    Tahun Anggaran aktif KARSA. Bila ARKAS lebih baru, data tidak ditimpa dan
 *    statusnya ditandai `perlu_perhatian` supaya tampil sebagai banner.
 * 3. Setelah sinkron, referensi yang sudah tidak ada di ARKAS dan tidak dipakai
 *    item RKAS dibersihkan (lihat ArkasMasterSyncService::bersihkanReferensiUsang).
 *
 * Seluruh keputusan & hasilnya dicatat di `storage/app/arkas-auto.json` agar
 * bisa ditampilkan di halaman Pengaturan tanpa membaca log.
 */
class ArkasAutoSyncService
{
    public const STATUS_BELUM = 'belum_pernah';

    public const STATUS_SUKSES = 'sukses';

    public const STATUS_DILEWATI = 'dilewati';

    public const STATUS_PERHATIAN = 'perlu_perhatian';

    public const STATUS_GAGAL = 'gagal';

    public function __construct(private ArkasMasterSyncService $sinkron) {}

    public function path(): string
    {
        $dikonfigurasi = config('karsa.arkas_auto.berkas');
        if (is_string($dikonfigurasi) && trim($dikonfigurasi) !== '') {
            return $dikonfigurasi;
        }

        return storage_path('app/arkas-auto.json');
    }

    /**
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $default = [
            'aktif' => true,
            'status' => self::STATUS_BELUM,
            'pesan' => 'Sinkron otomatis belum pernah dijalankan.',
            'terakhir_jalankan' => null,
            'terakhir_sukses' => null,
            'tahun_referensi' => null,
            'tahun_aktif_karsa' => null,
            'tahun_terdeteksi' => null,
            'sumber_mtime' => null,
            'sumber_size' => null,
            'hasil' => null,
            'bersih' => null,
        ];

        if (! is_file($this->path())) {
            return $default;
        }

        $isi = json_decode((string) @file_get_contents($this->path()), true);
        if (! is_array($isi)) {
            return $default;
        }

        return array_merge($default, $isi);
    }

    public function aktif(): bool
    {
        return (bool) ($this->status()['aktif'] ?? true);
    }

    /**
     * @return array<string, mixed>
     */
    public function setAktif(bool $aktif): array
    {
        $status = $this->status();
        $status['aktif'] = $aktif;
        $status['pesan'] = $aktif
            ? 'Sinkron otomatis dinyalakan. KARSA akan mengambil referensi ARKAS saat aplikasi dibuka.'
            : 'Sinkron otomatis dimatikan. Gunakan tombol Sinkronkan Master dari ARKAS bila diperlukan.';
        $this->simpan($status);

        return $status;
    }

    /**
     * @param  array{mtime?:int|null,size?:int|null,snapshot_gagal?:string|null}  $jejak
     * @return array<string, mixed>
     */
    public function jalankan(bool $paksa = false, bool $bersihkan = true, array $jejak = []): array
    {
        $status = $this->status();
        $status['terakhir_jalankan'] = now()->toDateTimeString();
        $status['tahun_aktif_karsa'] = $this->sinkron->tahunAktifKarsa();

        if (isset($jejak['mtime']) && $jejak['mtime'] !== null) {
            $status['sumber_mtime'] = (int) $jejak['mtime'];
        }
        if (isset($jejak['size']) && $jejak['size'] !== null) {
            $status['sumber_size'] = (int) $jejak['size'];
        }

        if (! ($status['aktif'] ?? true) && ! $paksa) {
            return $this->tutup($status, self::STATUS_DILEWATI, 'Sinkron otomatis dimatikan di Pengaturan.');
        }

        $gagalSnapshot = trim((string) ($jejak['snapshot_gagal'] ?? ''));
        if ($gagalSnapshot !== '') {
            return $this->tutup(
                $status,
                self::STATUS_GAGAL,
                'Snapshot ARKAS gagal dibuat, data tidak diubah: '.$gagalSnapshot
            );
        }

        if (! $this->sinkron->snapshotAda()) {
            return $this->tutup(
                $status,
                self::STATUS_DILEWATI,
                'Snapshot ARKAS belum tersedia. Pastikan ARKAS terpasang di komputer ini, atau buat snapshot manual dari halaman Sinkron ARKAS.'
            );
        }

        try {
            $terdeteksi = $this->sinkron->tahunReferensiTerdeteksi();
            $status['tahun_terdeteksi'] = $terdeteksi;

            if ($terdeteksi === null) {
                return $this->tutup($status, self::STATUS_DILEWATI, 'Snapshot ARKAS tidak memuat tahun referensi yang bisa dipakai.');
            }

            $tahunAktif = $this->tahunReferensiAktifKarsa();
            if ($tahunAktif === null) {
                return $this->tutup($status, self::STATUS_DILEWATI, 'Belum ada Tahun Anggaran di KARSA. Sinkron otomatis menunggu tahun anggaran dibuat.');
            }

            if (! $paksa && $terdeteksi > $tahunAktif) {
                return $this->tutup(
                    $status,
                    self::STATUS_PERHATIAN,
                    "ARKAS memiliki referensi tahun {$terdeteksi}, sedangkan Tahun Anggaran aktif KARSA baru {$tahunAktif}. "
                    .'Data tidak diubah. Buat/aktifkan Tahun Anggaran '.$terdeteksi.' lebih dulu, lalu buka ulang aplikasi.'
                );
            }

            if (! $paksa && $terdeteksi !== $tahunAktif) {
                return $this->tutup(
                    $status,
                    self::STATUS_DILEWATI,
                    "Referensi ARKAS yang tersedia tahun {$terdeteksi}, bukan tahun referensi Tahun Anggaran aktif ({$tahunAktif}). Data tidak diubah agar RKAS lama tetap utuh."
                );
            }

            $status['tahun_referensi'] = $terdeteksi;
            $status['hasil'] = $this->sinkron->sinkronkan($terdeteksi, ArkasMasterSyncService::SUMBER_DANA_DEFAULT, true);

            if ($bersihkan) {
                // Cadangkan dulu: pembersihan hanya membuang baris yang tidak
                // dipakai item RKAS, tetapi backup membuat tindakan ini dapat
                // dibatalkan sepenuhnya bila operator menganggapnya keliru.
                $status['backup'] = $this->cadangkanSebelumBersih($terdeteksi);
                $status['bersih'] = $this->sinkron->bersihkanReferensiUsang($terdeteksi);
            }

            $status['terakhir_sukses'] = $status['terakhir_jalankan'];

            return $this->tutup($status, self::STATUS_SUKSES, $this->pesanSukses($status));
        } catch (\Throwable $e) {
            Log::warning('Sinkron otomatis ARKAS gagal', ['error' => $e->getMessage()]);

            return $this->tutup(
                $status,
                self::STATUS_GAGAL,
                'Sinkron otomatis gagal dan data RKAS tidak diubah. Buka Pengaturan → Sinkron ARKAS untuk mencoba manual.'
            );
        }
    }

    /**
     * Cadangan zip sebelum pembersihan referensi usang. Kegagalan pencadangan
     * tidak membatalkan sinkron (master sudah ter-update), tetapi dicatat agar
     * operator tahu bila tidak ada titik kembali.
     */
    public function cadangkanSebelumBersih(int $tahun): ?string
    {
        if (app()->environment('testing')) {
            return null;
        }

        try {
            $nama = 'rkas-sebelum-bersih-arkas-'.$tahun.'-'.now()->format('Ymd_His').'.zip';

            return basename(BackupService::createNamedBackup($nama));
        } catch (\Throwable $e) {
            Log::warning('Gagal membuat cadangan sebelum membersihkan referensi ARKAS', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Tahun anggaran yang sedang dipakai KARSA (dasar penentuan tahun referensi).
     */
    public function tahunReferensiAktifKarsa(): ?int
    {
        return $this->sinkron->tahunAktifKarsa();
    }

    /**
     * @param  array<string, mixed>  $status
     * @return array<string, mixed>
     */
    private function tutup(array $status, string $kode, string $pesan): array
    {
        $status['status'] = $kode;
        $status['pesan'] = $pesan;
        $this->simpan($status);

        return $status;
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function pesanSukses(array $status): string
    {
        $tahun = $status['tahun_referensi'];
        $hasil = $status['hasil'] ?? [];
        $bagian = [];

        foreach (['program' => 'kegiatan', 'rekening' => 'rekening', 'barang' => 'barang'] as $kunci => $label) {
            $baru = (int) ($hasil[$kunci]['baru'] ?? 0);
            $ubah = (int) ($hasil[$kunci]['diperbarui'] ?? 0);
            if ($baru > 0 || $ubah > 0) {
                $bagian[] = "{$label} +{$baru}/~{$ubah}";
            }
        }

        $pesan = "Sinkron otomatis selesai memakai referensi ARKAS {$tahun}.";
        if ($bagian !== []) {
            $pesan .= ' '.implode(', ', $bagian).'.';
        } else {
            $pesan .= ' Tidak ada perubahan pada master.';
        }

        $bersih = $status['bersih'] ?? [];
        $dihapus = (int) ($bersih['program'] ?? 0) + (int) ($bersih['rekening'] ?? 0) + (int) ($bersih['barang'] ?? 0);
        if ($dihapus > 0) {
            $pesan .= " Referensi usang yang tidak dipakai dibersihkan: {$dihapus} baris.";
        }
        if ((int) ($bersih['dilewati_dipakai'] ?? 0) > 0) {
            $pesan .= ' '.((int) $bersih['dilewati_dipakai']).' baris usang masih dipakai item RKAS dan tidak dihapus.';
        }

        return $pesan;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function simpan(array $data): void
    {
        $berkas = $this->path();
        $folder = dirname($berkas);
        if (! is_dir($folder)) {
            @mkdir($folder, 0775, true);
        }

        $sementara = $berkas.'.tmp';
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            return;
        }

        if (@file_put_contents($sementara, $json) !== false) {
            @rename($sementara, $berkas);
        }
    }
}
