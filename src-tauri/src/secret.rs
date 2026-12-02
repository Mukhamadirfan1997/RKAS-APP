//! Password arkas.db yang ditanam terenkripsi di binary KARSA.
//!
//! Nilai asli hanya ada di berkas yang ditunjuk `KARSA_ARKAS_PWD_FILE` saat
//! build dan tidak pernah menyentuh repository, config, log, atau fingerprint
//! Cargo. Saat runtime, password didekripsi sesaat, dipakai untuk membuka
//! SALINAN arkas.db, lalu dihapus dari memori oleh `Zeroizing`.
//!
//! Kunci ini sama untuk semua sekolah karena ARKAS menanamnya di aplikasinya
//! sendiri. Karena itu pengguna tidak perlu mengetik password apa pun.

use aes_gcm::aead::{Aead, KeyInit};
use aes_gcm::{Aes256Gcm, Nonce};
use zeroize::Zeroizing;

include!(concat!(env!("OUT_DIR"), "/arkas_key.rs"));

/// Kembalikan password SQLCipher arkas.db.
///
/// Pemanggil wajib memakai nilai ini sesingkat mungkin. Nilai dibungkus
/// `Zeroizing` sehingga ikut dihapus saat keluar dari scope.
///
/// String kosong berarti build dilakukan tanpa berkas password; pemanggil
/// harus menampilkan pesan ramah, bukan mencoba membuka database.
pub fn arkas_password() -> Zeroizing<String> {
    // black_box mencegah compiler melipat XOR dua konstanta menjadi satu
    // array utuh di binary.
    let key_a = std::hint::black_box(ARKAS_KEY_A);
    let key_b = std::hint::black_box(ARKAS_KEY_B);

    let mut master = Zeroizing::new([0u8; 32]);
    for (i, byte) in master.iter_mut().enumerate() {
        *byte = key_a[i] ^ key_b[i];
    }

    let cipher = Aes256Gcm::new_from_slice(&*master).expect("kunci internal tidak valid");
    let plaintext = cipher
        .decrypt(Nonce::from_slice(&ARKAS_NONCE), ARKAS_CIPHERTEXT.as_slice())
        .expect("data kunci internal rusak");

    let password = String::from_utf8(plaintext).expect("data kunci internal bukan UTF-8");

    Zeroizing::new(password)
}

#[cfg(test)]
mod tests {
    use super::*;

    /// Build uji boleh berjalan tanpa berkas password; dalam kondisi itu
    /// fungsi harus mengembalikan string kosong (bukan panic).
    #[test]
    fn password_dapat_didekripsi_dua_kali() {
        let pertama = arkas_password();
        let kedua = arkas_password();

        assert_eq!(*pertama, *kedua);
    }

    #[test]
    fn kunci_terpecah_dua() {
        assert_ne!(ARKAS_KEY_A, ARKAS_KEY_B);
    }
}
