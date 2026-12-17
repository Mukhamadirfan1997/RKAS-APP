# Changelog KARSA — Kertas Anggaran Sekolah

Semua perubahan penting aplikasi dicatat di sini. Versi terbaru di paling atas.

## [1.9.5] - 2026-12-17

### Diperbaiki
- **Sinkronisasi ARKAS otomatis tidak lagi memakai salinan referensi lama setelah KARSA diperbarui.**
  - Salinan ARKAS dibuat ulang bukan hanya saat `arkas.db` berubah, tetapi juga saat **versi KARSA** atau **format salinan** berubah. Jejak lama yang belum memuat informasi versi otomatis dianggap kedaluwarsa.
  - Alasan pembuatan ulang dicatat jelas di log, termasuk kasus operator memperbarui KARSA lompat versi sementara ARKAS sendiri tidak berubah.
- **Pesan gagal sinkron ARKAS kini ramah dan aman untuk operator.**
  - Banner dan halaman Sinkron ARKAS menampilkan penyebab singkat, langkah perbaikan, serta detail teknis yang sudah disanitasi (tanpa path, kata sandi/token, kueri SQL, jejak tumpukan, atau alamat email).
  - Pesan galat lengkap tetap tersimpan di log aplikasi untuk teknisi. Data RKAS tidak diubah saat sinkron gagal maupun saat salinan dibuat ulang.

### Catatan
- **Pembaruan otomatis tetap memakai satu dialog konfirmasi.** Di Dashboard atau Tentang, tekan **“Perbarui Sekarang”**, setujui dialog, lalu KARSA mengunduh dan memverifikasi paket, menutup server internal, memasang pembaruan senyap, dan membuka kembali aplikasi dengan versi baru. Bila pembaruan otomatis gagal, tautan **“Unduh manual”** tetap tersedia.

## [1.9.4] - 2026-12-08

### Ditambahkan
- **Opsi menyesuaikan uraian & satuan saat memadankan katalog** di halaman *Penyesuaian Referensi*.
  - Di modal **Cari padanan** ada centang **"Sesuaikan juga uraian & satuan dengan katalog"** yang **mati secara bawaan**, sehingga tulisan operator tetap aman bila tidak dicentang.
  - Bila dicentang: uraian item diganti nama katalog, satuan item dan satuan alokasi 12 bulan mengikuti satuan katalog. **Keterangan khusus, volume, dan harga anggaran tidak diubah**.
  - Sebelum dikirim muncul konfirmasi, dan perubahan uraian lama → baru dicatat di Audit Log agar bisa ditelusuri.

### Catatan
- Padanan massal ("Terapkan padanan otomatis") sengaja tetap **tidak** mengubah uraian; opsi ini hanya berlaku untuk padanan per baris yang dipilih operator.

## [1.9.3] - 2026-12-05

### Ditambahkan
- **Sinkronisasi ARKAS otomatis saat aplikasi dibuka** - tidak perlu lagi menekan tombol "Sinkronkan" setiap kali referensi ARKAS berubah.
  - Aplikasi memeriksa berkas `arkas.db` (tanggal ubah + ukuran). Bila tidak berubah, tidak ada yang dikerjakan; bila berubah, snapshot referensi dibuat ulang (hanya tabel master, bukan data pengguna ARKAS) lalu diterapkan ke master KARSA.
  - Perilaku ini bisa dimatikan kapan saja lewat **Pengaturan > Sinkron ARKAS > Sinkron otomatis**.
- **Pembersihan referensi usang yang aman** - setelah sinkron, baris kegiatan/rekening/barang yang **sudah tidak ada di ARKAS dan belum dipakai anggaran** dibersihkan otomatis. Baris yang masih dipakai item RKAS **tidak pernah dihapus**, hanya ditandai untuk ditinjau di halaman Penyesuaian Referensi. Cadangan database (`.zip`) dibuat lebih dulu dan setiap pembersihan dicatat di Audit Log.
- **Banner status ARKAS** di Dashboard dan halaman Master Data: referensi terbaru sudah dipakai, belum bisa dinilai, atau ARKAS memiliki referensi tahun yang lebih baru.
- **Master Barang langsung menampilkan katalog tahun anggaran aktif** (bawaan), dengan pilihan "Semua Tahun" dan "Entri manual". Saringan tahun ikut menampilkan entri manual sekolah, sama seperti pilihan pada form Tambah Anggaran.
- **Perlindungan hapus Master Data** - kegiatan/rekening/barang yang masih dipakai item RKAS menolak dihapus dengan pesan jelas.

### Catatan
- Bila ARKAS memiliki referensi tahun yang lebih baru daripada Tahun Anggaran aktif, KARSA **tidak** menimpa data. Muncul peringatan agar operator membuat/mengaktifkan Tahun Anggaran yang sesuai lebih dulu.
- Nama kegiatan dan rekening kini **mengikuti tulisan ARKAS** (contoh: kegiatan `03.01.01` tertulis "Pelaksanaan Pendaftaran Murid Baru (PMB)"), bukan penyeragaman istilah sendiri.
- Data anggaran yang sudah diinput (`rkas_item`, alokasi 12 bulan) tidak pernah diubah oleh sinkronisasi maupun pembersihan.

## [1.9.2] - 2026-12-04

### Ditambahkan
- **Filter tahun pada Master Data > Barang** - pilih "Semua Tahun", "Katalog 2026", "Katalog 2027", atau "Entri manual" (barang ketikan sekolah yang berlaku semua tahun). Tiap baris menampilkan chip asal referensinya.
- **Status referensi per baris di Lembar Kerja** - di atas tabel muncul ringkasan "Terbaru / Referensi lama / Tanpa katalog / Manual / Sudah ditinjau", dan setiap baris anggaran diberi chip: hijau *Referensi terbaru*, amber *Referensi lama* (bisa diklik langsung menuju Penyesuaian Referensi), biru *Sudah ditinjau*, abu *Entri manual* / *Tanpa katalog*.
- **Pencarian pada modal "Cari padanan"** - kolom ketik bebas (nama barang, kode barang, atau kode rekening; beberapa kata dengan urutan bebas) dan centang **"Hanya rekening <kode item>"** yang aktif secara bawaan, sehingga saran yang muncul memang satu rekening belanja. Bila rekening item belum punya katalog tahun referensi, saringan otomatis dibuka ke semua rekening disertai catatan - tidak ada data yang diubah.

### Catatan
- Lembar kerja tahun anggaran yang belum punya anggaran menampilkan pesan "Belum ada anggaran diinput pada tahun ini", bukan lagi "semua sudah sesuai".

## [1.9.1] - 2026-12-03

### Ditambahkan
- **Referensi katalog per tahun anggaran** - katalog barang sekarang menyimpan tahun referensi, sehingga harga acuan/SSH item tahun lama tidak ikut berubah saat referensi tahun baru masuk. Entri manual sekolah tetap berlaku untuk semua tahun.
- **Halaman Penyesuaian Referensi** (menu profil > Kerja Harian) - melihat item yang belum cocok dengan katalog tahun anggaran aktif, mencari padanan, memakai harga acuan baru, menandai item yang sengaja dipertahankan, atau melepas tautan katalog. Tersedia **padanan massal** dengan pratinjau dan backup otomatis.
- **Laporan Kesesuaian Referensi** dalam bentuk PDF dan Excel.

### Catatan
- Harga anggaran yang sudah diinput **tidak pernah** diubah diam-diam: hanya berubah bila operator menekan "Pakai acuan". Ketidakcocokan referensi bersifat peringatan dan **tidak memblokir pengesahan RKAS**.
## [1.9.0] - 2026-12-02

### Ditambahkan
- **Sinkronisasi Master dari ARKAS** (Pengaturan > Sinkron ARKAS) - KARSA dapat memperbarui referensi **kegiatan, kode rekening, dan katalog barang** dari aplikasi ARKAS yang sudah terpasang di komputer sekolah, agar tidak ketinggalan referensi terbaru.
  - Berkas `arkas.db` milik ARKAS **tidak pernah dibuka langsung atau diubah**. Aplikasi menyalinnya sementara, membaca **hanya tabel referensi/master**, lalu menyimpan salinan bersih (snapshot) di folder data KARSA.
  - Tombol **Buat/Perbarui Snapshot ARKAS**, **Pratinjau** (melihat jumlah yang akan berubah sebelum menerapkan), dan **Sinkronkan**.
  - Sifat sinkron **aman**: hanya **menambah dan memperbarui**, tidak pernah menghapus. Barang custom sekolah dan referensi dari Dinas tetap utuh; data anggaran RKAS yang sudah diinput tidak disentuh.
  - Bila tahun referensi ARKAS berbeda dari Tahun Anggaran aktif di KARSA, penerapan **ditolak** sampai operator mencentang konfirmasi tahun - mencegah referensi tahun lain menimpa data secara diam-diam.
  - Setiap sinkronisasi dicatat di Audit Log (`arkas.sinkron`).

### Catatan
- Fitur ini hanya tersedia di aplikasi desktop (butuh akses ke `arkas.db`). Saat dibuka lewat browser/LAN, halaman menampilkan penjelasan dan tombol aplikasi dinonaktifkan.
## [1.8.0] - 2026-11-25

### Ditambahkan
- **Mode akses LAN** — komputer lain di jaringan sekolah dapat membuka KARSA lewat browser (alamat LAN + tombol salin, aturan firewall sekali klik, pembatasan hanya subnet jaringan sekolah). Bisa dinyalakan/dimatikan dari halaman **Tentang**.
- **Halaman Tentang menampilkan 3 pembaruan terbaru** dengan tombol **Unduh CHANGELOG.md** (riwayat lengkap tetap tersedia sebagai berkas).
- **Installer berbahasa Indonesia** dengan panel samping berlogo, halaman **Tentang KARSA** berisi ringkasan aplikasi dan ketentuan penggunaan, serta tombol "Lanjut", "Saya Setuju", dan "Selesai".

### Diperbaiki
- **Input rupiah lebih nyaman** — Harga Acuan (Master Barang), Pagu Total (Tahun Anggaran), Pagu Total/Tahap I/Tahap II/target belanja (Pengaturan), harga satuan, dan koreksi kini tampil berformat `1.234.567` dan tidak lagi menampilkan "0" palsu saat kosong.
- **Modal Detail Anggaran** — indikator langkah 1/2 bisa diklik untuk berpindah, daftar saran pencarian lebih tinggi dan tidak lagi tertutup elemen lain, kolom harga satuan serta koreksi diperlebar.

### Ditingkatkan
- **Aplikasi lebih ringan dan cepat**: logo 106 KB menjadi 19,7 KB, bundel JavaScript mengecil (axios dibuang, tur hanya dimuat saat dibutuhkan), serta **kompresi gzip** dan cache aset. Tur pembaruan lama dibersihkan agar tidak menumpuk.

## [1.7.3] - 2026-11-09

### Diperbaiki
- **Kesiapan RKAS tidak lagi memberi nilai lulus semu** — pada instalasi baru atau tahun anggaran baru (pagu masih Rp 0, belum ada uraian), skor kini **0%** dan syarat yang datanya belum ada ditandai *belum bisa dinilai*, bukan dicentang hijau.
- Badge kepatuhan JUKNIS di Dashboard menampilkan **BELUM DINILAI** saat pagu atau uraian anggaran belum diisi (sebelumnya "SESUAI" padahal belum ada yang dinilai).

## [1.7.2] - 2026-11-09

### Diperbaiki
- **Halaman login, registrasi, dan pulihkan sandi responsif** — logo dan kartu menyesuaikan layar kecil, halaman bisa digulir, latar tidak lagi terpotong.
- **Istilah lembar kerja dibenahi**: *Program / Standar*, *Uraian Barang / Jasa*, *Total Anggaran*, *Harga Acuan*, serta kartu **Alokasi Tahap I (Jatah 50%)** dengan peringatan nominal kelebihan dan kartu Sisa Pagu tiga kondisi.

## [1.7.1] - 2026-11-08

### Ditambahkan
- **Jatah 50% per tahap** — Tahap I harus *tepat* 50% dan Tahap II *maksimal* 50% dari pagu 1 tahun (sebelumnya hanya batas minimal), ikut dinilai di Kesiapan RKAS dan Monitoring JUKNIS.
- **Pagu tahap otomatis 50% : 50%** saat Pagu 1 Tahun diisi — tetap bisa diubah manual, dengan tombol "Bagi ulang otomatis".

### Diperbaiki
- Dashboard dirapikan: kartu Tahap I memberi peringatan nominal kelebihan, Sisa Pagu punya bar progres, dan checklist kesiapan hanya menampilkan syarat yang belum terpenuhi.

## [1.7.0] - 2026-11-08

### Ditambahkan
- **Kesiapan RKAS** (12 syarat, 13 bila target RKA Gelondongan diisi) + halaman `/kesiapan` yang bisa diklik langsung menuju item yang bermasalah.
- **Gerbang pengesahan** — RKAS yang belum siap tidak bisa disahkan, kecuali operator menuliskan alasan (tercatat di audit log beserta daftar syarat yang belum terpenuhi).

### Diperbaiki
- **Pembaruan aplikasi tidak lagi terhalang** proses yang mengunci folder: hook installer menghentikan KARSA/php.exe sebelum menimpa berkas, dan job object Windows memastikan php.exe ikut berhenti bila aplikasi ditutup atau crash.
- `composer.json` kembali ikut bundel sehingga **migrasi otomatis** berjalan lagi di aplikasi terpasang.

## [1.6.1] - 2026-11-07

### Ditambahkan
- **Pencarian data terinput** di Lembar Kerja (uraian, keterangan khusus, kegiatan, kode rekening).

### Diperbaiki
- Sidebar disederhanakan — hanya Dashboard dan Lembar Kerja, agar tidak dobel dengan menu pada profil.

## [1.6.0] - 2026-11-06

### Ditambahkan
- **Registrasi akun saat pertama dibuka** (tidak ada akun bawaan) dan **Pulihkan dari backup** tanpa perlu registrasi lebih dulu.
- Tombol **tampilkan sandi** pada login, lupa, dan reset sandi.
- **Dialog "Simpan Sebagai"** bawaan Windows untuk setiap unduhan PDF/Excel/backup.
- Dropdown saran langsung tampil saat kolom diklik dan memuat lebih banyak saat digulir.

### Diperbaiki
- Pengaturan dipecah menjadi 4 tab berurutan (Profil → Tahun Anggaran → Pagu & Status → Akun); sidebar kembali tampil di Lembar Kerja.
- Aplikasi lebih ringan: OPcache aktif (waktu muat 1,1 s → ±0,1 s), font di-host sendiri, installer 62 MB → 35 MB.

## [1.5.1] - 2026-11-05

### Diperbaiki
- **Dialog "Simpan Berkas KARSA" muncul kembali** saat mengunduh (perbaikan penyedia kripto rustls) dan tidak lagi menggantung bila terjadi kegagalan.
- Hasil migrasi otomatis kini dicatat ke `storage/logs/migrate.log` pada aplikasi terpasang.

## [1.5.0] - 2026-11-04

### Ditambahkan
- **Katalog barang 81.062 → 91.157** dengan mengimpor Referensi Barang Jasa & Barang Modal dari Dinas (10.095 kode baru, pemetaan rekening otomatis).
- **Migrasi database otomatis** saat aplikasi terpasang dijalankan (sebelumnya hanya lewat perintah manual).

### Diperbaiki
- Penyimpanan ditolak bila seluruh volume bulan masih 0 — tidak ada lagi baris Rp 0 yang menggelembungkan kertas kerja.
- Harga acuan referensi Dinas diterapkan dengan pencocokan nama + rekening (sebelumnya klaim "1.052 harga diperbarui" ternyata 0 yang kena).

## [1.4.1] - 2026-11-03

### Diperbaiki
- **Honor hanya dihitung dari kegiatan `07.12.*`** — honor ekstrakurikuler tidak lagi masuk persentase honor.
- Kartu **Total Bulan** muncul saat filter bulan aktif (default "Semua").
- **Uraian bisa 100% diketik bebas** dan dilepas dari katalog tanpa kehilangan teks/harga.
- Tombol unduh memakai dialog simpan bawaan Windows; nomor urut internal tidak lagi ditampilkan di lembar kerja.

## [1.4.0] - 2026-10-31

### Ditambahkan
- **Referensi Dinas terbaru**: 23 kegiatan baru, 3 rekening modal (compressor, genset, pompa), dan 1.052 harga acuan.
- **133 entri katalog manual sekolah** dilengkapi kode rekeningnya — tidak ada lagi kode rekening `.....` yang tidak bisa dipilih.

### Diperbaiki
- Baris katalog berkode `.....` terbukti entri manual sekolah (buku, laptop, drumband, dll) sehingga **tidak dihapus**, hanya dirapikan rekeningnya.

## [1.3.0] - 2026-09-24

### Ditambahkan
- **Cek & unduh katalog barang terbaru secara online** dengan fallback offline (paket zip + manifest + checksum SHA256); barang kustom sekolah tidak pernah terhapus.
- Perintah `php artisan katalog:build-update` untuk membuat paket pembaruan katalog.

## [1.2.0] - 2026-09-16

### Ditambahkan
- **Arsip otomatis audit log lebih dari 90 hari** ke tabel `audit_log_archives` agar aplikasi tetap ringan; arsip bisa dilihat di halaman Audit Log.

### Diperbaiki
- Pemeriksaan integritas database berkala (30 hari) dengan banner peringatan permanen bila terdeteksi kerusakan.

## [1.1.0] - 2026-09-16

### Ditambahkan
- **Mode WAL** pada SQLite (`synchronous = NORMAL`) + `PRAGMA integrity_check` setiap 30 hari.
- Backup memakai `VACUUM INTO` sehingga salinan tetap konsisten meski aplikasi sedang dipakai.

## [1.0.1] - 2026-09-09

### Ditambahkan
- Bundel PHP + Laravel mandiri (tanpa XAMPP) dan ikon brand KARSA.

### Diperbaiki
- Penanda tur panduan disimpan di database, bukan `localStorage` — tur tidak muncul berulang walau port aplikasi berubah.
- Banner versi tidak lagi salah menampilkan `v0.0.0` di aplikasi terpasang.

## [1.0.0] - 2026-09-07

### Ditambahkan
- **Cek & unduh pembaruan aplikasi** langsung dari GitHub Releases, termasuk progres unduhan.
- Lembar kerja dipaginasi 50 baris, rekomendasi backup berkala, dan pengingat istirahat 60 menit yang bisa diatur.
- **Import master data** lebih toleran terhadap variasi judul kolom Excel (BOM, spasi, alias kolom).

## [0.2.1] - 2026-09-06

### Diperbaiki & Ditambahkan
- **Pengingat Istirahat** — reset timer saat log out (`layouts/app.blade.php` & `topbar.blade.php` `onsubmit` set `karsa_break_last`) + grace 3 menit setelah load (`app.js:pageLoadAt`) — tidak lagi muncul detik pertama setelah login.
- **Dashboard — Tombol Tur Panduan** — `dashboard/index.blade.php` tombol amber `Tur Panduan` yang panggil `window.__karsaStartDashboardTour()` untuk trigger ulang tur Dashboard.
- **Tentang & Panduan full width** — `tentang/index.blade.php` & `panduan/index.blade.php` pindah ke `layouts/focus` (`w-full max-w-none`) + tombol `Kembali ke Dashboard`, memanfaatkan lebar penuh monitor (sebelumnya `max-w-4xl` sempit).
- **Tur berantai** — `tours.js` Dashboard `Lanjut ke Lembar Kerja →` → confirm pindah `/rkas` → Lembar Kerja `Lanjut ke Monitoring →` → `/monitoring/juknis` → `Selesai ✓`; done text kontekstual & hint "Tur berikutnya" — user tidak kira tur selesai di Dashboard.

## [0.2.0] - 2026-09-06

### Ditambahkan
- **Tentang Aplikasi & Panduan** — halaman `/tentang` (versi dinamis dari `tauri.conf.json`, identitas sekolah otomatis, kontak pengembang terpusat, changelog) + `/panduan` (10 section accordion + cetak); grup sidebar "Bantuan".
- **Tur Interaktif offline** — `driver.js` dibundle lokal (tanpa CDN), 3 tur otomatis sekali (Dashboard 4 langkah, Lembar Kerja 5 langkah, Monitoring 3 langkah, localStorage `karsa_tour_*_seen`), tombol "Mulai Tur Ulang" di Tentang.
- **Sistem Lisensi & Trial 30 Hari offline** — kecamatan mengandung "rejoso" gratis selamanya (bypass total, tanpa banner); sekolah lain trial 30 hari sejak `lisensi.installed_at` → lewat 30 hari tanpa aktivasi masuk Mode Lihat-Saja (blokir tulis POST/DELETE + ekspor PDF/Excel). Kode aktivasi HMAC-SHA256 per tahun (`config/lisensi.php:checksum_seed`, format `XXXX-XXXX-XXXX-XXXX` tanpa 0/O/1/I, `hash_equals`), `php artisan lisensi:buat-kode {device} {tahun}`, banner kuning ≤7 hari & merah read-only, halaman `/aktivasi` (salin device_code, sisa hari, form aktivasi, kontak terpusat).

## [0.1.0] - 2026-09-05

Versi awal KARSA 2026 — aplikasi desktop offline pengganti Excel untuk menyusun RKAS.

### Ditambahkan
- **First-run bundling** — database pre-seeded `database-seed.sqlite` (81.062 barang + master) disalin otomatis ke folder aplikasi saat pertama dijalankan, tanpa perlu seeding manual.
- **Update katalog offline** — paket `.zip` berisi `katalog.csv` + `manifest.json` (checksum SHA256) untuk memperbarui katalog barang tanpa internet; barang kustom sekolah tetap aman (upsert, tidak hapus).
- **Pengesahan RKAS & kunci data** — status `Draft / Disahkan / Pergeseran`; saat Disahkan, Lembar Kerja dan Pagu terkunci (guard server + banner UI), snapshot backup otomatis `rkas-pengesahan-*.zip`; Buka Kembali untuk revisi.
- **4 varian ekspor** — PDF Lengkap (1 Tahun), PDF Per Tahap (Tahap I/II breakdown 6 bulan), PDF Per Bulan (1 bulan), dan Excel Lengkap (1 Tahun); flat ARKAS `Kegiatan > Rekening > Item` tanpa duplikasi Tahap I/II; kolom Kontrol & Validasi; kertas A3 landscape.
- **Redesain UI premium** — sidebar + topbar + dark mode global, layout focus full-width untuk Lembar Kerja, tabel 9 kolom lega, modal Detail Anggaran 2-step (Pilih Kegiatan & Rekening → Detail Uraian & Alokasi 12 bulan), pill filter bulan, dropdown Cetak/Unduh yang jelas (Ringkas disembunyikan).
- **RKA Gelondongan** — rekap 3 kategori (Barang Jasa / Modal Mesin / Modal Aset Lainnya) dengan target dari Dinas; ditampilkan di Dashboard dan Monitoring; ikut menentukan Skor Kesiapan RKAS (6 item bila target diisi).
- **Monitoring JUKNIS & Dashboard** — validasi Honor/Buku/Sarpras/Tahap I terhadap pagu, grafik alokasi per bulan & proporsi 9 Jenis Belanja resmi ARKAS, ringkasan kepatuhan dan RKA Gelondongan.
