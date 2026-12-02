//! Membuat kunci pembaca arkas.db yang ditanam terenkripsi di binary KARSA.
//!
//! Password TIDAK PERNAH ditulis ke repository, config, log, atau fingerprint
//! Cargo. Nilainya dibaca dari berkas yang ditunjuk `KARSA_ARKAS_PWD_FILE`
//! (di luar repository), dienkripsi dengan AES-256-GCM, lalu hasilnya
//! ditempel ke binary lewat `OUT_DIR`.
//!
//! Kunci enkripsi dipecah dua: `KEY_A xor KEY_B`. Keduanya harus digabung
//! saat runtime, sehingga password tidak muncul sebagai teks utuh di binary.
//!
//! Catatan keamanan: jangan memakai environment variable berisi password.
//! Cargo menyimpan nilai `rerun-if-env-changed` di folder fingerprint.
//! Yang dilacak di sini hanya PATH berkas, bukan isinya.

use std::env;
use std::fmt::Write as _;
use std::fs;
use std::path::PathBuf;

use aes_gcm::aead::{Aead, KeyInit};
use aes_gcm::{Aes256Gcm, Nonce};
use zeroize::{Zeroize, Zeroizing};

fn main() {
    println!("cargo:rerun-if-env-changed=KARSA_ARKAS_PWD_FILE");

    // Bagian build Tauri tetap dijalankan seperti sebelumnya.
    tauri_build::build();

    let password = Zeroizing::new(baca_password());

    let mut master = [0u8; 32];
    getrandom::getrandom(&mut master).expect("gagal membuat kunci acak");

    let mut nonce = [0u8; 12];
    getrandom::getrandom(&mut nonce).expect("gagal membuat nonce");

    let cipher = Aes256Gcm::new_from_slice(&master).expect("kunci AES-256 tidak valid");
    let ciphertext = cipher
        .encrypt(Nonce::from_slice(&nonce), password.as_bytes())
        .expect("gagal mengenkripsi password");

    let mut key_a = [0u8; 32];
    getrandom::getrandom(&mut key_a).expect("gagal membuat kunci A");

    let mut key_b = [0u8; 32];
    for (i, byte) in key_b.iter_mut().enumerate() {
        *byte = master[i] ^ key_a[i];
    }

    master.zeroize();

    let mut source = String::new();
    source.push_str("// Dibuat otomatis oleh build.rs. Jangan diedit.\n");
    writeln!(
        source,
        "pub const ARKAS_NONCE: [u8; 12] = {};",
        bytes(&nonce)
    )
    .unwrap();
    writeln!(
        source,
        "pub const ARKAS_CIPHERTEXT: [u8; {}] = {};",
        ciphertext.len(),
        bytes(&ciphertext)
    )
    .unwrap();
    writeln!(
        source,
        "pub const ARKAS_KEY_A: [u8; 32] = {};",
        bytes(&key_a)
    )
    .unwrap();
    writeln!(
        source,
        "pub const ARKAS_KEY_B: [u8; 32] = {};",
        bytes(&key_b)
    )
    .unwrap();

    key_a.zeroize();
    key_b.zeroize();

    let out = PathBuf::from(env::var("OUT_DIR").expect("OUT_DIR tidak ada")).join("arkas_key.rs");
    fs::write(&out, source).expect("gagal menulis arkas_key.rs");
}

/// Berkas password yang mungkin dipakai, berurutan dari paling spesifik.
fn kandidat_berkas() -> Vec<PathBuf> {
    let mut hasil = Vec::new();

    if let Some(path) = env::var_os("KARSA_ARKAS_PWD_FILE") {
        hasil.push(PathBuf::from(path));
    }
    if let Some(appdata) = env::var_os("APPDATA") {
        hasil.push(PathBuf::from(appdata).join("Karsa").join("arkas_pwd.txt"));
    }
    if let Some(home) = env::var_os("USERPROFILE") {
        hasil.push(PathBuf::from(home).join(".karsa").join("arkas_pwd.txt"));
    }
    if let Some(manifest) = env::var_os("CARGO_MANIFEST_DIR") {
        hasil.push(PathBuf::from(manifest).join("arkas_pwd.txt"));
    }

    hasil
}

/// Baca password dari berkas pertama yang ada.
///
/// Build `debug`/`check` tetap boleh jalan tanpa berkas (fitur sekadar tidak
/// aktif, dengan pesan jelas). Build `release` wajib punya berkas supaya
/// installer tidak pernah terbit tanpa kemampuan membaca arkas.db.
///
/// Hanya akhir baris (`\r`/`\n`) yang dibuang; spasi di dalam password
/// dipertahankan. Isi berkas tidak pernah dicetak.
fn baca_password() -> String {
    let mut dicoba = Vec::new();

    for path in kandidat_berkas() {
        if path.as_os_str().is_empty() {
            continue;
        }
        dicoba.push(path.clone());
        if !path.is_file() {
            continue;
        }

        println!("cargo:rerun-if-changed={}", path.display());

        let raw = fs::read(&path).unwrap_or_else(|err| {
            panic!(
                "Berkas password arkas.db tidak dapat dibaca: {} ({})",
                path.display(),
                err.kind()
            )
        });

        let mut password = String::from_utf8(raw).unwrap_or_else(|_| {
            panic!(
                "Berkas password arkas.db bukan UTF-8 yang valid: {}",
                path.display()
            )
        });

        if password.starts_with('\u{feff}') {
            password.remove(0);
        }

        let panjang = password.trim_end_matches(['\r', '\n']).len();
        password.truncate(panjang);

        if password.is_empty() {
            panic!("Berkas password arkas.db kosong: {}", path.display());
        }

        return password;
    }

    let daftar = dicoba
        .iter()
        .map(|path| format!("  - {}", path.display()))
        .collect::<Vec<_>>()
        .join("\n");

    let pesan = format!(
        "\n\
         ============================================================\n\
         Password pembaca arkas.db belum tersedia.\n\
         \n\
         Set KARSA_ARKAS_PWD_FILE ke berkas berisi password arkas.db\n\
         (di luar repository), misalnya di PowerShell:\n\
         \n\
         \x20 $env:KARSA_ARKAS_PWD_FILE = \"$env:USERPROFILE\\.karsa\\arkas_pwd.txt\"\n\
         \n\
         Berkas yang sudah dicoba:\n{daftar}\n\
         \n\
         Jangan memakai environment variable berisi password: Cargo\n\
         menyimpan nilainya di folder fingerprint.\n\
         Tanpa berkas ini, build debug tetap jalan tetapi fitur\n\
         'Ambil dari ARKAS' tidak aktif.\n\
         ============================================================\n"
    );

    if env::var("PROFILE").as_deref() == Ok("release") {
        panic!("{pesan}");
    }

    println!(
        "cargo:warning=Password arkas.db tidak ditemukan; fitur 'Ambil dari ARKAS' nonaktif di build ini."
    );
    String::new()
}

fn bytes(values: &[u8]) -> String {
    let mut out = String::from("[");
    for (i, value) in values.iter().enumerate() {
        if i > 0 {
            out.push_str(", ");
        }
        write!(out, "{value}").unwrap();
    }
    out.push(']');
    out
}
