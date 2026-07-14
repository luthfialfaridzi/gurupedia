<?php
/**
 * config.php — Konfigurasi Sentral Gurupedia
 * 
 * File ini berisi semua kredensial dan pengaturan penting.
 * JANGAN upload file ini ke repository publik!
 * JANGAN biarkan file ini bisa diakses via browser! (sudah diblock di .htaccess)
 */

// ==========================================
// KREDENSIAL DATABASE MANAGER
// ==========================================
// User MySQL yang punya akses CREATE/DROP DATABASE & USER
define('DB_MGR_HOST', '172.17.0.1');    // Gunakan 'localhost' jika tanpa Docker
define('DB_MGR_USER', 'db_manager');
define('DB_MGR_PASS', 'GANTI_DENGAN_PASSWORD_ASLI_DI_SERVER'); // JANGAN taruh password asli di sini kalau file ini bakal ke-commit ke Git

// ==========================================
// PENGATURAN APLIKASI
// ==========================================
define('SOURCECODE_ZIP', '_core/sourcecode.zip');  // Nama file ZIP sumber RDM
define('APP_NAME', 'Gurupedia');
define('APP_DOMAIN', 'gurupedia.online');

// ==========================================
// DAFTAR JENJANG YANG DIDUKUNG
// ==========================================
define('SUPPORTED_JENJANG', serialize(['ra', 'mi', 'mts', 'ma']));

// ==========================================
// HARGA LAYANAN (per tahun)
// ==========================================
define('HARGA_1_JENJANG', 250000);
define('HARGA_2_JENJANG', 400000);
define('HARGA_3_JENJANG', 550000);
define('HARGA_4_JENJANG', 650000);

/**
 * Helper: Mendapatkan koneksi database manager
 * @return mysqli|false
 */
function get_db_manager_connection() {
    $conn = @new mysqli(DB_MGR_HOST, DB_MGR_USER, DB_MGR_PASS);
    if ($conn->connect_error) {
        return false;
    }
    return $conn;
}

/**
 * Helper: Mendapatkan koneksi database manager (procedural)
 * @return mysqli|false
 */
function get_db_manager_connection_proc() {
    $conn = @mysqli_connect(DB_MGR_HOST, DB_MGR_USER, DB_MGR_PASS);
    return $conn ?: false;
}
