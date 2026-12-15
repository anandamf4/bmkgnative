<?php
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/csrf.php';

if (!isset($pageTitle)) {
    $pageTitle = "Website Informasi BMKG";
}

$permintaanDataPendingCount = 0;
if (!isset($koneksi)) {
    @include __DIR__ . "/../config/koneksi.php";
}
if (isset($koneksi) && $koneksi instanceof mysqli
    && $koneksi->query("SHOW TABLES LIKE 'permintaan_data'")->num_rows > 0) {
    $statusColRes = $koneksi->query("SHOW COLUMNS FROM permintaan_data LIKE 'status'");
    $hasStatusCol = ($statusColRes instanceof mysqli_result) && $statusColRes->num_rows > 0;
    if ($statusColRes instanceof mysqli_result) {
        $statusColRes->free();
    }
    if (!$hasStatusCol) {
        $koneksi->query("ALTER TABLE permintaan_data ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'belum selesai' AFTER surat_permohonan");
    }
    $pendingRes = $koneksi->query("SELECT COUNT(*) AS total FROM permintaan_data WHERE status = 'belum selesai'");
    if ($pendingRes instanceof mysqli_result) {
        $pendingRow = $pendingRes->fetch_assoc();
        $permintaanDataPendingCount = (int) ($pendingRow["total"] ?? 0);
        $pendingRes->free();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle, ENT_QUOTES, "UTF-8"); ?></title>
    <link rel="stylesheet" href="<?php echo BASE_PATH; ?>/assets/css/style.css?v=<?php echo assetVersion(__DIR__ . '/../public/assets/css/style.css'); ?>">
    <?php if (isset($_SESSION['user_id'])): ?>
    <link rel="stylesheet" href="<?php echo BASE_PATH; ?>/assets/css/dashboard-filter-actions.css?v=<?php echo assetVersion(__DIR__ . '/../public/assets/css/dashboard-filter-actions.css'); ?>">
    <?php endif; ?>
</head>
<body>
    <div class="top-timebar">
        <div class="container timebar-inner">
            <div id="date-display">-</div>
            <div id="clock-display">STANDAR WAKTU INDONESIA - / - UTC</div>
        </div>
    </div>

    <header class="site-header">
        <div class="container">
            <h1 class="logo">
                <a href="<?php echo BASE_PATH; ?>/" class="brand">
                    <img src="<?php echo BASE_PATH; ?>/assets/Logo_BMKG_(2010).png" alt="Logo BMKG" class="brand-logo">
                    <span class="brand-text">
                        <span class="brand-title">BADAN METEOROLOGI KLIMATOLOGI DAN GEOFISIKA</span>
                        <span class="brand-subtitle">STASIUN METEOROLOGI KELAS I SULTAN THAHA JAMBI</span>
                    </span>
                </a>
            </h1>

            <input type="checkbox" id="menu-toggle" class="menu-toggle">
            <label for="menu-toggle" class="menu-toggle-btn">Menu</label>

            <nav class="main-nav">
                <ul class="nav-menu">
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <?php
                        $loggedRole = $_SESSION['role'] ?? 'tu';
                        $showDashboardTU = ($loggedRole === 'admin' || $loggedRole === 'tu');
                        $showDashboardForecaster = ($loggedRole === 'admin' || $loggedRole === 'forecaster');
                        $showDashboardPublikasi = ($loggedRole === 'admin' || $loggedRole === 'publikasi');
                        $showDashboardKegiatanTerkini = ($loggedRole === 'admin' || $loggedRole === 'publikasi');
                        ?>
                        <!-- Menu Pertama: Home Dashboard -->
                        <li>
                            <a href="<?php echo BASE_PATH; ?>/dashboard" style="color: #0056b3; font-weight: bold;">Dashboard</a>
                        </li>

                        <?php if ($showDashboardTU): ?>
                            <li class="dropdown">
                                <a href="#" aria-expanded="false"><span>Profil</span><span class="caret">&#9662;</span></a>
                                <ul class="dropdown-menu">
                                    <li><a href="<?php echo BASE_PATH; ?>/dashboard/daftar-pegawai">Daftar Pegawai</a></li>
                                    <li><a href="<?php echo BASE_PATH; ?>/dashboard/struktur-organisasi">Struktur Organisasi</a></li>
                                    <li><a href="<?php echo BASE_PATH; ?>/dashboard/tentang-kami">Tentang Kami</a></li>
                                    <li><a href="<?php echo BASE_PATH; ?>/dashboard/internship">Internship</a></li>
                                </ul>
                            </li>
                        <?php endif; ?>

                        <?php if ($showDashboardForecaster): ?>
                            <li class="dropdown">
                                <a href="#" aria-expanded="false"><span>Produk & Layanan</span><span class="caret">&#9662;</span></a>
                                <ul class="dropdown-menu dropdown-menu-right">
                                    <li class="dropdown-submenu">
                                        <a href="#" class="submenu-toggle"><span>Publik</span><span class="submenu-caret">&#9656;</span></a>
                                        <ul class="submenu-menu">
                                            <li><a href="<?php echo BASE_PATH; ?>/dashboard/potensi-hujan-harian">Potensi Hujan Harian</a></li>
                                            <li><a href="<?php echo BASE_PATH; ?>/dashboard/peringatan-dini-cuaca-3-hari">Peringatan Dini Cuaca 3 Hari</a></li>
                                            <li><a href="<?php echo BASE_PATH; ?>/dashboard/prakicu-mingguan">Prakicu Mingguan</a></li>
                                            <li><a href="<?php echo BASE_PATH; ?>/dashboard/ikhtisar-cuaca">Ikhtisar Cuaca</a></li>
                                            <li><a href="<?php echo BASE_PATH; ?>/dashboard/hotspot">Hotspot</a></li>
                                            <!-- <li><a href="/dashboard/prakiraan-iklim">Prakiraan Iklim</a></li> -->
                                        </ul>
                                    </li>
                                    <li class="dropdown-submenu">
                                        <a href="#" class="submenu-toggle"><span>Maritim</span><span class="submenu-caret">&#9656;</span></a>
                                        <ul class="submenu-menu">
                                            <li><a href="<?php echo BASE_PATH; ?>/dashboard/prakicu-perairan">Prakicu Perairan</a></li>
                                            <li><a href="<?php echo BASE_PATH; ?>/dashboard/prakicu-pelabuhan">Prakicu Pelabuhan</a></li>
                                        </ul>
                                    </li>
                                </ul>
                            </li>
                        <?php endif; ?>

                        <?php if ($showDashboardPublikasi || $showDashboardKegiatanTerkini): ?>
                            <li class="dropdown">
                                <a href="#" aria-expanded="false"><span>Publikasi</span><span class="caret">&#9662;</span></a>
                                <ul class="dropdown-menu">
                                    <?php if ($showDashboardPublikasi): ?>
                                        <li><a href="<?php echo BASE_PATH; ?>/dashboard/berita">Berita</a></li>
                                        <li><a href="<?php echo BASE_PATH; ?>/dashboard/buletin">Buletin</a></li>
                                    <?php endif; ?>
                                    <?php if ($showDashboardKegiatanTerkini): ?>
                                        <li><a href="<?php echo BASE_PATH; ?>/dashboard/kegiatan-terkini">Kegiatan Terkini</a></li>
                                    <?php endif; ?>
                                </ul>
                            </li>
                        <?php endif; ?>

                        <?php if ($showDashboardTU): ?>
                            <li class="dropdown">
                                <a href="#" aria-expanded="false">
                                    <span>Publik</span>
                                    <?php if ($permintaanDataPendingCount > 0): ?>
                                        <span class="nav-badge" aria-label="<?php echo (int) $permintaanDataPendingCount; ?> permintaan belum selesai"><?php echo (int) $permintaanDataPendingCount; ?></span>
                                    <?php endif; ?>
                                    <span class="caret">&#9662;</span>
                                </a>
                                <ul class="dropdown-menu">
                                    <li><a href="<?php echo BASE_PATH; ?>/dashboard/indeks-kepuasan-masyarakat">Indeks Kepuasan Masyarakat</a></li>
                                    <li>
                                        <a href="<?php echo BASE_PATH; ?>/dashboard/permintaan-data">
                                            Permintaan Data
                                            <?php if ($permintaanDataPendingCount > 0): ?>
                                                <span class="nav-badge" aria-label="<?php echo (int) $permintaanDataPendingCount; ?> permintaan belum selesai"><?php echo (int) $permintaanDataPendingCount; ?></span>
                                            <?php endif; ?>
                                        </a>
                                    </li>
                                    <li><a href="<?php echo BASE_PATH; ?>/dashboard/kritik-dan-saran">Kritik dan Saran</a></li>
                                    <li><a href="<?php echo BASE_PATH; ?>/dashboard/contact-us">Contact Us</a></li>
                                </ul>
                            </li>
                        <?php endif; ?>

                        <li class="dropdown">
                            <a href="#" aria-expanded="false" class="profile-toggle">
                                <div class="profile-avatar-circle">
                                    <svg class="profile-icon" viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 3c1.66 0 3 1.34 3 3s-1.34 3-3 3-3-1.34-3-3 1.34-3 3-3zm0 14.2c-2.5 0-4.71-1.28-6-3.22.03-1.99 4-3.08 6-3.08 1.99 0 5.97 1.09 6 3.08-1.29 1.94-3.5 3.22-6 3.22z"/></svg>
                                </div>
                                <span class="caret">&#9662;</span>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-right profile-dropdown-menu">
                                <li class="profile-dropdown-header">
                                    <div class="profile-dropdown-avatar">
                                        <svg viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 3c1.66 0 3 1.34 3 3s-1.34 3-3 3-3-1.34-3-3 1.34-3 3-3zm0 14.2c-2.5 0-4.71-1.28-6-3.22.03-1.99 4-3.08 6-3.08 1.99 0 5.97 1.09 6 3.08-1.29 1.94-3.5 3.22-6 3.22z"/></svg>
                                    </div>
                                    <div class="profile-dropdown-info">
                                        <div class="profile-dropdown-title">Akun Saya</div>
                                        <div class="profile-dropdown-subtitle"><?php echo htmlspecialchars($_SESSION['username']); ?></div>
                                    </div>
                                </li>
                                <li class="profile-dropdown-divider"></li>
                                <li>
                                    <a href="#" data-modal-open="#modal-logout-confirm" class="profile-dropdown-logout-link">
                                        <svg class="logout-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                                            <polyline points="16 17 21 12 16 7"></polyline>
                                            <line x1="21" y1="12" x2="9" y2="12"></line>
                                        </svg>
                                        <span>Keluar</span>
                                    </a>
                                </li>
                            </ul>
                        </li>
                    <?php else: ?>
                        <li class="dropdown">
                            <a href="#" aria-expanded="false"><span>Profil</span><span class="caret">&#9662;</span></a>
                            <ul class="dropdown-menu">
                                <li><a href="<?php echo BASE_PATH; ?>/daftar-pegawai">Daftar Pegawai</a></li>
                                <li><a href="<?php echo BASE_PATH; ?>/struktur-organisasi">Struktur Organisasi</a></li>
                                <li><a href="<?php echo BASE_PATH; ?>/tentang-kami">Tentang Kami</a></li>
                                <li><a href="<?php echo BASE_PATH; ?>/internship">Internship</a></li>
                            </ul>
                        </li>

                        <li class="dropdown">
                            <a href="#" aria-expanded="false"><span>Produk & Layanan</span><span class="caret">&#9662;</span></a>
                            <ul class="dropdown-menu dropdown-menu-right">
                                <li class="dropdown-submenu">
                                    <a href="#" class="submenu-toggle"><span>Publik</span><span class="submenu-caret">&#9656;</span></a>
                                    <ul class="submenu-menu">
                                        <li><a href="<?php echo BASE_PATH; ?>/prakiraan-cuaca-harian">Prakiraan Cuaca Harian</a></li>
                                        <li><a href="<?php echo BASE_PATH; ?>/warning-mews">Warning (Mews)</a></li>
                                        <li><a href="<?php echo BASE_PATH; ?>/potensi-hujan-harian">Potensi Hujan Harian</a></li>
                                        <li><a href="<?php echo BASE_PATH; ?>/peringatan-dini-cuaca-3-hari">Peringatan Dini Cuaca 3 Hari</a></li>
                                        <li><a href="<?php echo BASE_PATH; ?>/prakicu-mingguan">Prakicu Mingguan</a></li>
                                        <li><a href="<?php echo BASE_PATH; ?>/ikhtisar-cuaca">Ikhtisar Cuaca</a></li>
                                        <li><a href="<?php echo BASE_PATH; ?>/kualitas-udara">Kualitas Udara</a></li>
                                        <li><a href="<?php echo BASE_PATH; ?>/hotspot">Hotspot</a></li>
                                        <li><a href="<?php echo BASE_PATH; ?>/satelit">Satelit</a></li>
                                        <!-- <li><a href="/prakiraan-iklim">Prakiraan Iklim</a></li> -->
                                    </ul>
                                </li>
                                <li class="dropdown-submenu">
                                    <a href="#" class="submenu-toggle"><span>Penerbangan</span><span class="submenu-caret">&#9656;</span></a>
                                    <ul class="submenu-menu">
                                        <li><a href="<?php echo BASE_PATH; ?>/cuaca-bandara">Cuaca Bandara</a></li>
                                        <li><a href="https://inasiam.bmkg.go.id/" target="_blank" rel="noopener noreferrer">INA-SIAM</a></li>
                                    </ul>
                                </li>
                                <li class="dropdown-submenu">
                                    <a href="#" class="submenu-toggle"><span>Maritim</span><span class="submenu-caret">&#9656;</span></a>
                                    <ul class="submenu-menu">
                                        <li><a href="<?php echo BASE_PATH; ?>/prakicu-perairan">Prakicu Perairan</a></li>
                                        <li><a href="<?php echo BASE_PATH; ?>/prakicu-pelabuhan">Prakicu Pelabuhan</a></li>
                                        <li><a href="https://maritim.bmkg.go.id/ofs" target="_blank" rel="noopener noreferrer">BMKG-OFS</a></li>
                                    </ul>
                                </li>
                            </ul>
                        </li>

                        <li class="dropdown">
                            <a href="#" aria-expanded="false"><span>Publikasi</span><span class="caret">&#9662;</span></a>
                            <ul class="dropdown-menu">
                                <li><a href="<?php echo BASE_PATH; ?>/berita">Berita</a></li>
                                <li><a href="<?php echo BASE_PATH; ?>/buletin">Buletin</a></li>
                                <li><a href="<?php echo BASE_PATH; ?>/kegiatan-terkini">Kegiatan Terkini</a></li>
                            </ul>
                        </li>

                        <li class="dropdown">
                            <a href="#" aria-expanded="false">
                                <span>Publik</span>
                                <span class="caret">&#9662;</span>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-right">
                                <li><a href="<?php echo BASE_PATH; ?>/indeks-kepuasan-masyarakat">Indeks Kepuasan Masyarakat</a></li>
                                <li>
                                    <a href="<?php echo BASE_PATH; ?>/permintaan-data">
                                        Permintaan Data
                                    </a>
                                </li>
                                <li><a href="<?php echo BASE_PATH; ?>/kritik-dan-saran">Kritik dan Saran</a></li>
                                <li><a href="<?php echo BASE_PATH; ?>/contact-us">Contact Us</a></li>
                            </ul>
                        </li>

                    <?php endif; ?>
                </ul>
            </nav>
        </div>
        
        <?php if (isset($_SESSION['user_id'])): ?>
            <!-- Modal Konfirmasi Logout -->
            <div class="modal" id="modal-logout-confirm" aria-hidden="true">
                <div class="modal-backdrop" data-modal-close></div>
                <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Konfirmasi Keluar">
                    <div class="modal-header">
                        <h3>Konfirmasi Keluar</h3>
                        <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
                    </div>
                    <div class="modal-body" style="padding: 20px 0; text-align: center;">
                        <p style="font-size: 16px; margin-bottom: 20px; color: var(--text-color);">Apakah anda ingin keluar?</p>
                        <form method="post" action="<?php echo BASE_PATH; ?>/auth/logout" class="form-actions" style="display: flex; justify-content: center; gap: 10px;">
                            <button type="button" class="btn" data-modal-close style="min-width: 80px;">Tidak</button>
                            <button type="submit" class="btn btn-primary" style="min-width: 80px;">Ya</button>
                            <?php echo csrf_field(); ?>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </header>

    <main class="<?php echo !empty($homePage) ? 'main-content home-main-wrapper' : 'container main-content'; ?>">
