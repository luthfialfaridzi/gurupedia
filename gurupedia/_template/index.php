<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>{{NAMA_YAYASAN}} — Portal RDM</title>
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
      display: flex;
      flex-direction: column;
    }

    /* HEADER */
    header {
      background: var(--green);
      padding: 0 24px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      height: 64px;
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
    .back-link {
      color: rgba(255,255,255,.8);
      text-decoration: none;
      font-size: 13px;
      font-weight: 500;
      transition: color .2s;
    }
    .back-link:hover { color: #fff; }

    /* HERO */
    .hero {
      background: linear-gradient(135deg, var(--green) 0%, #0f4a2f 100%);
      padding: 48px 24px 40px;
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
    .hero h1 {
      color: #fff;
      font-size: clamp(22px, 4vw, 32px);
      font-weight: 800;
      line-height: 1.3;
      margin-bottom: 8px;
      position: relative;
    }
    .hero p.sub {
      color: rgba(255,255,255,.7);
      font-size: 14px;
      position: relative;
    }

    /* MAIN */
    main {
      flex: 1;
      max-width: 700px;
      margin: 0 auto;
      padding: 40px 20px 60px;
      width: 100%;
    }
    .section-label {
      font-size: 11px;
      font-weight: 700;
      letter-spacing: 1.2px;
      text-transform: uppercase;
      color: var(--muted);
      margin-bottom: 16px;
    }

    /* JENJANG CARDS */
    .jenjang-grid {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
      gap: 16px;
    }
    a.jenjang-card, div.jenjang-card {
      background: var(--card-bg);
      border: 1.5px solid var(--border);
      border-radius: var(--radius);
      padding: 24px 20px;
      text-decoration: none;
      color: var(--text);
      display: flex;
      flex-direction: column;
      gap: 14px;
      transition: box-shadow .2s, border-color .2s, transform .15s;
    }
    a.jenjang-card:hover {
      border-color: var(--green2);
      box-shadow: 0 6px 24px rgba(26,124,79,.12);
      transform: translateY(-2px);
    }
    .jenjang-icon {
      width: 52px; height: 52px;
      border-radius: 12px;
      display: flex; align-items: center; justify-content: center;
      font-size: 26px;
    }
    .jenjang-icon.ra  { background: #fce4ec; }
    .jenjang-icon.mi  { background: #e8f5e9; }
    .jenjang-icon.mts { background: #e3f2fd; }
    .jenjang-icon.ma  { background: #fff3e0; }

    .jenjang-name { font-size: 16px; font-weight: 700; }
    .jenjang-desc { font-size: 12px; color: var(--muted); line-height: 1.5; }
    .jenjang-btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      background: var(--green);
      color: #fff;
      border-radius: 8px;
      padding: 10px 16px;
      font-size: 13px;
      font-weight: 700;
      transition: background .2s;
    }
    a.jenjang-card:hover .jenjang-btn { background: var(--green2); }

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
      .jenjang-grid { grid-template-columns: 1fr; }
    }
  </style>
</head>
<body>

<header>
  <a href="/" class="logo">
    <div class="logo-icon">📚</div>
    <span class="logo-text">guru<span>pedia</span></span>
  </a>
  <a href="/" class="back-link">← Kembali ke Portal</a>
</header>

<div class="hero">
  <h1>{{NAMA_YAYASAN}}</h1>
  <p class="sub">{{ALAMAT_SEKOLAH}}</p>
</div>

<main>
  <p class="section-label">Pilih Jenjang Madrasah</p>
  <div class="jenjang-grid">

    <!-- RA -->
    <a href="ra/" class="jenjang-card">
      <div class="jenjang-icon ra">🌸</div>
      <div class="jenjang-name">RA — Raudhatul Athfal</div>
      <div class="jenjang-desc">Pendidikan anak usia dini setingkat Taman Kanak-kanak</div>
      <div class="jenjang-btn">Masuk →</div>
    </a>

    <!-- MI -->
    <a href="mi/" class="jenjang-card">
      <div class="jenjang-icon mi">📗</div>
      <div class="jenjang-name">MI — Madrasah Ibtidaiyah</div>
      <div class="jenjang-desc">Pendidikan dasar setingkat Sekolah Dasar (SD)</div>
      <div class="jenjang-btn">Masuk →</div>
    </a>

    <!-- MTs -->
    <a href="mts/" class="jenjang-card">
      <div class="jenjang-icon mts">📘</div>
      <div class="jenjang-name">MTs — Madrasah Tsanawiyah</div>
      <div class="jenjang-desc">Pendidikan menengah pertama setingkat SMP</div>
      <div class="jenjang-btn">Masuk →</div>
    </a>

    <!-- MA -->
    <a href="ma/" class="jenjang-card">
      <div class="jenjang-icon ma">📙</div>
      <div class="jenjang-name">MA — Madrasah Aliyah</div>
      <div class="jenjang-desc">Pendidikan menengah atas setingkat SMA</div>
      <div class="jenjang-btn">Masuk →</div>
    </a>

  </div>
</main>

<footer>
  &copy; 2025 <span>gurupedia.online</span> — Portal Madrasah Digital
</footer>

</body>
</html>
