//! Membaca master data dari `arkas.db` (SQLCipher) milik ARKAS di komputer
//! sekolah, lalu menuliskannya sebagai SQLite biasa agar Laravel dapat
//! membacanya lewat koneksi kedua.
//!
//! Prinsip yang dijaga:
//! - Berkas asli **tidak pernah** dibuka. Yang dibuka hanya salinan temporer
//!   yang dibuat untuk keperluan ini, dan salinan itu dihapus setelah selesai.
//! - Hanya tabel master yang diekspor (kegiatan, rekening, katalog, referensi).
//!   Data anggaran sekolah (`rapbs`, `anggaran`, dst.) tidak ikut.
//! - Snapshot ditulis dengan `journal_mode = DELETE` supaya tidak meninggalkan
//!   berkas `-wal`/`-shm` di folder aplikasi.
//! - Penggantian snapshot bersifat atomik: snapshot lama baru digeser setelah
//!   snapshot baru lolos `integrity_check`.
//! - Pesan galat tidak pernah memuat password atau teks `PRAGMA key`.

use std::fs;
use std::path::{Path, PathBuf};
use std::time::{Duration, Instant, SystemTime, UNIX_EPOCH};

use rusqlite::types::Value;
use rusqlite::{params_from_iter, Connection, OpenFlags};
use serde::Serialize;
use tempfile::Builder;
use zeroize::Zeroizing;

use crate::secret;

/// Nama berkas snapshot di `storage/app` (dipakai Laravel).
pub const BERKAS_SNAPSHOT: &str = "arkas-snapshot.sqlite";

/// Tabel yang boleh keluar dari `arkas.db`.
///
/// Hanya referensi/master. `rapbs`, `rapbs_periode`, dan `anggaran` sengaja
/// tidak diambil karena berisi rencana anggaran sekolah, bukan master data.
pub const TABEL_SNAPSHOT: &[&str] = &[
    "mst_sekolah",
    "ref_level_kode",
    "ref_sumber_dana",
    "ref_sumber_dana_sekolah",
    "ref_satuan",
    "ref_kode",
    "ref_rekening",
    "ref_acuan_barang",
    "ref_periode",
];

/// Tabel yang tidak boleh ikut tersalin walau ada di `arkas.db`.
pub const TABEL_TERLARANG: &[&str] = &["pengguna", "token", "app", "user_role", "app_log"];

const TABEL_META: &str = "karsa_snapshot_meta";

/// Versi KARSA yang menulis snapshot. Naik saat rilis, sehingga jejak lama
/// otomatis dianggap kedaluwarsa walaupun `arkas.db` tidak berubah.
pub const VERSI_KARSA: &str = env!("CARGO_PKG_VERSION");

/// Format isi snapshot. Naikkan bila daftar tabel/kolom yang diekspor berubah,
/// walaupun versi aplikasi belum diganti.
pub const SNAPSHOT_SCHEMA: u32 = 1;

/// Alasan keputusan membuat (atau tidak membuat) snapshot baru.
///
/// Dipakai peluncur untuk menulis alasan yang jelas ke `arkas-auto.log`,
/// sehingga kasus "update lompat versi" tidak lagi terlihat seperti
/// "arkas.db tidak berubah".
#[derive(Debug, Clone, Copy, PartialEq, Eq)]
pub enum AlasanSnapshot {
    SnapshotBelumAda,
    SumberBerubah,
    VersiKarsaBerubah,
    SkemaBerubah,
    JejakTidakDikenal,
    TidakPerlu,
}

impl AlasanSnapshot {
    pub fn perlu_dibuat(self) -> bool {
        self != Self::TidakPerlu
    }
}

impl std::fmt::Display for AlasanSnapshot {
    fn fmt(&self, f: &mut std::fmt::Formatter<'_>) -> std::fmt::Result {
        let teks = match self {
            Self::SnapshotBelumAda => "snapshot belum ada",
            Self::SumberBerubah => "arkas.db berubah",
            Self::VersiKarsaBerubah => "versi KARSA berubah",
            Self::SkemaBerubah => "format snapshot berubah",
            Self::JejakTidakDikenal => "jejak snapshot tidak dikenal",
            Self::TidakPerlu => "tidak ada perubahan",
        };
        write!(f, "{teks}")
    }
}

#[derive(Debug, Serialize, Clone)]
pub struct HasilTabel {
    pub nama: String,
    pub baris: i64,
}

#[derive(Debug, Serialize, Clone)]
pub struct HasilSnapshot {
    /// Lokasi `arkas.db` yang dibaca (bukan yang ditulis).
    pub sumber: String,
    /// Lokasi snapshot SQLite biasa yang dihasilkan.
    pub berkas: String,
    pub tabel: Vec<HasilTabel>,
    pub total_baris: i64,
    pub integritas: String,
    pub cipher: String,
    pub ukuran_byte: u64,
    pub dibuat_pada: u64,
    pub durasi_ms: u64,
}

#[derive(Debug)]
pub enum Gagal {
    /// `arkas.db` tidak ditemukan di komputer ini.
    SumberTidakAda(String),
    /// Gagal menyalin berkas (mis. berkas terkunci).
    Salin(String),
    /// Password tidak cocok / database tidak dapat didekripsi.
    Kunci,
    /// Kunci belum ditanam saat build.
    KunciBelumDitanam,
    Lain(String),
}

impl std::fmt::Display for Gagal {
    fn fmt(&self, f: &mut std::fmt::Formatter<'_>) -> std::fmt::Result {
        match self {
            Gagal::SumberTidakAda(path) => write!(
                f,
                "Berkas arkas.db tidak ditemukan di {path}. Pastikan aplikasi ARKAS \
                 sudah pernah dibuka di komputer ini."
            ),
            Gagal::Salin(pesan) => write!(f, "Gagal menyalin arkas.db: {pesan}"),
            Gagal::Kunci => write!(
                f,
                "arkas.db tidak dapat dibaca dengan kunci yang tersedia. Kemungkinan \
                 versi ARKAS berbeda. Data KARSA tidak diubah."
            ),
            Gagal::KunciBelumDitanam => write!(
                f,
                "Fitur 'Ambil dari ARKAS' tidak tersedia pada build ini karena kunci \
                 pembaca belum ditanam. Data KARSA tidak diubah."
            ),
            Gagal::Lain(pesan) => write!(f, "{pesan}"),
        }
    }
}

impl From<rusqlite::Error> for Gagal {
    fn from(err: rusqlite::Error) -> Self {
        Gagal::Lain(format!("Kesalahan basis data: {err}"))
    }
}

impl From<std::io::Error> for Gagal {
    fn from(err: std::io::Error) -> Self {
        Gagal::Salin(err.to_string())
    }
}

/// Lokasi `arkas.db` yang dipakai ARKAS di komputer ini.
pub fn lokasi_arkas() -> Option<PathBuf> {
    let appdata = std::env::var_os("APPDATA")?;
    let path = PathBuf::from(appdata).join("Arkas").join("arkas.db");
    if path.is_file() {
        Some(path)
    } else {
        None
    }
}

/// Ciri snapshot terakhir: waktu ubah + ukuran `arkas.db`, versi KARSA yang
/// membacanya, dan format snapshot yang dihasilkan.
///
/// Versi dan skema ikut disimpan karena kasus nyata: operator memperbarui
/// KARSA lompat versi (mis. 1.9.2 → 1.9.4) sementara `arkas.db` tidak berubah.
/// Jika jejak hanya berisi mtime + ukuran, snapshot lama dipakai kembali dan
/// kode baru bisa membaca kolom yang belum ada di snapshot tersebut.
///
/// `#[serde(default)]` menjaga berkas jejak lama tetap bisa dibaca; nilai
/// bawaan kosong/0 sengaja membuatnya dianggap kedaluwarsa.
#[derive(Debug, Serialize, serde::Deserialize, Clone, PartialEq, Eq)]
pub struct JejakSumber {
    /// Waktu ubah berkas (detik sejak epoch).
    pub mtime: u64,
    /// Ukuran berkas dalam byte.
    pub ukuran: u64,
    /// Versi KARSA yang membuat snapshot.
    #[serde(default)]
    pub karsa_versi: String,
    /// Format isi snapshot yang dihasilkan.
    #[serde(default)]
    pub snapshot_schema: u32,
}

/// Ciri `arkas.db` yang ada saat ini, atau `None` bila ARKAS tidak terpasang.
pub fn jejak_sumber() -> Option<JejakSumber> {
    let sumber = lokasi_arkas()?;
    ciri_berkas(&sumber)
}

/// Ciri sebuah berkas (mtime + ukuran + versi/skema KARSA saat ini). `None`
/// bila berkas tidak bisa dibaca.
pub fn ciri_berkas(path: &Path) -> Option<JejakSumber> {
    let meta = fs::metadata(path).ok()?;
    if !meta.is_file() {
        return None;
    }
    let mtime = meta
        .modified()
        .ok()
        .and_then(|waktu| waktu.duration_since(UNIX_EPOCH).ok())
        .map(|durasi| durasi.as_secs())
        .unwrap_or(0);
    Some(JejakSumber {
        mtime,
        ukuran: meta.len(),
        karsa_versi: VERSI_KARSA.to_string(),
        snapshot_schema: SNAPSHOT_SCHEMA,
    })
}

/// Baca jejak yang tersimpan di berkas JSON (hasil pembacaan sebelumnya).
pub fn jejak_tersimpan(berkas: &Path) -> Option<JejakSumber> {
    let isi = fs::read_to_string(berkas).ok()?;
    serde_json::from_str::<JejakSumber>(isi.trim()).ok()
}

/// Simpan jejak secara atomik (tulis `.tmp` lalu ganti nama).
pub fn simpan_jejak(berkas: &Path, jejak: &JejakSumber) {
    if let Some(induk) = berkas.parent() {
        let _ = fs::create_dir_all(induk);
    }
    let Ok(isi) = serde_json::to_string(jejak) else {
        return;
    };
    let sementara = berkas.with_extension("json.tmp");
    if fs::write(&sementara, isi).is_ok() {
        let _ = fs::rename(&sementara, berkas);
    }
}

/// Alasan keputusan membuat snapshot: snapshot belum ada, `arkas.db` berubah,
/// versi KARSA berubah, format snapshot berubah, atau jejak tidak dipercaya.
/// Dipakai peluncur untuk mencatat log yang mudah dibaca teknisi.
pub fn alasan_perlu_snapshot(snapshot: &Path, berkas_jejak: &Path) -> AlasanSnapshot {
    alasan_perlu_snapshot_dari(lokasi_arkas().as_deref(), snapshot, berkas_jejak)
}

/// Sumber snapshot ditentukan pemanggil (dipakai uji), mengembalikan alasannya.
pub fn alasan_perlu_snapshot_dari(
    sumber: Option<&Path>,
    snapshot: &Path,
    berkas_jejak: &Path,
) -> AlasanSnapshot {
    if !snapshot.is_file() {
        return AlasanSnapshot::SnapshotBelumAda;
    }

    // Bila ARKAS tidak terpasang, snapshot lama tetap dipakai: tidak ada
    // sumber yang bisa dipakai untuk membuat penggantinya.
    let Some(sekarang) = sumber.and_then(ciri_berkas) else {
        return AlasanSnapshot::TidakPerlu;
    };

    let Some(lama) = jejak_tersimpan(berkas_jejak) else {
        // Jejak hilang/rusak tidak bisa dipakai untuk membuktikan bahwa
        // snapshot lama cocok dengan versi KARSA saat ini.
        return AlasanSnapshot::JejakTidakDikenal;
    };

    if lama.mtime != sekarang.mtime || lama.ukuran != sekarang.ukuran {
        return AlasanSnapshot::SumberBerubah;
    }
    if lama.karsa_versi.is_empty() || lama.karsa_versi != sekarang.karsa_versi {
        return AlasanSnapshot::VersiKarsaBerubah;
    }
    if lama.snapshot_schema == 0 || lama.snapshot_schema != sekarang.snapshot_schema {
        return AlasanSnapshot::SkemaBerubah;
    }

    AlasanSnapshot::TidakPerlu
}

/// Buat snapshot memakai password yang tertanam di binary.
pub fn siapkan(tujuan: &Path) -> Result<HasilSnapshot, Gagal> {
    let sumber = lokasi_arkas()
        .ok_or_else(|| Gagal::SumberTidakAda("%APPDATA%\\Arkas\\arkas.db".to_string()))?;

    let kata_sandi = secret::arkas_password();
    if kata_sandi.is_empty() {
        return Err(Gagal::KunciBelumDitanam);
    }

    siapkan_ke(&sumber, tujuan, &kata_sandi)
}

/// Inti pekerjaan: salin, buka salinan terenkripsi, ekspor ke SQLite biasa.
fn siapkan_ke(sumber: &Path, tujuan: &Path, kata_sandi: &str) -> Result<HasilSnapshot, Gagal> {
    let mulai = Instant::now();

    if !sumber.is_file() {
        return Err(Gagal::SumberTidakAda(sumber.display().to_string()));
    }

    if let Some(induk) = tujuan.parent() {
        fs::create_dir_all(induk)?;
    }

    let tmpdir = Builder::new()
        .prefix("karsa-arkas-")
        .tempdir()
        .map_err(|err| Gagal::Salin(err.to_string()))?;

    let salinan = tmpdir.path().join("arkas.db");
    salin_sumber(sumber, tmpdir.path())?;

    // ARKAS bisa sedang menulis saat salinan dibuat. Bila salinan tampak
    // rusak (bukan karena password), salin ulang sekali sebelum menyerah.
    let (conn, cipher) = match buka_salinan(&salinan, kata_sandi) {
        Ok(hasil) => hasil,
        Err(Gagal::Kunci) => return Err(Gagal::Kunci),
        Err(_) => {
            hapus_salinan(&salinan);
            salin_sumber(sumber, tmpdir.path())?;
            buka_salinan(&salinan, kata_sandi)?
        }
    };

    let hasil = ekspor(&conn, tujuan, sumber, &cipher, mulai);

    // Tutup koneksi sebelum folder temporer dihapus (Windows mengunci berkas).
    drop(conn);

    hasil
}

/// Salin `arkas.db` beserta `-wal` ke folder temporer.
///
/// WAL disalin lebih dulu, baru berkas utama, supaya transaksi yang belum
/// di-checkpoint tetap terbawa. `-shm` tidak perlu: SQLite membuatnya ulang.
fn salin_sumber(sumber: &Path, folder: &Path) -> Result<(), Gagal> {
    let wal = berkas_pendamping(sumber, "-wal");
    if wal.is_file() {
        fs::copy(&wal, berkas_pendamping(&folder.join("arkas.db"), "-wal"))
            .map_err(|err| Gagal::Salin(format!("WAL: {err}")))?;
    }

    fs::copy(sumber, folder.join("arkas.db")).map_err(|err| Gagal::Salin(err.to_string()))?;

    Ok(())
}

fn hapus_salinan(salinan: &Path) {
    for suffix in ["", "-wal", "-shm"] {
        let path = berkas_pendamping(salinan, suffix);
        let _ = fs::remove_file(path);
    }
}

fn berkas_pendamping(path: &Path, suffix: &str) -> PathBuf {
    let mut nama = path.as_os_str().to_os_string();
    nama.push(suffix);
    PathBuf::from(nama)
}

/// Buka salinan `arkas.db` dengan SQLCipher lalu pastikan kuncinya benar.
fn buka_salinan(path: &Path, kata_sandi: &str) -> Result<(Connection, String), Gagal> {
    // Salinan boleh dibuka read-write agar SQLite dapat memulihkan WAL, lalu
    // dikunci `query_only`. Berkas asli tidak pernah dibuka.
    let conn = Connection::open_with_flags(
        path,
        OpenFlags::SQLITE_OPEN_READ_WRITE | OpenFlags::SQLITE_OPEN_NO_MUTEX,
    )
    .map_err(|err| Gagal::Lain(err.to_string()))?;

    let _ = conn.busy_timeout(Duration::from_secs(10));

    let key = Zeroizing::new(format!(
        "PRAGMA key = '{}';",
        kata_sandi.replace('\'', "''")
    ));
    conn.execute_batch(key.as_str())
        .map_err(|_| Gagal::Lain("PRAGMA key gagal dijalankan".to_string()))?;

    // Membaca sqlite_master adalah cara standar memastikan kunci benar.
    if let Err(err) = conn.query_row("SELECT count(*) FROM sqlite_master", [], |row| {
        row.get::<_, i64>(0)
    }) {
        let pesan = err.to_string().to_lowercase();
        if pesan.contains("not a database")
            || pesan.contains("file is encrypted")
            || pesan.contains("notadb")
        {
            return Err(Gagal::Kunci);
        }
        return Err(Gagal::Lain(err.to_string()));
    }

    conn.execute_batch("PRAGMA query_only = ON;")
        .map_err(|err| Gagal::Lain(err.to_string()))?;

    let cipher: String = conn
        .query_row("PRAGMA cipher_version", [], |row| row.get(0))
        .unwrap_or_default();

    Ok((conn, cipher))
}

/// Tulis snapshot ke `tujuan.tmp`, periksa, lalu pasang menggantikan yang lama.
fn ekspor(
    sumber: &Connection,
    tujuan: &Path,
    path_sumber: &Path,
    cipher: &str,
    mulai: Instant,
) -> Result<HasilSnapshot, Gagal> {
    let tmp = berkas_pendamping(tujuan, ".tmp");
    hapus_berkas(&tmp);

    let snap = Connection::open(&tmp)?;

    let mode: String = snap.query_row("PRAGMA journal_mode = DELETE", [], |row| row.get(0))?;
    if !mode.eq_ignore_ascii_case("delete") {
        return Err(Gagal::Lain(format!(
            "journal_mode snapshot {mode}, seharusnya DELETE"
        )));
    }
    let _ = snap.execute_batch("PRAGMA synchronous = OFF;");

    let mut hasil_tabel = Vec::with_capacity(TABEL_SNAPSHOT.len());
    let mut total_baris = 0i64;

    let pekerjaan = (|| -> Result<(), Gagal> {
        let tx = snap.unchecked_transaction()?;

        for tabel in TABEL_SNAPSHOT {
            let kolom = kolom_tabel(sumber, tabel)?;
            if kolom.is_empty() {
                return Err(Gagal::Lain(format!(
                    "Tabel {tabel} tidak ditemukan di arkas.db. Kemungkinan versi ARKAS berbeda."
                )));
            }

            let daftar_kolom = kolom
                .iter()
                .map(|(nama, _)| kutip(nama))
                .collect::<Vec<_>>()
                .join(", ");

            let definisi = kolom
                .iter()
                .map(|(nama, tipe)| {
                    if tipe.is_empty() {
                        kutip(nama)
                    } else {
                        format!("{} {tipe}", kutip(nama))
                    }
                })
                .collect::<Vec<_>>()
                .join(", ");

            tx.execute_batch(&format!("CREATE TABLE {} ({definisi});", kutip(tabel)))?;

            let select = format!("SELECT * FROM main.{}", kutip(tabel));
            let placeholder = (1..=kolom.len())
                .map(|i| format!("?{i}"))
                .collect::<Vec<_>>()
                .join(", ");
            let insert = format!(
                "INSERT INTO {} ({daftar_kolom}) VALUES ({placeholder})",
                kutip(tabel)
            );

            let mut baca = sumber.prepare(&select)?;
            let mut tulis = tx.prepare(&insert)?;
            let mut rows = baca.query([])?;

            let mut jumlah = 0i64;
            while let Some(row) = rows.next()? {
                let values = (0..kolom.len())
                    .map(|index| row.get::<_, Value>(index))
                    .collect::<Result<Vec<_>, _>>()?;
                tulis.execute(params_from_iter(values.iter()))?;
                jumlah += 1;
            }

            total_baris += jumlah;
            hasil_tabel.push(HasilTabel {
                nama: (*tabel).to_string(),
                baris: jumlah,
            });
        }

        tx.execute_batch(&format!(
            "CREATE TABLE {TABEL_META} (kunci TEXT PRIMARY KEY, nilai TEXT);"
        ))?;
        let dibuat = SystemTime::now()
            .duration_since(UNIX_EPOCH)
            .map(|d| d.as_millis())
            .unwrap_or(0);

        for (kunci, nilai) in [
            ("dibuat_pada_ms", dibuat.to_string()),
            ("sumber", path_sumber.display().to_string()),
            ("cipher", cipher.to_string()),
            ("total_baris", total_baris.to_string()),
        ] {
            tx.execute(
                &format!("INSERT INTO {TABEL_META} (kunci, nilai) VALUES (?1, ?2)"),
                rusqlite::params![kunci, nilai],
            )?;
        }

        tx.commit()?;
        Ok(())
    })();

    if let Err(err) = pekerjaan {
        drop(snap);
        hapus_berkas(&tmp);
        return Err(err);
    }

    let jumlah_tabel: i64 =
        snap.query_row("SELECT COUNT(*) FROM sqlite_master WHERE type='table'", [], |row| {
            row.get(0)
        })?;

    if jumlah_tabel != (TABEL_SNAPSHOT.len() + 1) as i64 {
        drop(snap);
        hapus_berkas(&tmp);
        return Err(Gagal::Lain(format!(
            "Snapshot berisi {jumlah_tabel} tabel, seharusnya {}.",
            TABEL_SNAPSHOT.len() + 1
        )));
    }

    for tabel in TABEL_TERLARANG {
        let ada: i64 = snap.query_row(
            "SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name = ?1",
            [tabel],
            |row| row.get(0),
        )?;
        if ada != 0 {
            drop(snap);
            hapus_berkas(&tmp);
            return Err(Gagal::Lain(format!(
                "Tabel terlarang {tabel} ikut tersalin."
            )));
        }
    }

    let integritas: String = snap.query_row("PRAGMA integrity_check", [], |row| row.get(0))?;
    drop(snap);

    if integritas != "ok" {
        hapus_berkas(&tmp);
        return Err(Gagal::Lain(format!(
            "Snapshot tidak lolos integrity_check: {integritas}"
        )));
    }

    for suffix in ["-wal", "-shm"] {
        if berkas_pendamping(&tmp, suffix).exists() {
            hapus_berkas(&tmp);
            return Err(Gagal::Lain(format!(
                "Snapshot meninggalkan berkas {suffix}."
            )));
        }
    }

    pasang_snapshot(&tmp, tujuan)?;

    let ukuran_byte = fs::metadata(tujuan).map(|m| m.len()).unwrap_or(0);
    let dibuat_pada = SystemTime::now()
        .duration_since(UNIX_EPOCH)
        .map(|d| d.as_millis() as u64)
        .unwrap_or(0);

    Ok(HasilSnapshot {
        sumber: path_sumber.display().to_string(),
        berkas: tujuan.display().to_string(),
        tabel: hasil_tabel,
        total_baris,
        integritas,
        cipher: cipher.to_string(),
        ukuran_byte,
        dibuat_pada,
        durasi_ms: mulai.elapsed().as_millis() as u64,
    })
}

/// Pasang snapshot baru menggantikan yang lama tanpa kehilangan data bila
/// pemindahan gagal (Windows tidak bisa menimpa berkas yang sedang dibuka).
fn pasang_snapshot(tmp: &Path, tujuan: &Path) -> Result<(), Gagal> {
    let cadangan = berkas_pendamping(tujuan, ".bak");
    hapus_berkas(&cadangan);

    let ada_lama = tujuan.exists();

    if ada_lama {
        fs::rename(tujuan, &cadangan).map_err(|err| {
            Gagal::Lain(format!(
                "Snapshot lama tidak dapat dipindahkan ke {}: {err}",
                cadangan.display()
            ))
        })?;
        hapus_berkas(&berkas_pendamping(tujuan, "-wal"));
        hapus_berkas(&berkas_pendamping(tujuan, "-shm"));
    }

    if let Err(err) = fs::rename(tmp, tujuan) {
        if ada_lama {
            let _ = fs::rename(&cadangan, tujuan);
        }
        return Err(Gagal::Lain(format!(
            "Gagal memasang snapshot ke {}: {err}",
            tujuan.display()
        )));
    }

    hapus_berkas(&cadangan);
    Ok(())
}

fn hapus_berkas(path: &Path) {
    for suffix in ["", "-wal", "-shm"] {
        let _ = fs::remove_file(berkas_pendamping(path, suffix));
    }
}

fn kolom_tabel(conn: &Connection, tabel: &str) -> Result<Vec<(String, String)>, Gagal> {
    let mut stmt = conn.prepare("SELECT name, type FROM pragma_table_info(?1)")?;
    let kolom = stmt
        .query_map([tabel], |row| {
            Ok((row.get::<_, String>(0)?, row.get::<_, String>(1)?))
        })?
        .collect::<Result<Vec<_>, _>>()?;

    Ok(kolom)
}

fn kutip(nama: &str) -> String {
    format!("\"{}\"", nama.replace('"', "\"\""))
}

#[cfg(test)]
mod tests {
    use super::*;
    use tempfile::tempdir;

    const SANDI_UJI: &str = "sandi-uji-karsa";

    /// Sumber terenkripsi tiruan: berisi semua tabel yang diizinkan, satu
    /// tabel terlarang, dan satu tabel anggaran yang tidak boleh ikut.
    fn buat_sumber(dir: &Path) -> PathBuf {
        let path = dir.join("arkas.db");
        let conn = Connection::open(&path).expect("sumber");
        conn.execute_batch(&format!("PRAGMA key = '{SANDI_UJI}';"))
            .expect("kunci");

        for tabel in TABEL_SNAPSHOT {
            conn.execute_batch(&format!(
                "CREATE TABLE \"{tabel}\" (id TEXT, angka INTEGER);
                 INSERT INTO \"{tabel}\" (id, angka) VALUES ('baris-1', 7);"
            ))
            .expect("tabel");
        }

        conn.execute_batch(
            "CREATE TABLE rapbs (id TEXT);
             CREATE TABLE pengguna (id TEXT);
             INSERT INTO pengguna VALUES ('rahasia');",
        )
        .expect("tabel luar cakupan");

        path
    }

    #[test]
    fn snapshot_hanya_memuat_tabel_master() {
        let dir = tempdir().expect("tempdir");
        let sumber = buat_sumber(dir.path());
        let tujuan = dir.path().join(BERKAS_SNAPSHOT);

        let hasil = siapkan_ke(&sumber, &tujuan, SANDI_UJI).expect("snapshot");

        assert_eq!(hasil.tabel.len(), TABEL_SNAPSHOT.len());
        assert_eq!(hasil.total_baris, TABEL_SNAPSHOT.len() as i64);
        assert_eq!(hasil.integritas, "ok");

        let conn = Connection::open(&tujuan).expect("buka snapshot");
        let mut stmt = conn
            .prepare("SELECT name FROM sqlite_master WHERE type='table' ORDER BY name")
            .expect("query");
        let nama: Vec<String> = stmt
            .query_map([], |row| row.get(0))
            .expect("map")
            .collect::<Result<_, _>>()
            .expect("kumpulkan");

        assert_eq!(nama.len(), TABEL_SNAPSHOT.len() + 1);
        assert!(nama.iter().any(|n| n == TABEL_META));
        assert!(!nama.iter().any(|n| n == "rapbs"));
        assert!(!nama.iter().any(|n| n == "pengguna"));
    }

    #[test]
    fn snapshot_dapat_dibaca_tanpa_kunci() {
        let dir = tempdir().expect("tempdir");
        let sumber = buat_sumber(dir.path());
        let tujuan = dir.path().join(BERKAS_SNAPSHOT);

        siapkan_ke(&sumber, &tujuan, SANDI_UJI).expect("snapshot");

        let conn = Connection::open(&tujuan).expect("buka tanpa kunci");
        let jumlah: i64 = conn
            .query_row("SELECT COUNT(*) FROM ref_kode", [], |row| row.get(0))
            .expect("hitung");
        assert_eq!(jumlah, 1);

        let sumber_di_meta: String = conn
            .query_row(
                "SELECT nilai FROM karsa_snapshot_meta WHERE kunci='sumber'",
                [],
                |row| row.get(0),
            )
            .expect("meta");
        assert!(sumber_di_meta.ends_with("arkas.db"));
    }

    #[test]
    fn snapshot_tidak_meninggalkan_berkas_wal() {
        let dir = tempdir().expect("tempdir");
        let sumber = buat_sumber(dir.path());
        let tujuan = dir.path().join(BERKAS_SNAPSHOT);

        siapkan_ke(&sumber, &tujuan, SANDI_UJI).expect("snapshot");

        for suffix in ["-wal", "-shm", ".tmp", ".bak"] {
            assert!(!berkas_pendamping(&tujuan, suffix).exists(), "sisa {suffix}");
        }
    }

    #[test]
    fn sandi_salah_tidak_membocorkan_detail() {
        let dir = tempdir().expect("tempdir");
        let sumber = buat_sumber(dir.path());
        let tujuan = dir.path().join(BERKAS_SNAPSHOT);

        let gagal = siapkan_ke(&sumber, &tujuan, "sandi-salah").expect_err("harus gagal");
        assert!(matches!(gagal, Gagal::Kunci));

        let pesan = gagal.to_string();
        assert!(pesan.contains("tidak dapat dibaca"));
        assert!(!pesan.contains("sandi-salah"));
        assert!(!pesan.to_lowercase().contains("pragma"));
        assert!(!tujuan.exists());
    }

    #[test]
    fn snapshot_lama_diganti_tanpa_menyisakan_cadangan() {
        let dir = tempdir().expect("tempdir");
        let sumber = buat_sumber(dir.path());
        let tujuan = dir.path().join(BERKAS_SNAPSHOT);

        fs::write(&tujuan, b"snapshot-lama").expect("tulis lama");
        siapkan_ke(&sumber, &tujuan, SANDI_UJI).expect("snapshot");

        let isi = fs::read(&tujuan).expect("baca");
        assert_ne!(isi, b"snapshot-lama");
        assert!(isi.starts_with(b"SQLite format 3"));
        assert!(!berkas_pendamping(&tujuan, ".bak").exists());
    }

    #[test]
    fn sumber_tidak_ada_ditolak_dengan_pesan_jelas() {
        let dir = tempdir().expect("tempdir");
        let gagal = siapkan_ke(&dir.path().join("tidak-ada.db"), &dir.path().join("x.sqlite"), SANDI_UJI)
            .expect_err("harus gagal");
        assert!(matches!(gagal, Gagal::SumberTidakAda(_)));
        assert!(gagal.to_string().contains("ARKAS"));
    }

    #[test]
    fn jejak_sumber_terbaca_dan_tersimpan_utuh() {
        let dir = tempdir().expect("tempdir");
        let sumber = dir.path().join("arkas.db");
        fs::write(&sumber, b"isi-awal").expect("tulis");
        let berkas_jejak = dir.path().join("app").join("arkas-sumber.json");

        let sekarang = ciri_berkas(&sumber).expect("ciri");
        assert_eq!(sekarang.ukuran, 8);
        simpan_jejak(&berkas_jejak, &sekarang);

        assert_eq!(jejak_tersimpan(&berkas_jejak), Some(sekarang));
        assert!(!berkas_jejak.with_extension("json.tmp").exists());
    }

    #[test]
    fn perlu_snapshot_mengikuti_perubahan_berkas_sumber() {
        let dir = tempdir().expect("tempdir");
        let sumber = dir.path().join("arkas.db");
        let snapshot = dir.path().join("arkas-snapshot.sqlite");
        let berkas_jejak = dir.path().join("arkas-sumber.json");
        let cek = |berkas_jejak: &Path| {
            alasan_perlu_snapshot_dari(Some(sumber.as_path()), &snapshot, berkas_jejak)
                .perlu_dibuat()
        };

        // Belum ada snapshot -> wajib dibuat.
        assert!(cek(&berkas_jejak));

        fs::write(&sumber, b"isi-awal").expect("tulis");
        fs::write(&snapshot, b"snapshot").expect("tulis snapshot");
        // Snapshot ada tetapi jejaknya tidak dikenal -> harus dibuat ulang
        // agar versi/skema KARSA saat ini bisa dipastikan.
        assert!(cek(&berkas_jejak));
        assert_eq!(
            alasan_perlu_snapshot_dari(Some(sumber.as_path()), &snapshot, &berkas_jejak),
            AlasanSnapshot::JejakTidakDikenal
        );

        let awal = ciri_berkas(&sumber).expect("ciri");
        simpan_jejak(&berkas_jejak, &awal);
        assert!(!cek(&berkas_jejak));
        assert_eq!(
            alasan_perlu_snapshot_dari(Some(sumber.as_path()), &snapshot, &berkas_jejak),
            AlasanSnapshot::TidakPerlu
        );

        // Berkas berubah ukuran -> perlu snapshot baru.
        fs::write(&sumber, b"isi-yang-lebih-panjang").expect("tulis ulang");
        assert!(cek(&berkas_jejak));
        assert_eq!(
            alasan_perlu_snapshot_dari(Some(sumber.as_path()), &snapshot, &berkas_jejak),
            AlasanSnapshot::SumberBerubah
        );

        // Jejak rusak tidak boleh membuat aplikasi panik; snapshot dibuat ulang
        // dari sumber yang masih ada.
        fs::write(&berkas_jejak, b"{bukan json").expect("rusak");
        assert!(cek(&berkas_jejak));

        // ARKAS tidak terpasang -> snapshot yang ada dipertahankan.
        assert_eq!(
            alasan_perlu_snapshot_dari(None, &snapshot, &berkas_jejak),
            AlasanSnapshot::TidakPerlu
        );
        assert!(!alasan_perlu_snapshot_dari(None, &snapshot, &berkas_jejak).perlu_dibuat());
    }

    fn tulis_jejak_mentah(berkas: &Path, isi: &str) {
        if let Some(induk) = berkas.parent() {
            fs::create_dir_all(induk).expect("folder jejak");
        }
        fs::write(berkas, isi).expect("tulis jejak");
    }

    #[test]
    fn jejak_lama_tanpa_versi_diubah_dan_memaksa_snapshot_baru() {
        let dir = tempdir().expect("tempdir");
        let sumber = dir.path().join("arkas.db");
        let snapshot = dir.path().join("arkas-snapshot.sqlite");
        let berkas_jejak = dir.path().join("arkas-sumber.json");

        fs::write(&sumber, b"isi-yang-sama").expect("tulis sumber");
        fs::write(&snapshot, b"snapshot").expect("tulis snapshot");
        let awal = ciri_berkas(&sumber).expect("ciri");

        // Bentuk jejak sebelum fitur ini hanya berisi mtime + ukuran.
        let lama = format!(
            "{{\"mtime\":{},\"ukuran\":{}}}",
            awal.mtime, awal.ukuran
        );
        tulis_jejak_mentah(&berkas_jejak, &lama);

        let lama_dibaca = jejak_tersimpan(&berkas_jejak).expect("jejak lama tetap terbaca");
        assert!(lama_dibaca.karsa_versi.is_empty());
        assert_eq!(lama_dibaca.snapshot_schema, 0);

        assert_eq!(
            alasan_perlu_snapshot_dari(Some(sumber.as_path()), &snapshot, &berkas_jejak),
            AlasanSnapshot::VersiKarsaBerubah
        );
        assert!(alasan_perlu_snapshot_dari(
            Some(sumber.as_path()),
            &snapshot,
            &berkas_jejak
        )
        .perlu_dibuat());
    }

    #[test]
    fn perubahan_versi_karsa_memaksa_snapshot_walaupun_arkas_tidak_berubah() {
        let dir = tempdir().expect("tempdir");
        let sumber = dir.path().join("arkas.db");
        let snapshot = dir.path().join("arkas-snapshot.sqlite");
        let berkas_jejak = dir.path().join("arkas-sumber.json");

        fs::write(&sumber, b"isi-yang-sama").expect("tulis sumber");
        fs::write(&snapshot, b"snapshot").expect("tulis snapshot");
        let awal = ciri_berkas(&sumber).expect("ciri");

        let jejak_lama = JejakSumber {
            mtime: awal.mtime,
            ukuran: awal.ukuran,
            karsa_versi: "1.9.2".to_string(),
            snapshot_schema: SNAPSHOT_SCHEMA,
        };
        simpan_jejak(&berkas_jejak, &jejak_lama);

        assert_eq!(
            alasan_perlu_snapshot_dari(Some(sumber.as_path()), &snapshot, &berkas_jejak),
            AlasanSnapshot::VersiKarsaBerubah
        );

        simpan_jejak(&berkas_jejak, &awal);
        assert_eq!(
            alasan_perlu_snapshot_dari(Some(sumber.as_path()), &snapshot, &berkas_jejak),
            AlasanSnapshot::TidakPerlu
        );
    }

    #[test]
    fn perubahan_format_snapshot_memaksa_pembuatan_ulang() {
        let dir = tempdir().expect("tempdir");
        let sumber = dir.path().join("arkas.db");
        let snapshot = dir.path().join("arkas-snapshot.sqlite");
        let berkas_jejak = dir.path().join("arkas-sumber.json");

        fs::write(&sumber, b"isi-yang-sama").expect("tulis sumber");
        fs::write(&snapshot, b"snapshot").expect("tulis snapshot");
        let awal = ciri_berkas(&sumber).expect("ciri");

        let jejak_lama = JejakSumber {
            mtime: awal.mtime,
            ukuran: awal.ukuran,
            karsa_versi: VERSI_KARSA.to_string(),
            snapshot_schema: SNAPSHOT_SCHEMA.saturating_sub(1),
        };
        simpan_jejak(&berkas_jejak, &jejak_lama);

        assert_eq!(
            alasan_perlu_snapshot_dari(Some(sumber.as_path()), &snapshot, &berkas_jejak),
            AlasanSnapshot::SkemaBerubah
        );
        assert_eq!(AlasanSnapshot::SkemaBerubah.to_string(), "format snapshot berubah");
    }
}
