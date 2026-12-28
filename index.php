<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use App\Security;

$needsSetup = Security::needsSetup();
$loggedIn = !empty($_SESSION['user']);
$user = $_SESSION['user'] ?? null;
$csrf = Security::csrfToken();

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Referrer-Policy: same-origin');
?>
<!DOCTYPE html>
<html lang="id" data-theme="dark">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="dark light">
<title><?= htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8') ?> — Manajemen MySQL</title>
<link rel="icon" href="data:image/svg+xml,<?= rawurlencode(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><rect width="32" height="32" rx="8" fill="#0ea5e9"/><ellipse cx="16" cy="11" rx="9" ry="4" fill="#fff"/><path d="M7 11v10c0 2.2 4 4 9 4s9-1.8 9-4V11" fill="none" stroke="#fff" stroke-width="2.4"/><path d="M7 16c0 2.2 4 4 9 4s9-1.8 9-4" fill="none" stroke="#fff" stroke-width="2.4"/></svg>'
) ?>">
<link rel="stylesheet" href="assets/app.css?v=<?= htmlspecialchars(APP_VERSION, ENT_QUOTES, 'UTF-8') ?>">
</head>
<body>
<div id="app" class="app-root">
  <!-- Layar awal: setup / login -->
  <div id="authScreen" class="auth-screen" hidden>
    <div class="auth-bg" aria-hidden="true">
      <div class="auth-orb orb-1"></div>
      <div class="auth-orb orb-2"></div>
      <div class="auth-orb orb-3"></div>
    </div>
    <main class="auth-card" role="main">
      <div class="auth-brand">
        <div class="brand-mark" aria-hidden="true">
          <svg viewBox="0 0 32 32" width="34" height="34"><rect width="32" height="32" rx="9" fill="url(#g)"/><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#38bdf8"/><stop offset="1" stop-color="#6366f1"/></linearGradient></defs><ellipse cx="16" cy="11" rx="9" ry="4" fill="#fff" opacity=".95"/><path d="M7 11v10c0 2.2 4 4 9 4s9-1.8 9-4V11" fill="none" stroke="#fff" stroke-width="2.4"/><path d="M7 16c0 2.2 4 4 9 4s9-1.8 9-4" fill="none" stroke="#fff" stroke-width="2.4"/></svg>
        </div>
        <div>
          <h1 id="authTitle">Selamat datang</h1>
          <p id="authSubtitle">Masuk untuk mengelola server MySQL Anda</p>
        </div>
      </div>

      <form id="authForm" class="auth-form" autocomplete="off" novalidate>
        <div class="field">
          <label for="authUser">Nama pengguna</label>
          <div class="input-wrap">
            <svg class="input-icon" viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            <input id="authUser" name="username" type="text" autocomplete="username" required minlength="3" maxlength="32" placeholder="admin">
          </div>
        </div>
        <div class="field">
          <label for="authPass">Kata sandi</label>
          <div class="input-wrap">
            <svg class="input-icon" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            <input id="authPass" name="password" type="password" autocomplete="current-password" required minlength="8" placeholder="••••••••">
            <button type="button" class="input-action" id="togglePass" aria-label="Tampilkan kata sandi">
              <svg viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
          <div class="field-hint" id="passHint" hidden></div>
        </div>
        <div class="field" id="confirmField" hidden>
          <label for="authPass2">Ulangi kata sandi</label>
          <div class="input-wrap">
            <svg class="input-icon" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            <input id="authPass2" name="password2" type="password" autocomplete="new-password" minlength="8" placeholder="••••••••">
          </div>
        </div>
        <div class="auth-error" id="authError" role="alert" hidden></div>
        <button type="submit" class="btn btn-primary btn-block" id="authSubmit">
          <span class="btn-label">Masuk</span>
          <span class="spinner" hidden></span>
        </button>
      </form>

      <footer class="auth-foot">
        <span class="dot dot-ok"></span>
        <span id="authServerInfo">Koneksi aman · Terenkripsi</span>
      </footer>
    </main>
  </div>

  <!-- Kerangka aplikasi -->
  <div id="shell" class="shell" hidden>
    <aside class="sidebar" id="sidebar">
      <div class="sidebar-head">
        <div class="brand-mark small" aria-hidden="true">
          <svg viewBox="0 0 32 32" width="26" height="26"><rect width="32" height="32" rx="9" fill="url(#g2)"/><defs><linearGradient id="g2" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#38bdf8"/><stop offset="1" stop-color="#6366f1"/></linearGradient></defs><ellipse cx="16" cy="11" rx="9" ry="4" fill="#fff" opacity=".95"/><path d="M7 11v10c0 2.2 4 4 9 4s9-1.8 9-4V11" fill="none" stroke="#fff" stroke-width="2.4"/><path d="M7 16c0 2.2 4 4 9 4s9-1.8 9-4" fill="none" stroke="#fff" stroke-width="2.4"/></svg>
        </div>
        <div class="brand-text">
          <strong id="brandName">DBMaster</strong>
          <span>Studio</span>
        </div>
        <button class="icon-btn sidebar-close" id="sidebarClose" aria-label="Tutup menu">
          <svg viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></svg>
        </button>
      </div>

      <nav class="sidebar-nav" id="nav" aria-label="Navigasi utama">
        <div class="nav-group-label">Ringkasan</div>
        <button class="nav-item" data-view="dashboard">
          <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg>
          <span>Dashboard</span>
        </button>
        <button class="nav-item" data-view="server">
          <svg viewBox="0 0 24 24"><rect x="2" y="3" width="20" height="7" rx="2"/><rect x="2" y="14" width="20" height="7" rx="2"/><path d="M6 6.5h.01M6 17.5h.01"/></svg>
          <span>Server</span>
        </button>

        <div class="nav-group-label">Struktur</div>
        <button class="nav-item" data-view="databases">
          <svg viewBox="0 0 24 24"><ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v14c0 1.7 3.6 3 8 3s8-1.3 8-3V5"/><path d="M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3"/></svg>
          <span>Database</span>
        </button>
        <button class="nav-item" data-view="sql">
          <svg viewBox="0 0 24 24"><path d="m8 8-4 4 4 4M16 8l4 4-4 4M14 4l-4 16"/></svg>
          <span>SQL Query</span>
        </button>
        <button class="nav-item" data-view="compare">
          <svg viewBox="0 0 24 24"><path d="M8 3H5a2 2 0 0 0-2 2v3m18 0V5a2 2 0 0 0-2-2h-3m0 18h3a2 2 0 0 0 2-2v-3M3 16v3a2 2 0 0 0 2 2h3"/><path d="M12 8v8M8 12h8"/></svg>
          <span>Bandingkan DB</span>
        </button>

        <div class="nav-group-label">Operasi</div>
        <button class="nav-item" data-view="files">
          <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/></svg>
          <span>File Manager</span>
        </button>
        <button class="nav-item" data-view="automation">
          <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
          <span>Automasi</span>
        </button>
        <button class="nav-item" data-view="backup">
          <svg viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5M12 15V3"/></svg>
          <span>Backup & Impor</span>
        </button>
        <button class="nav-item" data-view="users">
          <svg viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/></svg>
          <span>User MySQL</span>
        </button>
        <button class="nav-item" data-view="logs">
          <svg viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h10"/></svg>
          <span>Log Aktivitas</span>
        </button>

        <div class="nav-group-label">Sistem</div>
        <button class="nav-item" data-view="services">
          <svg viewBox="0 0 24 24"><rect x="2" y="3" width="20" height="7" rx="2"/><rect x="2" y="14" width="20" height="7" rx="2"/><path d="M6 6.5h.01M6 17.5h.01"/></svg>
          <span>Layanan</span>
        </button>
        <button class="nav-item" data-view="phpinfo">
          <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 16v-4M12 8h.01"/></svg>
          <span>PHP Info</span>
        </button>
        <button class="nav-item" data-view="settings">
          <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.9-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.9.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.9 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1A1.7 1.7 0 0 0 4.6 8a1.7 1.7 0 0 0-.3-1.9l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.9.3H9a1.7 1.7 0 0 0 1-1.5V2a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.9-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.9V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg>
          <span>Pengaturan</span>
        </button>
      </nav>

      <div class="sidebar-foot">
        <div class="conn-pill" id="connPill" title="Status koneksi">
          <span class="dot" id="connDot"></span>
          <span id="connText">Tidak terhubung</span>
        </div>
        <div class="version-tag">v<?= htmlspecialchars(APP_VERSION, ENT_QUOTES, 'UTF-8') ?></div>
      </div>
    </aside>

    <div class="sidebar-scrim" id="sidebarScrim" hidden></div>

    <div class="main">
      <header class="topbar">
        <button class="icon-btn" id="sidebarToggle" aria-label="Buka menu">
          <svg viewBox="0 0 24 24"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
        </button>
        <div class="breadcrumb" id="breadcrumb"><span>Dashboard</span></div>
        <div class="topbar-actions">
          <div class="search-box" id="quickSearchWrap">
            <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <input type="search" id="quickSearch" placeholder="Cari database / tabel…" autocomplete="off">
            <kbd>Ctrl K</kbd>
          </div>
          <button class="icon-btn" id="btnRefresh" title="Muat ulang" aria-label="Muat ulang">
            <svg viewBox="0 0 24 24"><path d="M21 12a9 9 0 1 1-2.6-6.4"/><path d="M21 3v6h-6"/></svg>
          </button>
          <button class="icon-btn" id="btnTheme" title="Ganti tema" aria-label="Ganti tema">
            <svg viewBox="0 0 24 24" class="ic-moon"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
            <svg viewBox="0 0 24 24" class="ic-sun"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
          </button>
          <div class="user-menu">
            <button class="user-chip" id="userChip" aria-haspopup="true" aria-expanded="false">
              <span class="avatar" id="userAvatar">A</span>
              <span id="userName">admin</span>
              <svg viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></svg>
            </button>
            <div class="dropdown" id="userDropdown" hidden role="menu">
              <div class="dropdown-head">
                <strong id="ddName">admin</strong>
                <span id="ddRole">admin</span>
              </div>
              <button class="dropdown-item" data-action="change-pass" role="menuitem">
                <svg viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                Ubah kata sandi
              </button>
              <button class="dropdown-item" data-action="about" role="menuitem">
                <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 16v-4M12 8h.01"/></svg>
                Tentang aplikasi
              </button>
              <div class="dropdown-sep"></div>
              <button class="dropdown-item danger" data-action="logout" role="menuitem">
                <svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
                Keluar
              </button>
            </div>
          </div>
        </div>
      </header>

      <main class="content" id="content" tabindex="-1">
        <div class="view-loading">
          <div class="spinner big"></div>
          <p>Memuat…</p>
        </div>
      </main>
    </div>
  </div>

  <!-- Lapisan modal -->
  <div class="modal-layer" id="modalLayer" hidden>
    <div class="modal-backdrop" data-close="1"></div>
    <div class="modal-root" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
      <header class="modal-head">
        <div class="modal-icon" id="modalIcon" hidden></div>
        <h2 id="modalTitle">Judul</h2>
        <button class="icon-btn" data-close="1" aria-label="Tutup">
          <svg viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></svg>
        </button>
      </header>
      <div class="modal-body" id="modalBody"></div>
      <footer class="modal-foot" id="modalFoot"></footer>
    </div>
  </div>

  <!-- Lapisan notifikasi -->
  <div class="toast-stack" id="toastStack" aria-live="polite" aria-atomic="false"></div>

  <!-- Bilah progres global -->
  <div class="global-progress" id="globalProgress" hidden><div class="bar"></div></div>
</div>

<script src="assets/app.js?v=<?= htmlspecialchars(APP_VERSION, ENT_QUOTES, 'UTF-8') ?>" defer></script>
<script src="assets/views.js?v=<?= htmlspecialchars(APP_VERSION, ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
