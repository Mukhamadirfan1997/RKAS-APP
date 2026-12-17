<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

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
            // Detail kegagalan yang sudah disanitasi. `pesan` sengaja tetap
            // umum; teknisi melihat sebabnya lewat tiga kunci di bawah ini.
            'penyebab_ringkas' => null,
            'langkah_ringkas' => [],
            'error_ringkas' => null,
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
            // Raw error tetap hanya di laravel.log. Ke halaman pengguna kirim
            // versi bersih + langkah yang bisa dilakukan sendiri.
            Log::warning('Snapshot ARKAS gagal dibuat', ['error' => $gagalSnapshot]);
            $status = array_merge($status, self::ringkasKesalahan($gagalSnapshot));

            return $this->tutup(
                $status,
                self::STATUS_GAGAL,
                'Snapshot ARKAS gagal dibuat. Data RKAS tidak diubah. Buka Pengaturan → Sinkron ARKAS untuk mencoba lagi.'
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
            // Pesan mentah (lengkap) tetap hanya di laravel.log untuk teknisi.
            // Halaman pengguna menerima versi bersih + langkah yang bisa
            // dilakukan sendiri, tanpa path/kunci/query/stack trace.
            Log::warning('Sinkron otomatis ARKAS gagal', ['error' => $e->getMessage()]);
            $status = array_merge($status, self::ringkasKesalahan($e->getMessage()));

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

        // Detail kegagalan hanya boleh tampil pada status gagal. Bila putaran
        // berikutnya sukses/dilewati, hapus agar banner lama tidak menyesatkan.
        if ($kode !== self::STATUS_GAGAL) {
            $status['penyebab_ringkas'] = null;
            $status['langkah_ringkas'] = [];
            $status['error_ringkas'] = null;
        }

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
     * Ubah pesan galat mentah menjadi penjelasan singkat untuk operator awam.
     *
     * Pesan asli sengaja tidak dikirim ke halaman: teknisi membacanya lengkap
     * di `laravel.log`. Yang dikirim hanya tiga kunci di bawah ini, sudah
     * disanitasi (tanpa path, kunci/token, query SQL, stack trace, atau email).
     *
     * @return array{penyebab_ringkas:string,langkah_ringkas:array<int,string>,error_ringkas:string}
     */
    public static function ringkasKesalahan(string $mentah): array
    {
        $mentah = trim(str_replace(["\r\n", "\r"], "\n", $mentah));

        // Potongan yang berguna diambil SEBELUM teks dibersihkan, supaya tidak
        // ikut terbuang bersama query SQL atau stack trace.
        $fragmen = [];
        $polaBerguna = [
            '/no such column:\s*[A-Za-z0-9_.]+/i',
            '/no such table:\s*[A-Za-z0-9_.]+/i',
            '/has no column named\s*[A-Za-z0-9_.]+/i',
            '/database (?:table )?is locked/i',
            '/unable to open database file/i',
            '/file is not a database/i',
            '/disk I\/O error/i',
            '/could not find driver/i',
            '/no such file or directory/i',
        ];
        foreach ($polaBerguna as $pola) {
            if (preg_match($pola, $mentah, $cocok)) {
                $fragmen[] = trim($cocok[0]);
            }
        }
        $fragmen = array_values(array_unique($fragmen));

        $ringkas = self::sanitasiPesan($mentah);
        if ($fragmen !== []) {
            $ringkas = implode(' · ', $fragmen);
        }
        if ($ringkas === '') {
            $ringkas = 'Kesalahan tidak dikenal (detail ada di log aplikasi).';
        }

        [$penyebab, $langkah] = self::klasifikasikanKesalahan($mentah);

        return [
            'penyebab_ringkas' => $penyebab,
            'langkah_ringkas' => $langkah,
            'error_ringkas' => Str::limit($ringkas, 240),
        ];
    }

    /**
     * Bersihkan teks mentah dari informasi yang tidak boleh tampil di UI.
     */
    private static function sanitasiPesan(string $mentah): string
    {
        $teks = $mentah;

        // Query SQL dan stack trace sering memuat path, kunci, dan struktur
        // tabel — buang lebih dulu sebelum pola lain dijalankan.
        $teks = preg_replace('/\(SQL:\s.*\)/is', '', $teks) ?? $teks;
        $teks = preg_replace('/\bSQL:\s*[^\n]+/i', '', $teks) ?? $teks;
        $teks = preg_replace('/Stack trace:[\s\S]*/i', '', $teks) ?? $teks;
        $teks = preg_replace('/^#\d+\s+[^\n]+/m', '', $teks) ?? $teks;

        // Kunci/token/sandi dan PRAGMA key tidak boleh sampai ke halaman.
        $teks = preg_replace('/PRAGMA\s+key[^\s,;)]*/i', '[kunci disembunyikan]', $teks) ?? $teks;
        $teks = preg_replace(
            '/([A-Za-z_]*(?:password|sandi|token|secret|api[_-]?key|private[_-]?key)[A-Za-z_]*)\s*[:=]\s*[^\s,;)]+/i',
            '$1=[disembunyikan]',
            $teks
        ) ?? $teks;

        // Path absolut Windows/Unix dan alamat email pengguna.
        $teks = preg_replace('#[A-Za-z]:\\\\[^\s,;]+#', '[berkas]', $teks) ?? $teks;
        $teks = preg_replace('#/(?:Users|home|var|tmp|root|opt|mnt|AppData|storage)/[^\s,;]+#i', '[berkas]', $teks) ?? $teks;
        $teks = preg_replace('/[\w.+-]+@[\w.-]+\.[A-Za-z]{2,}/', '[email]', $teks) ?? $teks;

        $teks = preg_replace('/\s+/', ' ', $teks) ?? $teks;

        return trim($teks, " \t\n\r\0\x0B:.-");
    }

    /**
     * Petakan potongan teknis ke penyebab berbahasa awam + 1-3 langkah.
     *
     * @return array{0:string,1:array<int,string>}
     */
    private static function klasifikasikanKesalahan(string $mentah): array
    {
        $teks = strtolower($mentah);
        $mengandung = static fn (string $kunci): bool => str_contains($teks, $kunci);

        if ($mengandung('no such column') || $mengandung('no such table') || $mengandung('has no column named')) {
            return [
                'Versi KARSA dan salinan referensi ARKAS belum cocok. KARSA yang lebih baru mencari kolom yang belum ada di salinan lama.',
                [
                    'Tutup KARSA sepenuhnya, lalu buka kembali agar salinan referensi dibuat ulang otomatis.',
                    'Buka Pengaturan → Sinkron ARKAS, lalu klik Buat/Perbarui Snapshot ARKAS.',
                    'Bila masih gagal, sertakan Detail teknis di bawah saat melapor.',
                ],
            ];
        }

        if ($mengandung('database is locked') || $mengandung('database table is locked') || $mengandung('sql_busy')) {
            return [
                'Berkas ARKAS sedang dipakai aplikasi lain, jadi salinan referensi tidak bisa dibuat.',
                [
                    'Tutup ARKAS dan KARSA sepenuhnya, termasuk ikon yang masih tersisa di taskbar.',
                    'Buka KARSA kembali dan tunggu sampai sinkron otomatis selesai.',
                    'Bila perlu, klik Buat/Perbarui Snapshot ARKAS di halaman Sinkron ARKAS.',
                ],
            ];
        }

        // Diperiksa lebih dulu: galat berkas pemasangan juga memuat frasa
        // "No such file or directory", tetapi langkah perbaikannya berbeda.
        if ($mengandung('file_get_contents') || $mengandung('failed to open stream') || $mengandung('composer.json') || $mengandung('manifest.json')) {
            return [
                'Sebagian berkas pemasangan KARSA belum lengkap, sehingga pembacaan referensi terhenti.',
                [
                    'Tutup KARSA, lalu jalankan installer KARSA yang sama sekali lagi untuk memperbaiki pemasangan.',
                    'Buka KARSA kembali dan periksa halaman Sinkron ARKAS.',
                ],
            ];
        }

        if ($mengandung('unable to open database file') || $mengandung('no such file or directory') || $mengandung('sql_cantopen')) {
            return [
                'Berkas referensi ARKAS belum bisa dibaca dari komputer ini.',
                [
                    'Pastikan ARKAS sudah pernah dibuka di komputer ini sehingga referensinya tersimpan.',
                    'Buka KARSA kembali, lalu periksa halaman Sinkron ARKAS.',
                    'Bila ARKAS baru di-update, klik Buat/Perbarui Snapshot ARKAS.',
                ],
            ];
        }

        if ($mengandung('file is not a database') || $mengandung('sql_notadb') || $mengandung('pragma key') || $mengandung('kunci') || $mengandung('cipher')) {
            return [
                'Kunci untuk membaca referensi ARKAS tidak cocok, misalnya karena ARKAS baru saja di-update.',
                [
                    'Buka ARKAS sekali sampai normal, lalu tutup kembali.',
                    'Buka KARSA dan klik Buat/Perbarui Snapshot ARKAS.',
                    'Hubungi teknisi bila masih gagal, sertakan Detail teknis di bawah.',
                ],
            ];
        }

        if ($mengandung('could not find driver') || $mengandung('sqlstate')) {
            return [
                'Koneksi ke basis data KARSA terganggu saat membaca referensi ARKAS.',
                [
                    'Tutup KARSA sepenuhnya, lalu buka lagi.',
                    'Buka Pengaturan → Sinkron ARKAS dan coba Buat/Perbarui Snapshot.',
                ],
            ];
        }

        return [
            'Ada kendala saat KARSA membaca referensi ARKAS. Data RKAS Anda tidak diubah.',
            [
                'Tutup KARSA sepenuhnya, lalu buka kembali.',
                'Buka Pengaturan → Sinkron ARKAS dan klik Buat/Perbarui Snapshot ARKAS.',
                'Bila masih gagal, sertakan Detail teknis di bawah saat melapor.',
            ],
        ];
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
