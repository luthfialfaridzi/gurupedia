<?php
// ==========================================
// MENDAPATKAN DAFTAR SEKOLAH AKTIF
// ==========================================
$schools = [];
$baseDir = __DIR__;
$ignore_dirs = ['.', '..', '_template', 'assets'];

if ($handle = opendir($baseDir)) {
    while (false !== ($entry = readdir($handle))) {
        if (!in_array($entry, $ignore_dirs) && is_dir($baseDir . '/' . $entry)) {
            if (file_exists($baseDir . '/' . $entry . '/index.php')) {
                $html_content = file_get_contents($baseDir . '/' . $entry . '/index.php');
                
                preg_match('/<h1>(.*?)<\/h1>/', $html_content, $m_name);
                $school_name = $m_name[1] ?? 'Tanpa Nama';
                
                preg_match('/<p class="sub">(.*?)<\/p>/', $html_content, $m_addr);
                $school_addr = $m_addr[1] ?? 'Alamat Tidak Diketahui';
                
                // Cek UI Aktif dari index.html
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
                    'addr' => $school_addr,
                    'jenjang' => $active_jenjang
                ];
            }
        }
    }
    closedir($handle);
}

// Optional: Sort schools alphabetically
usort($schools, function($a, $b) {
    return strcmp($a['name'], $b['name']);
});
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Gurupedia — Portal Madrasah</title>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
  <style>
    :root {
      --green:   #1a7c4f;
      --green2:  #24a86a;
      --gold:    #d4a017;
      --cream:   #fdf8f0;
      --text:    #1a2e22;
      --muted:   #6b7c72;
      --card-bg: #ffffff;
      --border:  #e2ede7;
      --radius:  14px;
    }
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    html { scroll-behavior: smooth; }
    body {
      font-family: 'Plus Jakarta Sans', sans-serif;
      background: var(--cream);
      color: var(--text);
      min-height: 100vh;
    }

    /* HEADER */
    header {
      background: var(--green);
      padding: 0 24px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      height: 64px;
      position: sticky;
      top: 0;
      z-index: 100;
      box-shadow: 0 2px 12px rgba(0,0,0,.18);
    }
    .logo {
      display: flex;
      align-items: center;
      gap: 10px;
      text-decoration: none;
    }
    .logo-icon {
      width: 36px; height: 36px;
      background: var(--gold);
      border-radius: 8px;
      display: flex; align-items: center; justify-content: center;
      font-size: 20px;
    }
    .logo-text { color: #fff; font-size: 18px; font-weight: 800; letter-spacing: -.3px; }
    .logo-text span { color: var(--gold); }
    nav a {
      color: rgba(255,255,255,.85);
      text-decoration: none;
      font-size: 14px;
      font-weight: 500;
      margin-left: 20px;
      transition: color .2s;
    }
    nav a:hover { color: #fff; }
    
    .nav-register {
      background: var(--gold);
      color: var(--text) !important;
      padding: 6px 14px;
      border-radius: 6px;
      font-weight: 700;
      margin-left: 20px;
      transition: background .2s, transform .2s;
    }
    .nav-register:hover {
      background: #e6b325;
      transform: translateY(-1px);
    }
    .nav-admin {
      background: transparent;
      border: 1px solid rgba(255,255,255,0.4);
      color: #fff !important;
      padding: 6px 14px;
      border-radius: 6px;
      font-weight: 600;
      margin-left: 10px;
      transition: all .2s;
    }
    .nav-admin:hover {
      background: rgba(255,255,255,0.1);
      border-color: #fff;
    }

    /* HERO */
    .hero {
      background: linear-gradient(135deg, var(--green) 0%, #0f4a2f 100%);
      padding: 56px 24px 48px;
      text-align: center;
      position: relative;
      overflow: hidden;
    }
    .hero::before {
      content: '';
      position: absolute;
      inset: 0;
      pointer-events: none;
      background: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23ffffff' fill-opacity='0.04'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
    }
    .hero-badge {
      display: inline-block;
      background: rgba(212,160,23,.2);
      color: var(--gold);
      border: 1px solid rgba(212,160,23,.4);
      border-radius: 99px;
      padding: 4px 14px;
      font-size: 12px;
      font-weight: 600;
      letter-spacing: .5px;
      text-transform: uppercase;
      margin-bottom: 16px;
    }
    .hero h1 {
      color: #fff;
      font-size: clamp(26px, 5vw, 40px);
      font-weight: 800;
      line-height: 1.2;
      margin-bottom: 10px;
    }
    .hero p {
      color: rgba(255,255,255,.7);
      font-size: 15px;
      max-width: 480px;
      margin: 0 auto;
    }

    /* MAIN */
    main { max-width: 860px; margin: 0 auto; padding: 40px 20px 60px; }

    .section-label {
      font-size: 11px;
      font-weight: 700;
      letter-spacing: 1.2px;
      text-transform: uppercase;
      color: var(--muted);
      margin-bottom: 16px;
    }

    /* SCHOOL GRID */
    .school-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
      gap: 16px;
      margin-bottom: 40px;
    }
    .school-card {
      background: var(--card-bg);
      border: 1.5px solid var(--border);
      border-radius: var(--radius);
      padding: 22px 20px;
      text-decoration: none;
      color: var(--text);
      display: flex;
      flex-direction: column;
      gap: 12px;
      transition: box-shadow .2s, border-color .2s, transform .15s;
      cursor: pointer;
    }
    .school-card:hover {
      border-color: var(--green2);
      box-shadow: 0 6px 24px rgba(26,124,79,.12);
      transform: translateY(-2px);
    }
    .school-card-top {
      display: flex;
      align-items: flex-start;
      gap: 12px;
    }
    .school-avatar {
      width: 48px; height: 48px; min-width: 48px;
      border-radius: 10px;
      background: linear-gradient(135deg, var(--green), var(--green2));
      display: flex; align-items: center; justify-content: center;
      font-size: 22px;
    }
    .school-name { font-size: 15px; font-weight: 700; line-height: 1.3; }
    .school-location {
      font-size: 12px;
      color: var(--muted);
      display: flex;
      align-items: center;
      gap: 4px;
      margin-top: 2px;
    }
    .school-tags {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
    }
    .tag {
      background: #edf7f2;
      color: var(--green);
      border-radius: 6px;
      padding: 3px 9px;
      font-size: 11px;
      font-weight: 600;
    }
    .school-footer {
      display: flex;
      align-items: center;
      justify-content: space-between;
      border-top: 1px solid var(--border);
      padding-top: 12px;
      font-size: 12px;
      color: var(--muted);
    }
    .goto-btn {
      display: flex;
      align-items: center;
      gap: 4px;
      background: var(--green);
      color: #fff;
      border-radius: 7px;
      padding: 5px 11px;
      font-size: 12px;
      font-weight: 600;
      text-decoration: none;
      transition: background .2s;
    }
    .school-card:hover .goto-btn { background: var(--green2); }

    /* COMING SOON CARD */
    .school-card.coming {
      opacity: .55;
      cursor: default;
      pointer-events: none;
    }
    .coming-badge {
      background: #f3f4f6;
      color: #9ca3af;
      border-radius: 6px;
      padding: 3px 9px;
      font-size: 11px;
      font-weight: 600;
    }

    /* FOOTER */
    footer {
      border-top: 1px solid var(--border);
      text-align: center;
      padding: 24px;
      font-size: 12px;
      color: var(--muted);
    }
    footer span { color: var(--green); font-weight: 600; }

    @media (max-width: 500px) {
      .school-grid { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body>

<header>
  <a href="/" class="logo">
    <div class="logo-icon">📚</div>
    <span class="logo-text">guru<span>pedia</span></span>
  </a>
  <nav>
    <a href="#tentang">Tentang</a>
    <a href="#kontak">Kontak</a>
    <a href="register.html" class="nav-register">Daftar Madrasah</a>
    <a href="admin.php" class="nav-admin">Admin Login</a>
  </nav>
</header>

<div class="hero">
  <div class="hero-badge">Portal Madrasah Digital</div>
  <h1>Selamat Datang di<br>Gurupedia</h1>
  <p>Akses Rapor Digital Madrasah (RDM) dengan mudah. Pilih madrasah Anda untuk melanjutkan</p>
  <a href="register.html" style="display:inline-block; margin-top: 24px; padding: 12px 24px; background: var(--gold); color: var(--text); text-decoration: none; font-weight: 700; border-radius: 8px; font-size: 14px; transition: transform 0.2s; box-shadow: 0 4px 14px rgba(0,0,0,0.1); position: relative; z-index: 10;">
    Daftarkan Madrasah Anda &rarr;
  </a>
</div>

<main>
  <p class="section-label">Daftar Madrasah</p>
  <div class="school-grid">

    <!-- PHP DYNAMIC LOOP -->
    <?php foreach($schools as $school): ?>
    <a href="<?= htmlspecialchars($school['slug']) ?>/" class="school-card">
      <div class="school-card-top">
        <div class="school-avatar">🕌</div>
        <div>
          <div class="school-name"><?= htmlspecialchars($school['name']) ?></div>
          <div class="school-location">📍 <?= htmlspecialchars($school['addr']) ?></div>
        </div>
      </div>
      <div class="school-tags">
        <?php foreach($school['jenjang'] as $j): ?>
          <span class="tag"><?= $j ?></span>
        <?php endforeach; ?>
      </div>
      <div class="school-footer">
        <span><?= count($school['jenjang']) ?> jenjang aktif</span>
        <span class="goto-btn">Masuk →</span>
      </div>
    </a>
    <?php endforeach; ?>

    <!-- SLOT KOSONG / COMING SOON (SELALU ADA DI AKHIR) -->
    <div class="school-card coming">
      <div class="school-card-top">
        <div class="school-avatar" style="background: linear-gradient(135deg,#9ca3af,#d1d5db);">🏫</div>
        <div>
          <div class="school-name">Madrasah Lainnya</div>
          <div class="school-location">📍 Segera hadir</div>
        </div>
      </div>
      <div class="school-tags">
        <span class="coming-badge">Coming Soon</span>
      </div>
      <div class="school-footer">
        <span>—</span>
        <span class="goto-btn" style="background:#d1d5db;">Segera →</span>
      </div>
    </div>

  </div>
</main>

<!-- TENTANG -->
<section id="tentang" style="background:#fff; border-top:1px solid var(--border); padding:48px 24px;">
  <div style="max-width:860px; margin:0 auto;">
    <p style="font-size:11px;font-weight:700;letter-spacing:1.2px;text-transform:uppercase;color:var(--muted);margin-bottom:16px;">Tentang Gurupedia</p>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:24px;">
      <div>
        <h2 style="font-size:20px;font-weight:800;margin-bottom:10px;color:var(--text);">Portal Madrasah Digital</h2>
        <p style="font-size:14px;color:var(--muted);line-height:1.7;">Gurupedia adalah platform portal digital yang menghubungkan madrasah dengan layanan akademik modern. Kami menyediakan akses terpadu ke Rapor Digital Madrasah (RDM) dan layanan administrasi sekolah lainnya dalam satu domain yang mudah diingat.</p>
      </div>
      <div>
        <h3 style="font-size:14px;font-weight:700;margin-bottom:12px;color:var(--text);">Layanan Kami</h3>
        <ul style="list-style:none;display:flex;flex-direction:column;gap:8px;">
          <li style="font-size:13px;color:var(--muted);display:flex;gap:8px;align-items:flex-start;"><span style="color:var(--green);font-weight:700;">✓</span> Portal sekolah dengan tampilan profesional</li>
          <li style="font-size:13px;color:var(--muted);display:flex;gap:8px;align-items:flex-start;"><span style="color:var(--green);font-weight:700;">✓</span> Rapor Digital Madrasah (RDM) siap pakai</li>
          <li style="font-size:13px;color:var(--muted);display:flex;gap:8px;align-items:flex-start;"><span style="color:var(--green);font-weight:700;">✓</span> Database terpisah per sekolah & jenjang</li>
          <li style="font-size:13px;color:var(--muted);display:flex;gap:8px;align-items:flex-start;"><span style="color:var(--green);font-weight:700;">✓</span> Support & maintenance via WhatsApp</li>
        </ul>
      </div>
    </div>
  </div>
</section>

<!-- KONTAK -->
<section id="kontak" style="background:var(--cream);border-top:1px solid var(--border);padding:48px 24px;">
  <div style="max-width:860px;margin:0 auto;">
    <p style="font-size:11px;font-weight:700;letter-spacing:1.2px;text-transform:uppercase;color:var(--muted);margin-bottom:16px;">Kontak</p>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px;">

      <div style="background:#fff;border:1.5px solid var(--border);border-radius:var(--radius);padding:20px;display:flex;gap:14px;align-items:flex-start;">
        <div style="width:42px;height:42px;min-width:42px;background:#e6fff0;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:20px;">💬</div>
        <div>
          <div style="font-size:13px;font-weight:700;margin-bottom:4px;">WhatsApp</div>
          <a href="https://wa.me/6289561455061" target="_blank" style="font-size:13px;color:var(--green);text-decoration:none;font-weight:600;">0895-6145-50616</a>
          <div style="font-size:11px;color:var(--muted);margin-top:2px;">Respon cepat via WA</div>
        </div>
      </div>

      <div style="background:#fff;border:1.5px solid var(--border);border-radius:var(--radius);padding:20px;display:flex;gap:14px;align-items:flex-start;">
        <div style="width:42px;height:42px;min-width:42px;background:#e8f7ee;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:20px;">📍</div>
        <div>
          <div style="font-size:13px;font-weight:700;margin-bottom:4px;">Alamat</div>
          <div style="font-size:13px;color:var(--muted);line-height:1.5;">Jl. Perintis Kemerdekaan LK.III<br>Cengkeh Turi, Binjai Utara</div>
        </div>
      </div>

      <div style="background:#fff;border:1.5px solid var(--border);border-radius:var(--radius);padding:20px;display:flex;gap:14px;align-items:flex-start;">
        <div style="width:42px;height:42px;min-width:42px;background:#fff5e6;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:20px;">🕐</div>
        <div>
          <div style="font-size:13px;font-weight:700;margin-bottom:4px;">Jam Operasional</div>
          <div style="font-size:13px;color:var(--muted);line-height:1.5;">Senin – Sabtu<br>09.00 – 21.00 WIB</div>
        </div>
      </div>

    </div>
  </div>
</section>

<footer>
  &copy; 2025 <span>gurupedia.online</span> — Portal Madrasah Digital
</footer>

</body>
</html>
