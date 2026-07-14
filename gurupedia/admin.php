<?php
// admin.php - Dashboard Manajemen Sekolah & Auto-Generator
require_once '_core/config.php';
require_once '_core/admin_auth.php';

$message = "";
$messageType = "";
$baseDir = __DIR__;
$zipFile = $baseDir . '/' . SOURCECODE_ZIP;

// Fungsi copy directory (didefinisikan di top-level agar tidak redeclare)
function copy_dir($src, $dst) {
    $dir = opendir($src);
    @mkdir($dst);
    while(false !== ( $file = readdir($dir)) ) {
        if (( $file != '.' ) && ( $file != '..' )) {
            if ( is_dir($src . '/' . $file) ) {
                copy_dir($src . '/' . $file, $dst . '/' . $file);
            } else {
                copy($src . '/' . $file, $dst . '/' . $file);
            }
        }
    }
    closedir($dir);
}

$generated_credentials = []; // Array untuk menampung kredensial DB yang baru dibuat

// Fungsi hapus directory recursive
function delete_dir($target) {
    if (is_link($target)) {
        @unlink($target);
    } elseif (is_dir($target)) {
        @chmod($target, 0777);
        $files = array_diff(scandir($target), array('.', '..'));
        foreach ($files as $file) {
            delete_dir($target . '/' . $file);
        }
        @rmdir($target);
    } elseif (is_file($target)) {
        @chmod($target, 0777);
        @unlink($target);
    }
}

// Fungsi Copy RDM (Full Copy Mandiri)
function build_rdm_from_zip($baseDir, $jDir) {
    $zipFile = $baseDir . '/_core/sourcecode.zip';
    if (!file_exists($zipFile)) {
        return false; // Source code zip belum ada
    }
    
    // Ekstrak langsung murni dari ZIP sourcecode
    exec("unzip -q " . escapeshellarg($zipFile) . " -d " . escapeshellarg($jDir));

    // Pastikan folder untuk upload/backup ada (biasanya RDM butuh ini tapi tidak ikut ter-extract)
    $empty_folders = ['__uploads', 'backup', 'berkas', 'file_upload'];
    foreach ($empty_folders as $ef) {
        if (!is_dir($jDir . '/' . $ef)) {
            @mkdir($jDir . '/' . $ef, 0755);
        }
    }

    return true;
}

// Fungsi Otomatisasi Database RDM
function create_rdm_db($slug, $jenjang, $jDir) {
    $host = DB_MGR_HOST;
    $user = DB_MGR_USER;
    $pass = DB_MGR_PASS;
    
    $conn = @new mysqli($host, $user, $pass);
    if ($conn->connect_error) {
        return ['error' => 'Gagal koneksi ke MySQL: ' . $conn->connect_error];
    }
    
    $clean_slug = preg_replace('/[^a-z0-9]/', '', $slug);
    $clean_jenjang = strtolower(preg_replace('/[^a-z0-9]/', '', $jenjang));
    
    $db_name = "rdm_" . $clean_slug . "_" . $clean_jenjang;
    $db_user = substr($clean_slug . "_" . $clean_jenjang, 0, 32); 
    $db_pass = substr(str_shuffle('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'), 0, 8);
    
    $conn->query("CREATE DATABASE IF NOT EXISTS `$db_name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $conn->query("DROP USER IF EXISTS '$db_user'@'%'");
    $conn->query("CREATE USER '$db_user'@'%' IDENTIFIED WITH mysql_native_password BY '$db_pass'");
    $conn->query("GRANT ALL PRIVILEGES ON `$db_name`.* TO '$db_user'@'%'");
    $conn->query("GRANT PROCESS ON *.* TO '$db_user'@'%'");
    $conn->query("FLUSH PRIVILEGES");
    $conn->close();
    
    $cred = [
        'jenjang' => strtoupper($jenjang),
        'host' => DB_MGR_HOST,
        'db_name' => $db_name,
        'db_user' => $db_user,
        'db_pass' => $db_pass
    ];
    
    // Simpan kredensial ke dalam file JSON agar tidak hilang
    if (is_dir($jDir)) {
        file_put_contents($jDir . '/db_credentials.json', json_encode($cred, JSON_PRETTY_PRINT));
    }
    
    return $cred;
}

// ==========================================
// HANDLE FORM SUBMISSION (GENERATE / EDIT / DELETE)
// ==========================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action']) && !csrf_valid()) {
    $message = "Sesi keamanan tidak valid / kadaluarsa. Silakan muat ulang halaman dan coba lagi.";
    $messageType = "error";
}
elseif ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['action'])) {
    
    // ----------------------------------------
    // AKSI: HAPUS SEKOLAH
    // ----------------------------------------
    if ($_POST['action'] == 'delete') {
        $slug = $_POST['slug_sekolah'] ?? '';
        if (preg_match('/^[a-z0-9_-]+$/', $slug) && !in_array($slug, ['_template', 'assets'])) {
            $targetDir = $baseDir . '/' . $slug;
            if (is_dir($targetDir)) {
                // Hapus otomatis seluruh database dan user MySQL
                $conn = get_db_manager_connection_proc();
                
                if ($conn) {
                    $all_jenjang = ['ra', 'mi', 'mts', 'ma'];
                    foreach ($all_jenjang as $j) {
                        $cred_file = $targetDir . '/' . $j . '/db_credentials.json';
                        if (file_exists($cred_file)) {
                            $cred = json_decode(file_get_contents($cred_file), true);
                            if (!empty($cred['db_name']) && !empty($cred['db_user'])) {
                                $dbName = mysqli_real_escape_string($conn, $cred['db_name']);
                                $dbUser = mysqli_real_escape_string($conn, $cred['db_user']);
                                mysqli_query($conn, "DROP DATABASE IF EXISTS `$dbName`");
                                mysqli_query($conn, "DROP USER IF EXISTS '$dbUser'@'%'");
                            }
                        }
                    }
                    mysqli_close($conn);
                }

                delete_dir($targetDir);
                $message = "Sukses! Sekolah '$slug' beserta file dan seluruh databasenya berhasil dihapus total.";
                $messageType = "success";
            }
        }
    }
    
    // ----------------------------------------
    // AKSI: RESET / GENERATE DATABASE JENJANG SPESIFIK
    // ----------------------------------------
    elseif ($_POST['action'] == 'reset_db') {
        $slug = $_POST['slug_sekolah'] ?? '';
        $jenjang = $_POST['reset_jenjang'] ?? '';
        if (preg_match('/^[a-z0-9_-]+$/', $slug) && is_dir($baseDir . '/' . $slug . '/' . strtolower($jenjang))) {
            $jDir = $baseDir . '/' . $slug . '/' . strtolower($jenjang);
            $db_result = create_rdm_db($slug, $jenjang, $jDir);
            if (!isset($db_result['error'])) {
                $generated_credentials[] = $db_result;
                $message = "Sukses! Kredensial Database untuk jenjang $jenjang berhasil di-generate/reset.";
                $messageType = "success";
            } else {
                $message = "Gagal memanipulasi database: " . $db_result['error'];
                $messageType = "error";
            }
        }
    }
    
    // ----------------------------------------
    // AKSI: EDIT SEKOLAH (Enable/Disable Jenjang)
    // ----------------------------------------
    elseif ($_POST['action'] == 'edit') {
        $slug = $_POST['slug_sekolah'] ?? '';
        $jenjang = $_POST['jenjang'] ?? [];
        
        if (preg_match('/^[a-z0-9_-]+$/', $slug) && is_dir($baseDir . '/' . $slug)) {
            $destDir = $baseDir . '/' . $slug;
            $indexPath = $destDir . '/index.php';
            
            $old_html = @file_get_contents($indexPath);
            preg_match('/<h1>(.*?)<\/h1>/', $old_html, $m_name);
            $nama_yayasan = $m_name[1] ?? 'Nama Yayasan';
            preg_match('/<p class="sub">(.*?)<\/p>/', $old_html, $m_addr);
            $alamat_sekolah = $m_addr[1] ?? 'Alamat Sekolah';

            $html = file_get_contents($baseDir . '/_template/index.php');
            $html = str_replace('{{NAMA_YAYASAN}}', $nama_yayasan, $html);
            $html = str_replace('{{ALAMAT_SEKOLAH}}', $alamat_sekolah, $html);
            $html = str_replace('{{SLUG_SEKOLAH}}', $slug, $html);

            $all_jenjang = ['ra', 'mi', 'mts', 'ma'];
            $extract_errors = 0;

            foreach ($all_jenjang as $j) {
                $jDir = $destDir . '/' . $j;
                if (!in_array(strtoupper($j), $jenjang)) {
                    $pattern = '/<a href="' . $j . '\/" class="jenjang-card">(.*?)<div class="jenjang-btn">Masuk →<\/div>\s*<\/a>/s';
                    $replacement = '<div class="jenjang-card" style="opacity:.5;cursor:default;pointer-events:none;">$1<div class="jenjang-btn" style="background:#d1d5db;color:#6b7280;">Segera Hadir</div></div>';
                    $html = preg_replace($pattern, $replacement, $html);
                } else {
                    if (!is_dir($jDir)) {
                        mkdir($jDir);
                        $success = build_rdm_from_zip($baseDir, $jDir);
                        if (!$success) {
                            $extract_errors++;
                        } else {
                            // Ekstrak berhasil, buatkan database otomatis karena ini jenjang baru
                            $db_result = create_rdm_db($slug, $j, $jDir);
                            if (!isset($db_result['error'])) {
                                $generated_credentials[] = $db_result;
                            }
                        }
                    } else {
                        // Folder sudah ada, dan ini adalah aksi 'edit' biasa (Simpan Pengaturan)
                        // Kita TIDAK otomatis buatkan kredensial di sini jika hilang. Biarkan user tekan "Generate DB Kredensial" agar tidak mengganggu DB lama.
                    }
                }
            }
            
            // Auto redirect if only 1 jenjang
            if (count($jenjang) === 1) {
                $j_redirect = strtolower($jenjang[0]);
                $redirect_block = "<?php\nheader('Location: ' . '{$j_redirect}/');\nexit;\n?>\n";
                // Ensure it's not already there
                $html = preg_replace('/<\?php\s*header.*?\?>\s*/s', '', $html);
                $html = $redirect_block . $html;
            } else {
                $html = preg_replace('/<\?php\s*header.*?\?>\s*/s', '', $html);
            }
            
            file_put_contents($indexPath, $html);
            if ($extract_errors > 0) {
                $message = "Pengaturan disimpan, tapi gagal mengekstrak ZIP pada beberapa jenjang baru.";
                $messageType = "error";
            } else {
                if (empty($message)) {
                    $message = "Sukses! Layanan untuk '$slug' berhasil diperbarui.";
                    $messageType = "success";
                }
            }
        }
    }

    // ----------------------------------------
    // AKSI: BACKUP / RESTORE SQL
    // ----------------------------------------
    elseif ($_POST['action'] == 'backup_sql') {
        $slug = $_POST['slug'];
        $jenjang = $_POST['jenjang'];
        $cred_file = __DIR__ . '/' . $slug . '/' . strtolower($jenjang) . '/db_credentials.json';
        if (file_exists($cred_file)) {
            $cred = json_decode(file_get_contents($cred_file), true);
            $filename = "backup_{$cred['db_name']}_" . date('Y-m-d_H-i') . ".sql";
            $cmd = "mysqldump -h" . escapeshellarg($cred['host']) . " -u" . escapeshellarg($cred['db_user']) . " -p" . escapeshellarg($cred['db_pass']) . " " . escapeshellarg($cred['db_name']);
            header('Content-Type: application/sql');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            passthru($cmd);
            exit;
        }
    } elseif ($_POST['action'] == 'restore_sql') {
        $slug = $_POST['slug'];
        $jenjang = $_POST['jenjang'];
        $cred_file = __DIR__ . '/' . $slug . '/' . strtolower($jenjang) . '/db_credentials.json';
        
        if (!isset($_FILES['sql_file']) || $_FILES['sql_file']['error'] !== UPLOAD_ERR_OK) {
            $errCode = $_FILES['sql_file']['error'] ?? 'Unknown';
            header("Location: admin.php?edit=" . urlencode($slug) . "&msg=restore_upload_error_$errCode");
            exit;
        }

        if (file_exists($cred_file)) {
            $cred = json_decode(file_get_contents($cred_file), true);
            $tmp_file = $_FILES['sql_file']['tmp_name'];
            
            $conn = get_db_manager_connection_proc();
            mysqli_query($conn, "DROP DATABASE IF EXISTS `{$cred['db_name']}`");
            mysqli_query($conn, "CREATE DATABASE `{$cred['db_name']}`");
            mysqli_query($conn, "GRANT ALL PRIVILEGES ON `{$cred['db_name']}`.* TO '{$cred['db_user']}'@'%'");
            mysqli_close($conn);

            $cmd = "mysql -h" . escapeshellarg($cred['host']) . " -u" . escapeshellarg($cred['db_user']) . " -p" . escapeshellarg($cred['db_pass']) . " " . escapeshellarg($cred['db_name']) . " < " . escapeshellarg($tmp_file);
            exec($cmd, $output, $return_var);
            
            if ($return_var === 0) {
                header("Location: admin.php?edit=" . urlencode($slug) . "&msg=restore_success");
            } else {
                header("Location: admin.php?edit=" . urlencode($slug) . "&msg=restore_failed");
            }
            exit;
        }
    }

    // ----------------------------------------
    // AKSI: GENERATE BARU
    // ----------------------------------------
    elseif ($_POST['action'] == 'generate') {
        $nama_yayasan = $_POST['nama_yayasan'] ?? '';
        $alamat_sekolah = $_POST['alamat_sekolah'] ?? '';
        $slug_sekolah = $_POST['slug_sekolah'] ?? '';
        $jenjang = $_POST['jenjang'] ?? [];
        
        if (empty($nama_yayasan) || empty($alamat_sekolah) || empty($slug_sekolah)) {
            $message = "Semua kolom teks harus diisi.";
            $messageType = "error";
        } elseif (!preg_match('/^[a-z0-9_-]+$/', $slug_sekolah)) {
            $message = "Slug hanya boleh huruf kecil, angka, dan strip.";
            $messageType = "error";
        } elseif (!file_exists($zipFile)) {
            $message = "Error: File RDMhosting.zip tidak ditemukan!";
            $messageType = "error";
        } else {
            $sourceDir = $baseDir . '/_template';
            $destDir = $baseDir . '/' . $slug_sekolah;
            
            if (file_exists($destDir)) {
                $message = "Error: Folder '$slug_sekolah' sudah digunakan!";
                $messageType = "error";
            } elseif (!is_dir($sourceDir) || !file_exists($sourceDir . '/index.php')) {
                $message = "Error: Folder _template atau file _template/index.php tidak ditemukan!";
                $messageType = "error";
            } else {
                $generate_failed = false;
                
                // Copy template ke folder tujuan
                copy_dir($sourceDir, $destDir);
                
                // Validasi hasil copy
                $indexPath = $destDir . '/index.php';
                if (!file_exists($indexPath)) {
                    $generate_failed = true;
                    $message = "Error: Gagal menyalin template. Pastikan folder _template lengkap.";
                    $messageType = "error";
                }
                
                if (!$generate_failed) {
                    $html = file_get_contents($indexPath);
                    $html = str_replace('{{NAMA_YAYASAN}}', htmlspecialchars($nama_yayasan), $html);
                    $html = str_replace('{{ALAMAT_SEKOLAH}}', htmlspecialchars($alamat_sekolah), $html);
                    $html = str_replace('{{SLUG_SEKOLAH}}', htmlspecialchars($slug_sekolah), $html);
                    
                    $all_jenjang = ['ra', 'mi', 'mts', 'ma'];
                    $extract_errors = 0;

                    foreach ($all_jenjang as $j) {
                        $jDir = $destDir . '/' . $j;
                        if (!in_array(strtoupper($j), $jenjang)) {
                            delete_dir($jDir);
                            $pattern = '/<a href="' . $j . '\/" class="jenjang-card">(.*?)<div class="jenjang-btn">Masuk →<\/div>\s*<\/a>/s';
                            $replacement = '<div class="jenjang-card" style="opacity:.5;cursor:default;pointer-events:none;">$1<div class="jenjang-btn" style="background:#d1d5db;color:#6b7280;">Segera Hadir</div></div>';
                            $html = preg_replace($pattern, $replacement, $html);
                        } else {
                            $success = build_rdm_from_zip($baseDir, $jDir);
                            if (!$success) {
                                $extract_errors++;
                            } else {
                                $db_result = create_rdm_db($slug_sekolah, $j, $jDir);
                                if (!isset($db_result['error'])) {
                                    $generated_credentials[] = $db_result;
                                }
                            }
                        }
                    }
                    
                    // Auto redirect if only 1 jenjang
                    if (count($jenjang) === 1) {
                        $j_redirect = strtolower($jenjang[0]);
                        $redirect_block = "<?php\nheader('Location: ' . '{$j_redirect}/');\nexit;\n?>\n";
                        $html = preg_replace('/<\?php\s*header.*?\?>\s*/s', '', $html);
                        $html = $redirect_block . $html;
                    } else {
                        $html = preg_replace('/<\?php\s*header.*?\?>\s*/s', '', $html);
                    }
                    
                    file_put_contents($indexPath, $html);
                    if ($extract_errors > 0) {
                        $message = "Folder sekolah terbuat, tapi gagal mengekstrak ZIP.";
                        $messageType = "error";
                    } else {
                        $message = "Sukses! Klien baru berhasil dibuat. Silakan install RDM dengan kredensial di bawah ini.";
                        $messageType = "success";
                    }
                }
                
                // ROLLBACK: Jika gagal, hapus folder yang sudah terlanjur dibuat
                if ($generate_failed && is_dir($destDir)) {
                    delete_dir($destDir);
                }
            }
        }
    }
}

// ==========================================
// MENDAPATKAN DAFTAR SEKOLAH AKTIF
// ==========================================
$schools = [];
$ignore_dirs = ['.', '..', '_template', 'assets', '_core_rdm'];
if ($handle = opendir($baseDir)) {
    while (false !== ($entry = readdir($handle))) {
        if (!in_array($entry, $ignore_dirs) && is_dir($baseDir . '/' . $entry)) {
            if (file_exists($baseDir . '/' . $entry . '/index.php')) {
                $html_content = file_get_contents($baseDir . '/' . $entry . '/index.php');
                preg_match('/<h1>(.*?)<\/h1>/', $html_content, $matches);
                $school_name = $matches[1] ?? 'Tanpa Nama';
                
                $active_jenjang = [];
                $all_j = ['ra', 'mi', 'mts', 'ma'];
                foreach ($all_j as $j) {
                    if (strpos($html_content, '<a href="' . $j . '/" class="jenjang-card">') !== false) {
                        $active_jenjang[] = strtoupper($j);
                    }
                }
                
                $schools[] = [
                    'slug' => $entry,
                    'name' => $school_name,
                    'jenjang' => $active_jenjang
                ];
            }
        }
    }
    closedir($handle);
}

$is_edit = false;
$edit_school = null;
if (isset($_GET['edit'])) {
    $edit_slug = $_GET['edit'];
    foreach ($schools as $s) {
        if ($s['slug'] === $edit_slug) {
            $is_edit = true;
            $edit_school = $s;
            break;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Dashboard Admin — Gurupedia</title>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
  <style>
    :root {
      --green:   #1a7c4f; --green2:  #24a86a; --gold:    #d4a017;
      --cream:   #fdf8f0; --text:    #1a2e22; --muted:   #6b7c72;
      --card-bg: #ffffff; --border:  #e2ede7; --radius:  14px;
      --danger:  #dc2626; --danger-hover: #b91c1c;
    }
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: 'Plus Jakarta Sans', sans-serif; background: #f4f7f6; color: var(--text); padding: 40px 20px; }
    
    .dashboard { max-width: 1000px; margin: 0 auto; display: grid; grid-template-columns: 1fr 440px; gap: 24px; }
    .panel { background: #fff; border-radius: var(--radius); padding: 28px; box-shadow: 0 10px 40px rgba(0,0,0,.04); border: 1px solid var(--border); align-self: start; }
    
    .header h1 { font-size: 22px; color: var(--green); margin-bottom: 5px; }
    .header p { font-size: 13px; color: var(--muted); margin-bottom: 24px; padding-bottom: 20px; border-bottom: 1px solid var(--border); }

    .form-group { margin-bottom: 16px; }
    label.block-label { display: block; font-size: 13px; font-weight: 700; margin-bottom: 8px; }
    input[type="text"] { width: 100%; padding: 10px 12px; font-family: inherit; font-size: 13px; border: 1.5px solid var(--border); border-radius: 8px; background: #f9fbfaf5; transition: 0.2s; }
    input[type="text"]:focus { outline: none; border-color: var(--green); background: #fff; }
    input[type="text"]:disabled { background: #f3f4f6; color: #9ca3af; cursor: not-allowed; }

    .checkbox-group { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
    .checkbox-item { display: flex; align-items: center; gap: 8px; background: #f9fbfaf5; border: 1.5px solid var(--border); padding: 8px 12px; border-radius: 8px; cursor: pointer; transition: .2s; }
    .checkbox-item:hover { border-color: var(--green); }
    .checkbox-item input { accent-color: var(--green); width: 16px; height: 16px; }

    button.btn-primary { width: 100%; background: var(--green); color: #fff; border: none; padding: 14px; font-size: 14px; font-weight: 700; border-radius: 8px; cursor: pointer; margin-top: 10px; transition: 0.2s; }
    button.btn-primary:hover { background: var(--green2); }

    .alert { padding: 14px; border-radius: 8px; font-size: 13px; font-weight: 600; margin-bottom: 20px; line-height: 1.5;}
    .alert.success { background: #e6fff0; color: #10633b; border: 1px solid #a3e8c3; }
    .alert.error { background: #ffe6e6; color: #a11a1a; border: 1px solid #f2bcbc; }
    
    /* DB CREDENTIALS TABLE */
    .db-table { width: 100%; border-collapse: collapse; margin-top: 12px; background: #fff; border-radius: 8px; overflow: hidden; border: 1px solid var(--border); }
    .db-table th { background: var(--green); color: #fff; font-size: 11px; text-transform: uppercase; padding: 8px; text-align: left; }
    .db-table td { padding: 8px; font-size: 12px; border-bottom: 1px solid var(--border); font-family: monospace; }
    .db-table tr:last-child td { border-bottom: none; }
    .copy-btn { background: #f3f4f6; border: 1px solid #d1d5db; border-radius: 4px; padding: 2px 6px; font-size: 10px; cursor: pointer; float: right; color:#000; }
    .copy-btn:hover { background: #e5e7eb; }

    .view-btn { display: inline-block; margin-top: 12px; background: var(--gold); color: #000; text-decoration: none; padding: 8px 16px; border-radius: 6px; font-size: 13px; font-weight: 700;}

    /* JENJANG BOX (ACCORDION) */
    .jenjang-box { border: 1.5px solid var(--border); border-radius: 10px; padding: 16px; margin-bottom: 12px; background: #fff; transition: 0.2s; }
    .jenjang-box.active { border-color: var(--green2); background: #fdfdfd; box-shadow: 0 4px 14px rgba(26,124,79,.05); }
    .jenjang-box.inactive { opacity: 0.7; background: #f9fbfaf5; }
    
    .btn-toggle-cred { background: #fff5e6; color: var(--gold); border: 1px solid #fcd386; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 6px; cursor: pointer; transition: 0.2s; }
    .btn-toggle-cred:hover { background: #fcd386; color: #fff; }

    .btn-reset { background: #eef2ff; border: 1px solid #c7d2fe; color: #4f46e5; font-size: 10px; padding: 4px 8px; border-radius: 4px; cursor: pointer; display: inline-block; font-weight:600;}
    .btn-reset:hover { background: #c7d2fe; }

    /* TABLE STYLES (PANEL KIRI) */
    .school-list { display: flex; flex-direction: column; gap: 12px; }
    .school-item { border: 1px solid var(--border); padding: 16px; border-radius: 10px; display: flex; justify-content: space-between; align-items: center; transition: 0.2s; background: #fff; }
    .school-item:hover { border-color: var(--green); box-shadow: 0 4px 12px rgba(26,124,79,.08); }
    .school-info h3 { font-size: 15px; font-weight: 700; margin-bottom: 4px; }
    .school-info p { font-size: 12px; color: var(--muted); }
    .school-info a { color: var(--green); text-decoration: none; font-weight: 600; }
    
    .badges { display: flex; gap: 4px; margin-top: 8px; }
    .badge { background: #edf7f2; color: var(--green); border-radius: 6px; padding: 3px 8px; font-size: 10px; font-weight: 700; }
    .badge-off { background: #f3f4f6; color: #9ca3af; }
    .badge-danger { background: #fceceb; color: var(--danger); border: 1px solid #f5c2c7; }

    /* ACTIONS */
    .action-group { display: flex; gap: 8px; }
    .btn-icon { width: 36px; height: 36px; border-radius: 8px; border: none; display: flex; align-items: center; justify-content: center; cursor: pointer; transition: .2s; font-size: 16px; }
    .btn-edit { background: #fff5e6; border: 1px solid #fcd386; color: var(--gold); text-decoration: none; }
    .btn-edit:hover { background: #fcd386; }
    .btn-view { background: #e8f7ee; border: 1px solid #a3e8c3; color: var(--green); text-decoration: none; }
    .btn-view:hover { background: #a3e8c3; }
    .btn-delete { background: #fee2e2; border: 1px solid #fca5a5; color: var(--danger); }
    .btn-delete:hover { background: var(--danger); color: #fff; }
    
    .btn-cancel { display: block; text-align: center; font-size: 12px; color: var(--muted); margin-top: 16px; text-decoration: none; font-weight: 600; }
    .btn-cancel:hover { color: var(--danger); }

    @media (max-width: 800px) {
      .dashboard { grid-template-columns: 1fr; }
    }
  </style>
  <script>
    <?php if(isset($_GET['msg'])): ?>
      <?php if($_GET['msg'] == 'restore_success'): ?>
        alert('✅ Database berhasil di-restore dari file SQL!');
      <?php elseif($_GET['msg'] == 'restore_failed'): ?>
        alert('❌ Gagal melakukan restore! Format SQL mungkin tidak valid atau rusak.');
      <?php elseif(strpos($_GET['msg'], 'restore_upload_error_1') !== false): ?>
        alert('❌ Gagal unggah file SQL! Ukuran file terlalu besar.');
      <?php elseif(strpos($_GET['msg'], 'restore_upload_error_') !== false): ?>
        alert('❌ Gagal mengunggah file SQL! Error code: ' + '<?= htmlspecialchars($_GET['msg']) ?>');
      <?php endif; ?>
      window.history.replaceState(null, null, window.location.pathname + "?edit=<?= urlencode($_GET['edit'] ?? '') ?>");
    <?php endif; ?>

    function copyText(elId) {
      var copyText = document.getElementById(elId);
      var textArea = document.createElement("textarea");
      textArea.value = copyText.textContent;
      document.body.appendChild(textArea);
      textArea.select();
      document.execCommand("Copy");
      textArea.remove();
      alert("Teks berhasil dicopy: " + copyText.textContent);
    }

    function toggleCred(id) {
      var el = document.getElementById(id);
      if (el.style.display === "none") {
        el.style.display = "block";
      } else {
        el.style.display = "none";
      }
    }

    function submitReset(jenjang) {
      if(confirm("Tindakan ini akan membuat Username dan Password Database BARU untuk jenjang " + jenjang + "!\n\nPastikan Anda segera mengupdate Kredensial di RDM jika sudah pernah diinstall.\n\nLanjutkan?")) {
        document.getElementById('reset_jenjang_input').value = jenjang;
        document.getElementById('resetForm').submit();
      }
    }

    function showRestoreModal(slug, jenjang) {
      document.getElementById('restore_slug').value = slug;
      document.getElementById('restore_jenjang').value = jenjang;
      document.getElementById('restoreModal').style.display = 'flex';
    }
  </script>
</head>
<body>

<div style="max-width: 1000px; margin: 0 auto 20px;">
  <a href="/" style="color:var(--green); text-decoration:none; font-size:14px; font-weight:700;">&larr; Kembali ke Portal Utama</a>
</div>

<div class="dashboard">

  <!-- PANEL KIRI: DAFTAR SEKOLAH -->
  <div class="panel">
    <div class="header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
      <div>
        <h1>🏢 Manajemen Sekolah</h1>
        <p>Daftar klien yang aktif di server Gurupedia</p>
      </div>
      <div>
        <a href="admin.php?logout=1" style="background:#ef4444; color:white; padding:8px 16px; border-radius:8px; text-decoration:none; font-weight:600; font-size:13px;">Keluar</a>
      </div>
    </div>
    
    <div style="margin-bottom: 20px;">
      <input type="text" id="searchInput" placeholder="Cari nama sekolah atau url slug..." style="width: 100%; padding: 12px; border-radius: 8px; border: 1px solid #d1d5db; outline: none; font-size: 14px;" onkeyup="searchSchool()">
    </div>
    
    <?php if(count($schools) > 0): ?>
      <div class="school-list">
        <?php foreach($schools as $school): ?>
          <div class="school-item">
            <div class="school-info">
              <h3><?= htmlspecialchars($school['name']) ?></h3>
              <p>URL: <a href="<?= htmlspecialchars($school['slug']) ?>/" target="_blank">/<?= htmlspecialchars($school['slug']) ?></a></p>
              
              <div class="badges">
                <?php 
                $all_j = ['RA', 'MI', 'MTS', 'MA'];
                foreach($all_j as $j): 
                  if(in_array($j, $school['jenjang'])): 
                    $cred_file = $baseDir . '/' . $school['slug'] . '/' . strtolower($j) . '/db_credentials.json';
                    $is_healthy = false;
                    if(file_exists($cred_file)) {
                        $cred = json_decode(file_get_contents($cred_file), true);
                        $conn = @mysqli_connect(DB_MGR_HOST, DB_MGR_USER, DB_MGR_PASS, $cred['db_name']);
                        if($conn) {
                            $is_healthy = true;
                            mysqli_close($conn);
                        }
                    }
                    ?>
                    <span class="badge <?= $is_healthy ? '' : 'badge-danger' ?>" title="<?= $is_healthy ? 'DB Sehat' : 'DB Error / Hilang!' ?>">
                        <?= $j ?> <?= $is_healthy ? '🟢' : '🔴' ?>
                    </span>
                  <?php else: ?>
                    <span class="badge badge-off"><?= $j ?> (Off)</span>
                  <?php endif; ?>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="action-group">
              <a href="<?= htmlspecialchars($school['slug']) ?>/" target="_blank" class="btn-icon btn-view" title="Buka Portal Sekolah">🔗</a>
              <a href="?edit=<?= $school['slug'] ?>" class="btn-icon btn-edit" title="Kelola Kredensial & Jenjang">⚙️</a>
              <form method="POST" style="margin:0;" onsubmit="return confirm('Peringatan!\nAnda yakin ingin menghapus permanen sekolah <?= htmlspecialchars($school['name']) ?> dan seluruh file RDM mereka? Ini tidak dapat dikembalikan!');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="slug_sekolah" value="<?= htmlspecialchars($school['slug']) ?>">
                <button type="submit" class="btn-icon btn-delete" title="Hapus Total" style="margin:0; width:36px; padding:0;">🗑️</button>
              </form>
            </div>
            
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <p style="font-size:13px; color:var(--muted); text-align:center; padding:20px;">Belum ada sekolah yang terdaftar.</p>
    <?php endif; ?>
  </div>

  <!-- PANEL KANAN: GENERATOR / EDIT -->
  <div class="panel">
    
    <?php if($is_edit): ?>
      <div class="header" style="text-align:left;">
        <h1>⚙️ Kelola Layanan</h1>
        <p><b><?= htmlspecialchars($edit_school['name']) ?></b></p>
      </div>

    <?php else: ?>
      <div class="header" style="text-align:left;">
        <h1>✨ Tambah Klien</h1>
        <p>Auto-generate folder & Database RDM</p>
      </div>
    <?php endif; ?>

    <!-- ALERT PESAN -->
    <?php if($message): ?>
      <div class="alert <?= $messageType ?>">
        <?= $message ?>
        
        <!-- JIKA ADA KREDENSIAL DB BARU YANG BARU SAJA DIGENERATE -->
        <?php if(!empty($generated_credentials)): ?>
          <div style="margin-top:14px; font-size:12px; color:#10633b; border-top:1px solid #a3e8c3; padding-top:10px;">
            <p style="margin-bottom:8px; font-weight:700;">✅ Info Kredensial Baru (Otomatis Tersimpan)</p>
            
            <?php foreach($generated_credentials as $i => $cred): ?>
              <p style="font-weight:700; margin-top:10px; font-size:11px;">Jenjang <?= $cred['jenjang'] ?>:</p>
              <table class="db-table">
                <tr><th width="35%">Host</th><td><span id="db_host_<?= $i ?>"><?= $cred['host'] ?></span> <button type="button" class="copy-btn" onclick="copyText('db_host_<?= $i ?>')">Copy</button></td></tr>
                <tr><th>User</th><td><span id="db_user_<?= $i ?>"><?= $cred['db_user'] ?></span> <button type="button" class="copy-btn" onclick="copyText('db_user_<?= $i ?>')">Copy</button></td></tr>
                <tr><th>Nama DB</th><td><span id="db_name_<?= $i ?>"><?= $cred['db_name'] ?></span> <button type="button" class="copy-btn" onclick="copyText('db_name_<?= $i ?>')">Copy</button></td></tr>
                <tr><th>Password</th><td><span id="db_pass_<?= $i ?>"><?= $cred['db_pass'] ?></span> <button type="button" class="copy-btn" onclick="copyText('db_pass_<?= $i ?>')">Copy</button></td></tr>
              </table>
              <a href="<?= htmlspecialchars($_POST['slug_sekolah'] ?? ($edit_school['slug'] ?? '')) ?>/<?= strtolower($cred['jenjang']) ?>/" target="_blank" class="view-btn">Buka Installer <?= $cred['jenjang'] ?> &rarr;</a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

      </div>
    <?php endif; ?>

    <!-- FORM UTAMA -->
    <form method="POST">
      <?= csrf_field() ?>
      <?php if($is_edit): ?>
        <input type="hidden" name="action" value="edit">
        <input type="hidden" name="slug_sekolah" value="<?= htmlspecialchars($edit_school['slug']) ?>">

        <label class="block-label" style="margin-bottom: 12px;">Status & Kredensial per Jenjang:</label>
        
        <?php foreach(['RA', 'MI', 'MTS', 'MA'] as $j): 
          $is_active = in_array($j, $edit_school['jenjang']);
          $cred_file = $baseDir . '/' . $edit_school['slug'] . '/' . strtolower($j) . '/db_credentials.json';
          $has_cred = file_exists($cred_file);
          
          $is_installed = false;
          if ($has_cred) {
              $cred_data = json_decode(file_get_contents($cred_file), true);
              $conn_check = @mysqli_connect(DB_MGR_HOST, DB_MGR_USER, DB_MGR_PASS, $cred_data['db_name']);
              if ($conn_check) {
                  $res = @mysqli_query($conn_check, "SHOW TABLES");
                  if ($res && mysqli_num_rows($res) > 0) {
                      $is_installed = true;
                  }
                  mysqli_close($conn_check);
              }
          }
        ?>
          <div class="jenjang-box <?= $is_active ? 'active' : 'inactive' ?>">
            <div style="display:flex; justify-content:space-between; align-items:center;">
              
              <!-- Checkbox Aktifasi -->
              <label style="display:flex; align-items:center; gap:8px; cursor:pointer; margin:0;">
                <input type="checkbox" name="jenjang[]" value="<?= $j ?>" <?= $is_active ? 'checked' : '' ?> style="width:18px; height:18px; accent-color:var(--green);">
                <strong style="font-size:14px; color: <?= $is_active ? 'var(--text)' : 'var(--muted)' ?>;">Layanan <?= $j ?></strong>
                <?php if($is_active && $is_installed): ?>
                    <span style="background:#e6fff0; color:#10633b; padding:2px 8px; border-radius:12px; font-size:10px; font-weight:800; border:1px solid #a3e8c3; margin-left:4px;">✅ Terkoneksi DB</span>
                <?php elseif($is_active && !$is_installed): ?>
                    <span style="background:#fff5e6; color:#d4a017; padding:2px 8px; border-radius:12px; font-size:10px; font-weight:800; border:1px solid #fcd386; margin-left:4px;">⏳ Belum Diinstal</span>
                    <a href="<?= htmlspecialchars($edit_school['slug']) ?>/<?= strtolower($j) ?>/" target="_blank" style="font-size:11px; font-weight:700; color:white; background:var(--green); padding:3px 10px; border-radius:6px; text-decoration:none; margin-left:8px; display:inline-block;">▶️ Install RDM</a>
                <?php endif; ?>
              </label>

              <!-- Tombol Tampilkan Kredensial -->
              <?php if($is_active): ?>
                <?php if($has_cred): ?>
                  <button type="button" class="btn-toggle-cred" onclick="toggleCred('cred_<?= $j ?>')">🔑 Lihat Detail Database</button>
                <?php else: ?>
                  <!-- Jika sekolah lama belum punya JSON, tawarkan generate -->
                  <button type="button" class="btn-toggle-cred" onclick="submitReset('<?= $j ?>')" style="background:#fce8ff; color:#a21caf; border-color:#f5d0fe;">⚡ Generate DB</button>
                <?php endif; ?>
              <?php endif; ?>
            </div>

            <!-- Area Kredensial Tersimpan (Tersembunyi secara default) -->
            <?php if($is_active && $has_cred): 
              $cred = json_decode(file_get_contents($cred_file), true);
            ?>
              <div id="cred_<?= $j ?>" style="display:none; margin-top:16px; border-top:1px solid #e2ede7; padding-top:14px;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                  <span style="font-size:12px; font-weight:700; color:var(--green);">Info Database</span>
                  <button type="button" class="btn-reset" onclick="submitReset('<?= $j ?>')">🔄 Reset Password DB</button>
                </div>
                <table class="db-table" style="margin-top:0;">
                  <tr><th width="30%">Host</th><td><span id="sv_host_<?= $j ?>"><?= $cred['host'] ?></span> <button type="button" class="copy-btn" onclick="copyText('sv_host_<?= $j ?>')">Copy</button></td></tr>
                  <tr><th>User</th><td><span id="sv_user_<?= $j ?>"><?= $cred['db_user'] ?></span> <button type="button" class="copy-btn" onclick="copyText('sv_user_<?= $j ?>')">Copy</button></td></tr>
                  <tr><th>DB Name</th><td><span id="sv_name_<?= $j ?>"><?= $cred['db_name'] ?></span> <button type="button" class="copy-btn" onclick="copyText('sv_name_<?= $j ?>')">Copy</button></td></tr>
                  <tr><th>Pass</th><td><span id="sv_pass_<?= $j ?>"><?= $cred['db_pass'] ?></span> <button type="button" class="copy-btn" onclick="copyText('sv_pass_<?= $j ?>')">Copy</button></td></tr>
                </table>

                <div style="display:flex; gap:8px; margin-top:12px; padding-top:12px; border-top:1px dashed #e2ede7;">
                    <form method="POST" action="admin.php" style="margin:0;">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="backup_sql">
                      <input type="hidden" name="slug" value="<?= htmlspecialchars($edit_school['slug']) ?>">
                      <input type="hidden" name="jenjang" value="<?= $j ?>">
                      <button type="submit" class="btn-toggle-cred" style="background:#e6f0ff; color:#0056b3; border-color:#b3d4ff;">💾 Backup SQL</button>
                    </form>
                    <button type="button" class="btn-toggle-cred" style="background:#ffebe6; color:#cc3300; border-color:#ffc2b3;" onclick="showRestoreModal('<?= htmlspecialchars($edit_school['slug']) ?>', '<?= $j ?>')">🔄 Restore SQL</button>
                </div>
              </div>
            <?php endif; ?>

          </div>
        <?php endforeach; ?>

        <div style="margin-top: 24px;">
          <button type="submit" class="btn-primary">Simpan Pengaturan Layanan</button>
          <a href="admin.php" class="btn-cancel">Batal / Tutup Mode Edit</a>
        </div>

      <?php else: ?>
        <!-- FORM GENERATE BARU -->
        <input type="hidden" name="action" value="generate">
        <div class="form-group">
          <label class="block-label">Nama Yayasan / Madrasah</label>
          <input type="text" name="nama_yayasan" placeholder="YAYASAN AL-FALAH" required>
        </div>
        <div class="form-group">
          <label class="block-label">Slug Folder (URL)</label>
          <input type="text" name="slug_sekolah" placeholder="alfalah" required>
        </div>
        <div class="form-group">
          <label class="block-label">Alamat Lengkap</label>
          <input type="text" name="alamat_sekolah" placeholder="Jl. Mawar No 10" required>
        </div>
        
        <div class="form-group">
          <label class="block-label">Pilih Jenjang Layanan</label>
          <div class="checkbox-group">
            <label class="checkbox-item"><input type="checkbox" name="jenjang[]" value="RA"> RA</label>
            <label class="checkbox-item"><input type="checkbox" name="jenjang[]" value="MI" checked> MI</label>
            <label class="checkbox-item"><input type="checkbox" name="jenjang[]" value="MTS"> MTs</label>
            <label class="checkbox-item"><input type="checkbox" name="jenjang[]" value="MA"> MA</label>
          </div>
        </div>

        <button type="submit" class="btn-primary" id="btnGenerate" onclick="showProgress()">🚀 Buat Sekolah & Generate Database</button>
      <?php endif; ?>
    </form>

  </div>

</div>

<!-- HIDDEN FORM FOR RESETTING DB PER JENJANG -->
<?php if($is_edit): ?>
<form id="resetForm" method="POST" style="display:none;">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="reset_db">
  <input type="hidden" name="slug_sekolah" value="<?= htmlspecialchars($edit_school['slug']) ?>">
  <input type="hidden" name="reset_jenjang" id="reset_jenjang_input" value="">
</form>
<?php endif; ?>

<!-- Modal Restore -->
<div id="restoreModal" style="display:none; position:fixed; z-index:9999; left:0; top:0; width:100%; height:100%; background:rgba(0,0,0,0.5); justify-content:center; align-items:center;">
  <div style="background:#fff; padding:25px; border-radius:12px; width:450px; max-width:90%; box-shadow: 0 10px 25px rgba(0,0,0,0.2);">
    <h3 style="margin-bottom:10px; color:var(--text);">🔄 Restore Database SQL</h3>
    <p style="font-size:13px; color:var(--danger); margin-bottom:20px; background:#fceceb; padding:10px; border-radius:8px; border:1px solid #f5c2c7;">
      <strong>PERINGATAN:</strong> Seluruh data <em>database</em> saat ini akan dihapus permanen dan diganti secara keseluruhan dengan file `.sql` yang Anda unggah!
    </p>
    <form method="POST" action="admin.php" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="restore_sql">
      <input type="hidden" name="slug" id="restore_slug" value="">
      <input type="hidden" name="jenjang" id="restore_jenjang" value="">
      
      <input type="file" name="sql_file" accept=".sql" required style="margin-bottom:20px; width:100%; padding:10px; border:1px dashed #ccc; border-radius:8px; cursor:pointer;">
      
      <div style="display:flex; justify-content:flex-end; gap:10px;">
        <button type="button" onclick="document.getElementById('restoreModal').style.display='none'" style="padding:10px 18px; border:1px solid #ddd; border-radius:8px; cursor:pointer; background:#fff; color:var(--text);">Batal</button>
        <button type="submit" style="padding:10px 18px; background:var(--danger); color:#fff; border:none; border-radius:8px; cursor:pointer; font-weight:bold;">Hapus & Restore</button>
      </div>
    </form>
  </div>
</div>

<!-- PROGRESS OVERLAY -->
<div id="progressOverlay" style="display:none; position:fixed; inset:0; z-index:99999; background:rgba(0,0,0,0.6); backdrop-filter:blur(4px); justify-content:center; align-items:center;">
  <div style="background:#fff; border-radius:16px; padding:36px 32px; width:440px; max-width:92%; box-shadow:0 20px 60px rgba(0,0,0,0.3); text-align:center;">
    <div id="progressIcon" style="font-size:48px; margin-bottom:16px; animation: pulse 1s infinite;">⚙️</div>
    <h3 id="progressTitle" style="font-size:18px; font-weight:800; color:var(--green); margin-bottom:8px;">Menyiapkan Sekolah Baru...</h3>
    <p id="progressDesc" style="font-size:13px; color:var(--muted); margin-bottom:24px;">Mohon tunggu, jangan tutup halaman ini</p>
    
    <!-- Progress Bar -->
    <div style="background:#e2ede7; border-radius:99px; height:10px; overflow:hidden; margin-bottom:20px;">
      <div id="progressBar" style="height:100%; width:0%; background:linear-gradient(90deg, var(--green), var(--green2)); border-radius:99px; transition: width 0.6s ease;"></div>
    </div>
    
    <!-- Step List -->
    <div id="progressSteps" style="text-align:left; display:flex; flex-direction:column; gap:10px;">
      <div class="prog-step" id="step1" style="display:flex; align-items:center; gap:10px; font-size:13px; color:#9ca3af;">
        <span class="step-icon">⏳</span> <span>Menyalin template folder sekolah</span>
      </div>
      <div class="prog-step" id="step2" style="display:flex; align-items:center; gap:10px; font-size:13px; color:#9ca3af;">
        <span class="step-icon">⏳</span> <span>Mengekstrak sourcecode RDM</span>
      </div>
      <div class="prog-step" id="step3" style="display:flex; align-items:center; gap:10px; font-size:13px; color:#9ca3af;">
        <span class="step-icon">⏳</span> <span>Membuat database & kredensial</span>
      </div>
      <div class="prog-step" id="step4" style="display:flex; align-items:center; gap:10px; font-size:13px; color:#9ca3af;">
        <span class="step-icon">⏳</span> <span>Finalisasi & konfigurasi portal</span>
      </div>
    </div>
    
    <p id="progressTimer" style="font-size:11px; color:#d1d5db; margin-top:16px;">Estimasi: ~10-30 detik</p>
  </div>
</div>

<style>
  @keyframes pulse {
    0%, 100% { transform: scale(1); }
    50% { transform: scale(1.15); }
  }
  .prog-step.active { color: var(--green) !important; font-weight: 600; }
  .prog-step.done { color: var(--text) !important; }
  .prog-step.active .step-icon { animation: pulse 0.8s infinite; }
</style>

<script>
function searchSchool() {
  const input = document.getElementById('searchInput').value.toLowerCase();
  const schoolItems = document.getElementsByClassName('school-item');
  
  for (let i = 0; i < schoolItems.length; i++) {
    const item = schoolItems[i];
    const name = item.querySelector('h3').textContent.toLowerCase();
    const slug = item.querySelector('.school-info a').textContent.toLowerCase();
    
    if (name.includes(input) || slug.includes(input)) {
      item.style.display = "";
    } else {
      item.style.display = "none";
    }
  }
}

function showProgress() {
  // Validasi form dulu
  const form = document.getElementById('btnGenerate').closest('form');
  if (!form.checkValidity()) return; // Biarkan browser handle validasi
  
  const overlay = document.getElementById('progressOverlay');
  overlay.style.display = 'flex';
  
  const steps = [
    { id: 'step1', icon: '📁', pct: 15, title: 'Menyalin Template...', time: 800 },
    { id: 'step2', icon: '📦', pct: 50, title: 'Mengekstrak Sourcecode...', time: 3000 },
    { id: 'step3', icon: '🗄️', pct: 80, title: 'Membuat Database...', time: 2000 },
    { id: 'step4', icon: '✨', pct: 95, title: 'Finalisasi...', time: 1500 },
  ];
  
  let elapsed = 0;
  const timerEl = document.getElementById('progressTimer');
  const timerInterval = setInterval(() => {
    elapsed++;
    timerEl.textContent = 'Waktu berjalan: ' + elapsed + ' detik';
  }, 1000);
  
  let delay = 0;
  steps.forEach((s, i) => {
    delay += s.time;
    setTimeout(() => {
      // Mark previous as done
      for (let k = 0; k < i; k++) {
        const prev = document.getElementById(steps[k].id);
        prev.classList.remove('active');
        prev.classList.add('done');
        prev.querySelector('.step-icon').textContent = '✅';
      }
      // Mark current as active
      const el = document.getElementById(s.id);
      el.classList.add('active');
      el.querySelector('.step-icon').textContent = '🔄';
      
      document.getElementById('progressBar').style.width = s.pct + '%';
      document.getElementById('progressTitle').textContent = s.title;
      document.getElementById('progressIcon').textContent = s.icon;
    }, delay);
  });
}
</script>
</body>
</html>