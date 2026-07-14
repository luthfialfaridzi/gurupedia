# Gurupedia - Portal Rapor Digital Madrasah (RDM) Auto-Generator

Gurupedia adalah platform manajemen otomatis untuk mengelola berbagai instansi Rapor Digital Madrasah (RDM) dalam satu server. Dengan sistem ini, Anda tidak perlu lagi melakukan setup database, copy file manual, atau setting port Apache satu per satu. Semuanya dilakukan secara otomatis hanya dengan 1 kali klik dari panel admin!

## 🚀 Fitur Utama
- **Auto-Extract RDM**: Membuat instansi RDM baru (RA/MI/MTs/MA) murni dari `_core/sourcecode.zip`.
- **Auto-Database**: Membuat database dan user MySQL baru secara otomatis untuk setiap jenjang, lengkap dengan password acak (8 karakter) yang disimpan ke `db_credentials.json` di folder jenjang terkait.
- **Metode Full Copy (Mandiri)**: Setiap sekolah memiliki folder aplikasinya sendiri, sangat aman dan tidak bentrok antar sekolah saat update.
- **Portal Terintegrasi**: Halaman depan (`index.php`) otomatis mendeteksi dan menampilkan daftar sekolah yang sudah dibuat.
- **Manajemen Bersih**: Fitur hapus sekolah akan menghapus folder dan database MySQL terkait secara bersih hingga ke akarnya.
- **Backup & Restore SQL**: Bisa backup database sekolah jadi file `.sql` dan restore dari file `.sql` langsung dari dashboard admin.
- **Keamanan (Security)**:
  - File core aplikasi dipisahkan ke dalam folder `_core` yang diblokir aksesnya via `.htaccess`.
  - Password admin di-hash dengan bcrypt (`password_hash`), bukan disimpan plaintext.
  - Semua form di dashboard admin (generate, edit, hapus, reset DB, backup/restore SQL) dilindungi **CSRF token** — request tanpa token yang valid otomatis ditolak.
  - Login admin punya **rate limiting**: setelah 5 kali gagal berturut-turut, login dikunci otomatis selama 5 menit.

---

## 🛠️ Persyaratan Sistem (Requirements)
Agar sistem auto-generator ini berjalan mulus, pastikan server (Ubuntu/Debian) Anda memiliki:
1. **Web Server**: Apache2 (mendukung `.htaccess` / `AllowOverride All`, dan ekstensi `.php`).
2. **Syarat Hosting & PHP**:
   - Wajib menggunakan **PHP 7.2** khusus untuk folder RDM tiap sekolah (RDM akan Error 500 di PHP 8.x).
   - Ekstensi **Ioncube Loader PHP 7.2** harus aktif.
   - Ekstensi `curl`, `mysqli`, `zip`, `json`, `mbstring`, `gd`, `xml` harus aktif.
   - Fungsi `exec()` dan `passthru()` **tidak boleh** ada di `disable_functions` (dipakai untuk extract zip, backup, dan restore SQL).
3. **MySQL/MariaDB**: User manager (`db_manager` atau semacamnya) dengan hak akses `CREATE DATABASE`, `CREATE USER`, `DROP DATABASE`, `DROP USER`, dan `GRANT OPTION`.
4. **Sistem Operasi**: Aplikasi `unzip`, `mysql`, dan `mysqldump` harus terinstal dan ada di `$PATH`.
   ```bash
   sudo apt-get update
   sudo apt-get install unzip mysql-client
   ```

---

## ⚙️ Cara Instalasi & Konfigurasi

### 1. Struktur Folder
Pastikan file diletakkan di public_html / DocumentRoot (contoh: `/var/www/html/gurupedia/`). Struktur yang benar adalah:
```text
gurupedia/
├── _core/                    # Folder sistem backend (Jangan dihapus, diblokir dari akses publik)
│   ├── admin_auth.json       # Kredensial admin (password ter-hash bcrypt) — dibuat otomatis saat registrasi pertama
│   ├── admin_auth.php        # Script backend autentikasi (login/registrasi/lupa password + CSRF + rate limit)
│   ├── config.php            # Konfigurasi Sentral (kredensial DB manager, harga layanan, jenjang yang didukung)
│   ├── install.sh            # Installer offline via bash (Opsional)
│   └── sourcecode.zip        # Master file RDM murni (WAJIB ADA, disalin manual — belum ikut di repo ini)
├── _docs/                    # Dokumentasi & aset gambar
├── _template/                # Template index.php untuk setiap portal sekolah baru
├── .htaccess                 # Aturan routing & blokir akses file sensitif (harus ada)
├── admin.php                 # Halaman Dashboard Admin & Generator sekolah
├── index.php                 # Halaman Portal Utama (Daftar Sekolah)
├── register.html             # Halaman informasi pendaftaran / harga (statis, belum terhubung ke backend)
└── README.md
```

> `_core/sourcecode.zip` tidak disertakan di repo ini — Anda harus menaruh file ZIP master RDM (versi resmi dari Kemenag) secara manual di path tersebut sebelum bisa generate sekolah baru.

### 2. Konfigurasi Database Manager (`_core/config.php`)
Repo ini **tidak menyertakan** `_core/config.php` asli (sengaja di-`.gitignore` biar kredensial database gak ikut ter-upload ke Git). Yang ada cuma `_core/config.example.php` sebagai contoh.

Langkah setup di server:
```bash
cd _core
cp config.example.php config.php
nano config.php   # lalu isi kredensial asli
```
Sesuaikan konstanta berikut di `config.php` (hasil copy):
```php
define('DB_MGR_HOST', '172.17.0.1');   // Gunakan 'localhost' jika tanpa Docker
define('DB_MGR_USER', 'db_manager');
define('DB_MGR_PASS', 'GANTI_DENGAN_PASSWORD_ASLI');
```
> **Penting:** User database di atas wajib punya privilege `CREATE DATABASE`, `CREATE USER`, `DROP DATABASE`, `DROP USER`, dan `GRANT OPTION` — sistem butuh ini untuk bikin database + user baru secara otomatis tiap generate sekolah.
>
> **Keamanan:** Jangan pernah commit `config.php` (hasil copy) ke Git — sudah diblokir lewat `.gitignore`, tapi tetap double-check sebelum `git push`, terutama kalau kamu copy-paste manual project ini ke folder/repo baru. Pastikan juga `.htaccess` tetap memblokir akses langsung ke `config.php` dari browser (sudah otomatis, jangan dihapus aturannya).

### 3. Registrasi & Login Admin
`_core/admin_auth.json` juga sengaja **tidak ikut di-Git** (berisi username, email, dan password admin — data pribadi, bukan source code). Karena file ini belum ada saat pertama kali clone/deploy, sistem otomatis mendeteksi belum ada admin terdaftar dan akan meminta registrasi.

Berbeda dari sistem "password default", Gurupedia memakai **registrasi admin sekali pakai**:
1. Akses `http://domainanda.com/admin.php` untuk pertama kali.
2. Karena belum ada admin terdaftar, Anda akan diarahkan ke **form Registrasi Admin** (bukan login).
3. Isi Username, Email (dipakai untuk pemulihan password), dan Password.
4. Setelah submit, data akan disimpan (password ter-hash bcrypt) ke `_core/admin_auth.json`, dan Anda otomatis bisa login setelahnya.
5. Registrasi ini **hanya bisa dilakukan sekali** — setelah `admin_auth.json` ada, form yang muncul otomatis berganti jadi form Login.

**Lupa Password?**
Klik "Lupa Password?" di halaman login, lalu masukkan email yang didaftarkan saat registrasi. Jika email cocok, Anda langsung bisa membuat password baru.
> ⚠️ **Catatan desain (disengaja):** Verifikasi ini hanya mengecek kecocokan email yang tersimpan — **tidak ada pengiriman OTP/link ke email sungguhan**. Ini pilihan desain untuk kesederhanaan (server belum terhubung SMTP). Konsekuensinya: siapapun yang tahu email admin yang terdaftar bisa mengganti password admin. Untuk mitigasi, sistem sudah dilengkapi rate limiting (maks. 5 percobaan sebelum dikunci 5 menit) pada langkah verifikasi email ini. Jika suatu saat ingin upgrade ke verifikasi OTP/email asli, cukup ubah bagian `recover_verify` di `_core/admin_auth.php`.

---

## 📖 Cara Penggunaan

### Membuat Sekolah Baru
1. Akses halaman Admin: `http://domainanda.com/admin.php`, lalu login.
2. Isi **Nama Yayasan/Madrasah**, **Slug Folder (URL)** — huruf kecil/angka/strip saja, dan **Alamat Lengkap**.
3. Pilih **Jenjang Layanan** (RA / MI / MTs / MA) yang diaktifkan.
4. Klik **🚀 Buat Sekolah & Generate Database**.
5. Sistem otomatis: menyalin template folder → mengekstrak `sourcecode.zip` per jenjang aktif → membuat database + user MySQL (password digenerate acak) → menyimpan kredensial ke `db_credentials.json`.
6. Kredensial database yang baru dibuat akan ditampilkan langsung di layar — segera dicatat/dicopy, karena dipakai untuk instalasi awal RDM di masing-masing jenjang.

### Mengelola Sekolah (Edit)
Dari dashboard, klik ikon ⚙️ pada sekolah untuk: aktif/nonaktifkan jenjang, generate ulang kredensial database (jika hilang), reset password database, serta backup/restore file `.sql`.

### Menghapus Sekolah
Klik ikon 🗑️ pada sekolah di dashboard, lalu konfirmasi. **Peringatan:** aksi ini menghapus permanen seluruh folder sekolah **dan** database + user MySQL terkait di semua jenjang — tidak bisa dikembalikan.

---

## 💡 Troubleshooting (Solusi Masalah)

**1. Proses Buat Sekolah Stuck / Error 500**
- Pastikan ekstensi PHP `exec()` tidak di-disable di `php.ini`.
- Pastikan versi PHP benar-benar **PHP 7.2** aktif untuk folder web sekolah (RDM akan Error 500 di PHP 8.x).
- Pastikan IonCube Loader terinstal dengan benar (`php -v` harus memunculkan tulisan IonCube).
- Pastikan `_core/sourcecode.zip` ada dan tidak corrupt.

**2. Gagal Download File Update di dalam RDM**
Jika RDM menampilkan tulisan "Gagal Mengunduh File Update", hal ini biasanya terjadi karena:
- Server Kemenag pusat sedang down atau memindahkan repositori pembaruannya.
- Solusi: Lakukan update secara manual (offline) dengan mengekstrak file ZIP update resmi dari Kemenag langsung ke dalam direktori aplikasi sekolah yang dituju (misal: ekstrak dan timpa ke `/az-zahroh/ra/`).

**3. Menu RDM Kurang Lengkap (Tidak ada cetak rapor)**
- Ini bukan bug aplikasi Gurupedia. Menu Cetak Rapor hanya akan muncul jika Anda login menggunakan akun **Guru / Wali Kelas**. Jika login menggunakan NUPTK Proktor/Admin, menu tersebut memang disembunyikan oleh sistem resmi RDM.

**4. "Sesi keamanan tidak valid / kadaluarsa" saat submit form admin**
- Ini adalah proteksi CSRF. Biasanya terjadi kalau tab dashboard sudah dibuka terlalu lama (session habis) atau membuka 2 tab admin berbeda secara bersamaan. Solusi: refresh halaman `admin.php`, lalu ulangi aksinya.

**5. "Terlalu banyak percobaan gagal" saat login**
- Ini rate limiting anti brute-force. Tunggu 5 menit lalu coba lagi, atau pastikan tidak salah ketik username/password.

---
Dikembangkan khusus untuk kebutuhan instalasi serentak. 🚀
