<?php
session_start();

$auth_file = __DIR__ . '/admin_auth.json';
$is_registered = file_exists($auth_file);
$auth_error = "";
$auth_success = "";

// ==========================================
// CSRF TOKEN
// ==========================================
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/** Cetak hidden input CSRF token, dipakai di dalam setiap <form method="POST"> */
function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($_SESSION['csrf_token']) . '">';
}

/** Cek apakah csrf_token yang dikirim via POST cocok dengan session saat ini */
function csrf_valid() {
    return isset($_POST['csrf_token']) && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']);
}

// ==========================================
// RATE LIMITING LOGIN (anti brute-force)
// ==========================================
define('LOGIN_MAX_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_SECONDS', 300); // 5 menit

if (!isset($_SESSION['login_attempts'])) {
    $_SESSION['login_attempts'] = 0;
}
if (!isset($_SESSION['login_lockout_until'])) {
    $_SESSION['login_lockout_until'] = 0;
}
$login_is_locked = $_SESSION['login_lockout_until'] > time();

// HANDLE LOGOUT
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: admin.php");
    exit;
}

$is_post = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['auth_action']);

// HANDLE REGISTRATION
if (!$is_registered && $is_post && $_POST['auth_action'] === 'register') {
    if (!csrf_valid()) {
        $auth_error = "Sesi kadaluarsa, silakan muat ulang halaman dan coba lagi.";
    } else {
        $user = $_POST['username'] ?? '';
        $email = $_POST['email'] ?? '';
        $pass = $_POST['password'] ?? '';
        if ($user && $email && $pass) {
            $data = [
                'username' => $user,
                'email' => $email,
                'password' => password_hash($pass, PASSWORD_BCRYPT)
            ];
            file_put_contents($auth_file, json_encode($data));
            header("Location: admin.php");
            exit;
        } else {
            $auth_error = "Harap isi semua kolom!";
        }
    }
}

// HANDLE LOGIN
if ($is_registered && $is_post && $_POST['auth_action'] === 'login') {
    if ($login_is_locked) {
        $sisa = $_SESSION['login_lockout_until'] - time();
        $auth_error = "Terlalu banyak percobaan gagal. Coba lagi dalam " . ceil($sisa / 60) . " menit.";
    } elseif (!csrf_valid()) {
        $auth_error = "Sesi kadaluarsa, silakan muat ulang halaman dan coba lagi.";
    } else {
        $user = $_POST['username'] ?? '';
        $pass = $_POST['password'] ?? '';
        $data = json_decode(file_get_contents($auth_file), true);
        if ($user === $data['username'] && password_verify($pass, $data['password'])) {
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['login_attempts'] = 0;
            $_SESSION['login_lockout_until'] = 0;
            header("Location: admin.php");
            exit;
        } else {
            $_SESSION['login_attempts']++;
            if ($_SESSION['login_attempts'] >= LOGIN_MAX_ATTEMPTS) {
                $_SESSION['login_lockout_until'] = time() + LOGIN_LOCKOUT_SECONDS;
                $_SESSION['login_attempts'] = 0;
                $auth_error = "Terlalu banyak percobaan gagal. Coba lagi dalam " . ceil(LOGIN_LOCKOUT_SECONDS / 60) . " menit.";
            } else {
                $sisa_percobaan = LOGIN_MAX_ATTEMPTS - $_SESSION['login_attempts'];
                $auth_error = "Username atau Password salah! (sisa percobaan: $sisa_percobaan)";
            }
        }
    }
}

// HANDLE RECOVERY (STEP 1: VERIFY EMAIL)
// Catatan: verifikasi memang sengaja hanya berdasarkan kecocokan email
// terdaftar (tanpa OTP/link email sungguhan), sesuai keputusan desain.
if ($is_registered && $is_post && $_POST['auth_action'] === 'recover_verify') {
    if ($login_is_locked) {
        $sisa = $_SESSION['login_lockout_until'] - time();
        $auth_error = "Terlalu banyak percobaan gagal. Coba lagi dalam " . ceil($sisa / 60) . " menit.";
    } elseif (!csrf_valid()) {
        $auth_error = "Sesi kadaluarsa, silakan muat ulang halaman dan coba lagi.";
    } else {
        $email = $_POST['email'] ?? '';
        $data = json_decode(file_get_contents($auth_file), true);
        if ($email === $data['email']) {
            $_SESSION['recover_email_verified'] = true;
            $_SESSION['login_attempts'] = 0;
        } else {
            $_SESSION['login_attempts']++;
            if ($_SESSION['login_attempts'] >= LOGIN_MAX_ATTEMPTS) {
                $_SESSION['login_lockout_until'] = time() + LOGIN_LOCKOUT_SECONDS;
                $_SESSION['login_attempts'] = 0;
            }
            $auth_error = "Email tidak terdaftar pada sistem!";
        }
    }
}

// HANDLE RECOVERY (STEP 2: RESET PASSWORD)
if ($is_registered && isset($_SESSION['recover_email_verified']) && $is_post && $_POST['auth_action'] === 'recover_reset') {
    if (!csrf_valid()) {
        $auth_error = "Sesi kadaluarsa, silakan muat ulang halaman dan coba lagi.";
    } else {
        $new_pass = $_POST['new_password'] ?? '';
        if ($new_pass) {
            $data = json_decode(file_get_contents($auth_file), true);
            $data['password'] = password_hash($new_pass, PASSWORD_BCRYPT);
            file_put_contents($auth_file, json_encode($data));
            unset($_SESSION['recover_email_verified']);
            header("Location: admin.php?msg=pass_reset");
            exit;
        } else {
            $auth_error = "Password tidak boleh kosong!";
        }
    }
}

if (isset($_GET['msg']) && $_GET['msg'] === 'pass_reset') {
    $auth_success = "Password berhasil diubah! Silakan login.";
}

// IF NOT LOGGED IN, RENDER AUTH PAGES AND EXIT
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= !$is_registered ? 'Pendaftaran Admin' : 'Login Admin' ?> - Gurupedia</title>
    <style>
        :root {
            --primary: #4f46e5;
            --primary-hover: #4338ca;
            --bg: #f3f4f6;
            --text: #1f2937;
            --border: #e5e7eb;
            --danger: #ef4444;
            --success: #10b981;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Inter', system-ui, sans-serif; }
        body { background: var(--bg); display: flex; justify-content: center; align-items: center; min-height: 100vh; color: var(--text); }
        .auth-card { background: #fff; width: 100%; max-width: 400px; padding: 32px; border-radius: 16px; box-shadow: 0 10px 25px rgba(0,0,0,0.05); }
        h1 { font-size: 24px; font-weight: 800; text-align: center; margin-bottom: 8px; }
        p.subtitle { text-align: center; color: #6b7280; font-size: 14px; margin-bottom: 24px; }
        .form-group { margin-bottom: 16px; }
        .form-group label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; }
        .form-group input { width: 100%; padding: 10px 14px; border: 1px solid var(--border); border-radius: 8px; font-size: 14px; outline: none; transition: 0.2s; }
        .form-group input:focus { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(79,70,229,0.1); }
        .btn-submit { width: 100%; padding: 12px; background: var(--primary); color: #fff; border: none; border-radius: 8px; font-size: 14px; font-weight: 600; cursor: pointer; transition: 0.2s; }
        .btn-submit:hover { background: var(--primary-hover); }
        .btn-submit:disabled { background: #9ca3af; cursor: not-allowed; }
        .alert { padding: 12px; border-radius: 8px; font-size: 13px; margin-bottom: 16px; }
        .alert.error { background: #fee2e2; color: var(--danger); border: 1px solid #fca5a5; }
        .alert.success { background: #d1fae5; color: var(--success); border: 1px solid #6ee7b7; }
        .links { text-align: center; margin-top: 16px; font-size: 13px; }
        .links a { color: var(--primary); text-decoration: none; font-weight: 600; }
        .links a:hover { text-decoration: underline; }
    </style>
</head>
<body>

    <div class="auth-card">
        <?php if ($auth_error): ?>
            <div class="alert error"><?= htmlspecialchars($auth_error) ?></div>
        <?php endif; ?>
        <?php if ($auth_success): ?>
            <div class="alert success"><?= htmlspecialchars($auth_success) ?></div>
        <?php endif; ?>

        <?php if (!$is_registered): ?>
            <!-- REGISTER FORM -->
            <h1>🛡️ Registrasi Admin</h1>
            <p class="subtitle">Buat 1 akun akses tunggal untuk portal ini.</p>
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="auth_action" value="register">
                <div class="form-group">
                    <label>Username</label>
                    <input type="text" name="username" required>
                </div>
                <div class="form-group">
                    <label>Email Utama (Untuk Pemulihan)</label>
                    <input type="email" name="email" required>
                </div>
                <div class="form-group">
                    <label>Password</label>
                    <input type="password" name="password" required minlength="6">
                </div>
                <button type="submit" class="btn-submit">Daftarkan Admin</button>
            </form>
            <div style="margin-top:16px; font-size:12px; color:#ef4444; text-align:center; padding:8px; background:#fee2e2; border-radius:8px;">
                ⚠️ Pendaftaran ini hanya dapat dilakukan 1 kali.
            </div>

        <?php elseif (isset($_GET['recover'])): ?>
            <?php if (!isset($_SESSION['recover_email_verified'])): ?>
                <!-- VERIFY EMAIL FORM -->
                <h1>🔄 Lupa Password</h1>
                <p class="subtitle">Masukkan email yang Anda daftarkan.</p>
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="auth_action" value="recover_verify">
                    <div class="form-group">
                        <label>Email Terdaftar</label>
                        <input type="email" name="email" required <?= $login_is_locked ? 'disabled' : '' ?>>
                    </div>
                    <button type="submit" class="btn-submit" <?= $login_is_locked ? 'disabled' : '' ?>>Verifikasi Email</button>
                </form>
                <div class="links"><a href="admin.php">Kembali ke Login</a></div>
            <?php else: ?>
                <!-- RESET PASSWORD FORM -->
                <h1>🔑 Buat Password Baru</h1>
                <p class="subtitle">Email terverifikasi. Silakan masukkan password baru Anda.</p>
                <form method="POST">
                    <?= csrf_field() ?>
                    <input type="hidden" name="auth_action" value="recover_reset">
                    <div class="form-group">
                        <label>Password Baru</label>
                        <input type="password" name="new_password" required minlength="6">
                    </div>
                    <button type="submit" class="btn-submit">Simpan Password Baru</button>
                </form>
                <div class="links"><a href="admin.php">Batal</a></div>
            <?php endif; ?>

        <?php else: ?>
            <!-- LOGIN FORM -->
            <h1>👋 Selamat Datang</h1>
            <p class="subtitle">Silakan login untuk kelola portal RDM.</p>
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="auth_action" value="login">
                <div class="form-group">
                    <label>Username</label>
                    <input type="text" name="username" required <?= $login_is_locked ? 'disabled' : '' ?>>
                </div>
                <div class="form-group">
                    <label>Password</label>
                    <input type="password" name="password" required <?= $login_is_locked ? 'disabled' : '' ?>>
                </div>
                <button type="submit" class="btn-submit" <?= $login_is_locked ? 'disabled' : '' ?>>Login</button>
            </form>
            <div class="links">
                <a href="admin.php?recover=1">Lupa Password?</a>
            </div>
        <?php endif; ?>
    </div>

</body>
</html>
<?php
    exit;
}
?>
