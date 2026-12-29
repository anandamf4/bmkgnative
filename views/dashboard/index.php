<?php
/**
 * Dashboard Utama BMKG
 * Menampilkan: statistik permintaan data, grafik aktivitas,
 * notifikasi kepatuhan jadwal, dan log aktivitas (admin only).
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Proteksi Halaman
if (!isset($_SESSION['user_id'])) {
    header("Location: " . BASE_PATH . "/auth/login");
    exit;
}

$pageTitle = "Dashboard - BMKG Jambi";
require_once __DIR__ . '/../../config/koneksi.php';

$role      = $_SESSION['role']    ?? 'tu';
$namaUser  = $_SESSION['nama']    ?? 'Pengguna';
$isAdmin   = ($role === 'admin');

// Flag Hak Akses Tampilan Komponen Dashboard per Role (Server-side)
$canViewStats            = in_array($role, ['admin', 'tu'], true);
$canViewBeritaChart      = in_array($role, ['admin', 'publikasi'], true);
$canViewKegiatanChart    = in_array($role, ['admin', 'publikasi'], true);
$canViewCharts           = ($canViewBeritaChart || $canViewKegiatanChart);
$canViewNotifPanel       = true; // Tampil untuk semua role
$canViewSchedule         = in_array($role, ['admin', 'forecaster', 'publikasi'], true);
$canNotifPermintaanData  = in_array($role, ['admin', 'tu'], true);
$canNotifJadwalKepatuhan = in_array($role, ['admin', 'forecaster', 'publikasi'], true);

// ============================================================
// Pastikan tabel activity_log tersedia (TANPA seed data)
// ============================================================
$koneksi->query(
    "CREATE TABLE IF NOT EXISTS activity_log (
        id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id    INT UNSIGNED NOT NULL DEFAULT 0,
        username   VARCHAR(50)  NOT NULL DEFAULT '',
        nama       VARCHAR(100) NOT NULL DEFAULT '',
        role       VARCHAR(30)  NOT NULL DEFAULT '',
        aktivitas  VARCHAR(255) NOT NULL DEFAULT '',
        modul      VARCHAR(100) NOT NULL DEFAULT '',
        keterangan TEXT         NOT NULL,
        created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_al_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

// ============================================================
// Statistik Permintaan Data
// ============================================================
$statMasuk    = 0;
$statSelesai  = 0;
$statNotif    = 0;

// Pastikan tabel permintaan_data ada (auto-ensure ringan)
$koneksi->query(
    "CREATE TABLE IF NOT EXISTS permintaan_data (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        status VARCHAR(20) NOT NULL DEFAULT 'belum selesai',
        status_permintaan VARCHAR(50) NOT NULL DEFAULT 'Diterima',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

// Perbaikan 1: Permintaan Selesai = status_permintaan IN ('Terima Data', 'Selesai')
// Perbaikan 2: Notifikasi Baru    = status = 'belum selesai' (sama dengan navbar)
$stmtStats = $koneksi->prepare(
    "SELECT
        COUNT(*) AS total_masuk,
        SUM(CASE WHEN status_permintaan LIKE '%Terima%Selesai%' OR status_permintaan = 'Selesai' OR status = 'selesai' THEN 1 ELSE 0 END) AS total_selesai,
        SUM(CASE WHEN status = 'belum selesai' THEN 1 ELSE 0 END) AS total_notif
     FROM permintaan_data"
);
if ($stmtStats) {
    $stmtStats->execute();
    $resStats = $stmtStats->get_result();
    $stmtStats->close();
    if ($resStats instanceof mysqli_result) {
        $rowStats = $resStats->fetch_assoc();
        $resStats->free();
        $statMasuk   = (int) ($rowStats['total_masuk']   ?? 0);
        $statSelesai = (int) ($rowStats['total_selesai'] ?? 0);
        $statNotif   = (int) ($rowStats['total_notif']   ?? 0);
    }
}

// ============================================================
// Ambil detail permintaan yang belum selesai (khusus admin & tu)
// ============================================================
$notifDetailList = [];
$requestQueue = [];
$queuePage = 1;
$queuePerPage = 10;
$queueTotalPages = 1;
$queueOffset = 0;
if ($canNotifPermintaanData) {
    $requestOrder = $role === 'tu' ? 'ASC' : 'DESC';
    $stmtNotifDetail = $koneksi->prepare(
        "SELECT id, nomor_tiket, nama_lengkap, instansi, status_permintaan, created_at
         FROM permintaan_data
         WHERE status = 'belum selesai'
         ORDER BY created_at $requestOrder, id $requestOrder
         LIMIT 50"
    );
    if ($stmtNotifDetail) {
        $stmtNotifDetail->execute();
        $resND = $stmtNotifDetail->get_result();
        $stmtNotifDetail->close();
        if ($resND instanceof mysqli_result) {
            while ($rowND = $resND->fetch_assoc()) {
                $notifDetailList[] = $rowND;
            }
            $resND->free();
        }
    }
    if (in_array($role, ['admin', 'tu'], true)) {
        $requestedPage = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($requestedPage !== false && $requestedPage !== null) {
            $queuePage = $requestedPage;
        }
        $queueTotalPages = max(1, (int) ceil($statNotif / $queuePerPage));
        $queuePage = min($queuePage, $queueTotalPages);
        $queueOffset = ($queuePage - 1) * $queuePerPage;

        $stmtQueue = $koneksi->prepare(
            "SELECT id, nomor_tiket, nama_lengkap, instansi, status_permintaan, created_at
             FROM permintaan_data
             WHERE status = 'belum selesai'
             ORDER BY created_at ASC, id ASC
             LIMIT ? OFFSET ?"
        );
        if ($stmtQueue) {
            $stmtQueue->bind_param('ii', $queuePerPage, $queueOffset);
            $stmtQueue->execute();
            $resQueue = $stmtQueue->get_result();
            $stmtQueue->close();
            if ($resQueue instanceof mysqli_result) {
                while ($rowQueue = $resQueue->fetch_assoc()) {
                    $requestQueue[] = $rowQueue;
                }
                $resQueue->free();
            }
        }
    }
}

// ============================================================
// Jadwal & Kepatuhan Data
// ============================================================

// Helper: cek apakah tabel ada
function tableExists(mysqli $db, string $tableName): bool
{
    $res = $db->query("SHOW TABLES LIKE '" . $db->real_escape_string($tableName) . "'");
    $exists = ($res instanceof mysqli_result && $res->num_rows > 0);
    if ($res instanceof mysqli_result) {
        $res->free();
    }
    return $exists;
}

// Helper: hitung record hari ini dari suatu tabel & kolom tanggal
function countTodayRecords(mysqli $db, string $table, string $dateCol, ?string $timeCondition = null): int
{
    if (!tableExists($db, $table)) {
        return -1;
    }
    $extra = $timeCondition ? " AND $timeCondition" : '';
    $stmt  = $db->prepare("SELECT COUNT(*) AS n FROM `$table` WHERE DATE($dateCol) = ?$extra");
    if (!$stmt) {
        return 0;
    }
    $today = date('Y-m-d');
    $stmt->bind_param('s', $today);
    $stmt->execute();
    $res = $stmt->get_result();
    $stmt->close();
    if ($res instanceof mysqli_result) {
        $row = $res->fetch_assoc();
        $res->free();
        return (int) ($row['n'] ?? 0);
    }
    return 0;
}

// Helper: hitung record minggu ini (ISO week)
function countThisWeekRecords(mysqli $db, string $table, string $dateCol): int
{
    if (!tableExists($db, $table)) {
        return -1;
    }
    $stmt = $db->prepare(
        "SELECT COUNT(*) AS n FROM `$table`
         WHERE YEARWEEK($dateCol, 1) = YEARWEEK(CURDATE(), 1)"
    );
    if (!$stmt) {
        return 0;
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $stmt->close();
    if ($res instanceof mysqli_result) {
        $row = $res->fetch_assoc();
        $res->free();
        return (int) ($row['n'] ?? 0);
    }
    return 0;
}

// Helper: hitung record bulan ini
function countThisMonthRecords(mysqli $db, string $table, string $dateCol): int
{
    if (!tableExists($db, $table)) {
        return -1;
    }
    $stmt = $db->prepare(
        "SELECT COUNT(*) AS n FROM `$table`
         WHERE YEAR($dateCol) = YEAR(CURDATE()) AND MONTH($dateCol) = MONTH(CURDATE())"
    );
    if (!$stmt) {
        return 0;
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $stmt->close();
    if ($res instanceof mysqli_result) {
        $row = $res->fetch_assoc();
        $res->free();
        return (int) ($row['n'] ?? 0);
    }
    return 0;
}

// Helper: ambil waktu terakhir update
function getLastUpdateTime(mysqli $db, string $table, string $dateCol): string
{
    if (!tableExists($db, $table)) {
        return '-';
    }
    $res = $db->query("SELECT MAX($dateCol) AS last FROM `$table`");
    if ($res instanceof mysqli_result) {
        $row = $res->fetch_assoc();
        $res->free();
        if (!empty($row['last'])) {
            return date('d M Y H:i', strtotime($row['last']));
        }
    }
    return '-';
}

// Cek kepatuhan kegiatan rutin
$potensiHujanCount = countTodayRecords($koneksi, 'potensi_hujan_harian', 'created_at');
$pdc3Count         = countTodayRecords($koneksi, 'peringatan_dini_cuaca_3_hari', 'created_at');
$perairanCount     = countTodayRecords($koneksi, 'prakicu_perairan', 'created_at');
$pelabuhanCount    = countTodayRecords($koneksi, 'prakicu_pelabuhan', 'created_at');
$mingguanCount     = countThisWeekRecords($koneksi, 'prakicu_mingguan', 'created_at');
$ikhtisarCount     = countTodayRecords($koneksi, 'ikhtisar_cuaca', 'created_at');
$hotspotPagiCount  = countTodayRecords($koneksi, 'hotspot_dataset', 'created_at', "TIME(created_at) < '12:00:00'");
$hotspotSoreCount  = countTodayRecords($koneksi, 'hotspot_dataset', 'created_at', "TIME(created_at) >= '12:00:00'");
$buletinCount      = countThisMonthRecords($koneksi, 'buletin', 'created_at');

$lastPotensiHujan = getLastUpdateTime($koneksi, 'potensi_hujan_harian', 'created_at');
$lastPdc3         = getLastUpdateTime($koneksi, 'peringatan_dini_cuaca_3_hari', 'created_at');
$lastPerairan     = getLastUpdateTime($koneksi, 'prakicu_perairan', 'created_at');
$lastPelabuhan    = getLastUpdateTime($koneksi, 'prakicu_pelabuhan', 'created_at');
$lastMingguan     = getLastUpdateTime($koneksi, 'prakicu_mingguan', 'created_at');
$lastIkhtisar     = getLastUpdateTime($koneksi, 'ikhtisar_cuaca', 'created_at');
$lastHotspot      = getLastUpdateTime($koneksi, 'hotspot_dataset', 'created_at');
$lastIklim        = getLastUpdateTime($koneksi, 'prakiraan_iklim', 'created_at');
$lastBuletin      = getLastUpdateTime($koneksi, 'buletin', 'created_at');

// ============================================================
// Notifikasi Terbaru (server-side per role)
// ============================================================
$notifications = [];
$publicationNotifications = [];
$activityNotifications = [];

$canNotifPermintaanData  = in_array($role, ['admin', 'tu'], true);
$canNotifJadwalKepatuhan = in_array($role, ['admin', 'forecaster', 'publikasi'], true);

// 1. Permintaan data belum selesai (hanya admin & tu)
if ($canNotifPermintaanData && $statNotif > 0) {
    $notifications[] = [
        'type' => 'danger',
        'icon' => '🔔',
        'text' => "Ada <strong>" . $statNotif . "</strong> permintaan data yang belum ditindaklanjuti",
        'sub'  => 'Permintaan dengan status belum selesai',
    ];
}

// 2. Peringatan kepatuhan jadwal (8 kegiatan rutin - hanya admin & forecaster)
if ($canNotifJadwalKepatuhan) {
    $currentHour       = (int) date('H');
    $currentDay        = (int) date('N'); // 1 = Senin, 7 = Minggu
    $currentDayOfMonth = (int) date('j'); // 1..31

    if (in_array($role, ['admin', 'forecaster'], true)) {
        if ($potensiHujanCount === 0 && $currentHour >= 8) {
            $notifications[] = [
                'type' => 'warning',
                'icon' => '⚠️',
                'text' => "Data <strong>" . htmlspecialchars('Potensi Hujan Harian', ENT_QUOTES, 'UTF-8') . "</strong> hari ini belum ditambahkan",
                'sub'  => 'Jadwal: setiap hari pukul 08.00 WIB',
            ];
        }
        if ($pdc3Count === 0 && $currentHour >= 8) {
            $notifications[] = [
                'type' => 'warning',
                'icon' => '⚠️',
                'text' => "Data <strong>" . htmlspecialchars('Peringatan Dini Cuaca 3 Hari', ENT_QUOTES, 'UTF-8') . "</strong> hari ini belum ditambahkan",
                'sub'  => 'Jadwal: setiap hari pukul 08.00 WIB',
            ];
        }
        if ($perairanCount === 0 && $currentHour >= 14) {
            $notifications[] = [
                'type' => 'warning',
                'icon' => '⚠️',
                'text' => "Data <strong>" . htmlspecialchars('Prakicu Perairan', ENT_QUOTES, 'UTF-8') . "</strong> hari ini belum ditambahkan",
                'sub'  => 'Jadwal: setiap hari pukul 14.00 WIB',
            ];
        }
        if ($pelabuhanCount === 0 && $currentHour >= 14) {
            $notifications[] = [
                'type' => 'warning',
                'icon' => '⚠️',
                'text' => "Data <strong>" . htmlspecialchars('Prakicu Pelabuhan', ENT_QUOTES, 'UTF-8') . "</strong> hari ini belum ditambahkan",
                'sub'  => 'Jadwal: setiap hari pukul 14.00 WIB',
            ];
        }
        if ($mingguanCount === 0 && $currentDay === 1 && $currentHour >= 13) {
            $notifications[] = [
                'type' => 'warning',
                'icon' => '⚠️',
                'text' => "Data <strong>" . htmlspecialchars('Prakicu Mingguan', ENT_QUOTES, 'UTF-8') . "</strong> minggu ini belum diupdate",
                'sub'  => 'Jadwal: seminggu sekali, Senin pukul 13.00 WIB',
            ];
        }
        if ($ikhtisarCount === 0 && $currentHour >= 7) {
            $notifications[] = [
                'type' => 'warning',
                'icon' => '⚠️',
                'text' => "Data <strong>" . htmlspecialchars('Ikhtisar Cuaca', ENT_QUOTES, 'UTF-8') . "</strong> hari ini belum ditambahkan",
                'sub'  => 'Jadwal: setiap hari pukul 07.00 WIB',
            ];
        }
        if ($hotspotPagiCount === 0 && $currentHour >= 5) {
            $notifications[] = [
                'type' => 'warning',
                'icon' => '⚠️',
                'text' => "Data <strong>" . htmlspecialchars('Hotspot Pagi', ENT_QUOTES, 'UTF-8') . "</strong> hari ini belum ditambahkan",
                'sub'  => 'Jadwal: setiap hari pukul 05.00 WIB',
            ];
        }
        if ($hotspotSoreCount === 0 && $currentHour >= 17) {
            $notifications[] = [
                'type' => 'warning',
                'icon' => '⚠️',
                'text' => "Data <strong>" . htmlspecialchars('Hotspot Sore', ENT_QUOTES, 'UTF-8') . "</strong> hari ini belum ditambahkan",
                'sub'  => 'Jadwal: setiap hari pukul 17.00 WIB',
            ];
        }
    }

    if (in_array($role, ['admin', 'publikasi'], true)) {
        if ($buletinCount === 0 && $currentDayOfMonth >= 5) {
            $notifications[] = [
                'type' => 'warning',
                'icon' => '⚠️',
                'text' => "Data <strong>" . htmlspecialchars('Buletin Bulanan', ENT_QUOTES, 'UTF-8') . "</strong> bulan ini belum ditambahkan",
                'sub'  => 'Jadwal: sebulan sekali, tanggal 5 pukul 08.00 WIB',
            ];
        }
    }
}

// 3. Notifikasi publikasi konten untuk admin dan publikasi
if (in_array($role, ['admin', 'publikasi'], true)) {
    $pubItems = [];

    if (in_array($role, ['admin', 'publikasi'], true)) {
        // Berita dan buletin hanya untuk admin dan publikasi.
        $stmtB = $koneksi->prepare(
            "SELECT judul, created_at, updated_at
             FROM berita
             WHERE (status = 'Publish' OR status = 'publish')
             ORDER BY updated_at DESC, created_at DESC
             LIMIT 10"
        );
        if ($stmtB) {
            $stmtB->execute();
            $resB = $stmtB->get_result();
            if ($resB instanceof mysqli_result) {
                while ($rowB = $resB->fetch_assoc()) {
                    $pTime = !empty($rowB['updated_at']) ? $rowB['updated_at'] : $rowB['created_at'];
                    $pubItems[] = [
                        'time_raw' => strtotime($pTime),
                        'type'     => 'success',
                        'icon'     => '📰',
                        'text'     => "Berita '<strong>" . htmlspecialchars($rowB['judul'], ENT_QUOTES, 'UTF-8') . "</strong>' baru saja dipublish pada " . date('d M Y H:i', strtotime($pTime)) . " WIB",
                        'sub'      => 'Konten Berita',
                    ];
                }
                $resB->free();
            }
            $stmtB->close();
        }

        $stmtBul = $koneksi->prepare(
            "SELECT judul, created_at, updated_at
             FROM buletin
             WHERE (LOWER(status) = 'publish')
             ORDER BY updated_at DESC, created_at DESC
             LIMIT 10"
        );
        if ($stmtBul) {
            $stmtBul->execute();
            $resBul = $stmtBul->get_result();
            if ($resBul instanceof mysqli_result) {
                while ($rowBul = $resBul->fetch_assoc()) {
                    $pTime = !empty($rowBul['updated_at']) ? $rowBul['updated_at'] : $rowBul['created_at'];
                    $pubItems[] = [
                        'time_raw' => strtotime($pTime),
                        'type'     => 'success',
                        'icon'     => '📚',
                        'text'     => "Buletin '<strong>" . htmlspecialchars($rowBul['judul'], ENT_QUOTES, 'UTF-8') . "</strong>' baru saja dipublish pada " . date('d M Y H:i', strtotime($pTime)) . " WIB",
                        'sub'      => 'Konten Buletin',
                    ];
                }
                $resBul->free();
            }
            $stmtBul->close();
        }
    }

    if (in_array($role, ['admin', 'publikasi'], true)) {
        $stmtKegiatan = $koneksi->prepare(
            "SELECT judul, created_at, updated_at
             FROM kegiatan_terkini
             WHERE status = 'Publish'
             ORDER BY updated_at DESC, created_at DESC
             LIMIT 10"
        );
        if ($stmtKegiatan) {
            $stmtKegiatan->execute();
            $resKegiatan = $stmtKegiatan->get_result();
            if ($resKegiatan instanceof mysqli_result) {
                while ($rowKegiatan = $resKegiatan->fetch_assoc()) {
                    $pTime = !empty($rowKegiatan['updated_at']) ? $rowKegiatan['updated_at'] : $rowKegiatan['created_at'];
                    $pubItems[] = [
                        'time_raw' => strtotime($pTime),
                        'type'     => 'success',
                        'icon'     => '📅',
                        'text'     => "Kegiatan Terkini '<strong>" . htmlspecialchars($rowKegiatan['judul'], ENT_QUOTES, 'UTF-8') . "</strong>' baru saja dipublish pada " . date('d M Y H:i', strtotime($pTime)) . " WIB",
                        'sub'      => 'Konten Kegiatan Terkini',
                    ];
                }
                $resKegiatan->free();
            }
            $stmtKegiatan->close();
        }
    }

    // Urutkan seluruh publikasi terbaru berdasarkan waktu update.
    usort($pubItems, function ($a, $b) {
        return $b['time_raw'] <=> $a['time_raw'];
    });

    $publicationLimit = $role === 'publikasi' ? 10 : 5;
    $pubItems = array_slice($pubItems, 0, $publicationLimit);

    foreach ($pubItems as $pi) {
        $publicationNotifications[] = [
            'type' => $pi['type'],
            'icon' => $pi['icon'],
            'text' => $pi['text'],
            'sub'  => $pi['sub'],
        ];
    }
}

// Aktivitas terbaru hanya ditampilkan kepada admin.
if ($isAdmin) {
    $stmtActivity = $koneksi->prepare(
        "SELECT nama, username, aktivitas, modul, keterangan, created_at
         FROM activity_log
         ORDER BY created_at DESC
         LIMIT 5"
    );
    if ($stmtActivity) {
        $stmtActivity->execute();
        $resActivity = $stmtActivity->get_result();
        $stmtActivity->close();
        if ($resActivity instanceof mysqli_result) {
            while ($rowActivity = $resActivity->fetch_assoc()) {
                $activityName = !empty($rowActivity['nama']) ? $rowActivity['nama'] : $rowActivity['username'];
                $activityTime = strtotime($rowActivity['created_at']);
                $activityDetail = trim((string) $rowActivity['keterangan']);
                $activityNotifications[] = [
                    'type' => 'info',
                    'icon' => '🕒',
                    'text' => '<strong>' . htmlspecialchars($activityName, ENT_QUOTES, 'UTF-8') . '</strong>: ' . htmlspecialchars($rowActivity['aktivitas'], ENT_QUOTES, 'UTF-8'),
                    'sub'  => htmlspecialchars($rowActivity['modul'], ENT_QUOTES, 'UTF-8')
                        . ($activityDetail !== '' ? ' — ' . htmlspecialchars($activityDetail, ENT_QUOTES, 'UTF-8') : '')
                        . ($activityTime ? ' · ' . date('d M Y H:i', $activityTime) . ' WIB' : ''),
                ];
            }
            $resActivity->free();
        }
    }
}

if (empty($notifications) && empty($publicationNotifications) && empty($activityNotifications)) {
    $notifications[] = [
        'type' => 'info',
        'icon' => '✅',
        'text' => "Tidak ada notifikasi saat ini",
        'sub'  => 'Semua tugas telah terpenuhi / tidak ada peringatan untuk peran Anda saat ini',
    ];
}

$statusNotifications = $notifications;
$notifications = array_merge($notifications, $publicationNotifications, $activityNotifications);

// Helper: format badge status jadwal
function schedBadge(int $count): string
{
    if ($count < 0) {
        return '<span class="dbh-badge-na">— Data Eksternal</span>';
    }
    if ($count > 0) {
        return '<span class="dbh-badge-selesai"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="width:12px;height:12px;"><polyline points="20 6 9 17 4 12"/></svg> Selesai</span>';
    }
    return '<span class="dbh-badge-belum"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:12px;height:12px;"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg> Belum Ditambahkan</span>';
}

include __DIR__ . '/../../includes/header.php';
?>

<link rel="stylesheet" href="<?php echo BASE_PATH; ?>/assets/css/dashboard-home.css?v=1.0.13">

<section class="container dashboard-home-page" style="padding-top: 0; padding-bottom: 0; margin-top: -10px !important;">

    <!-- Welcome Header -->
    <div class="card" style="padding: 20px 24px; margin-top: 0; margin-bottom: 14px; background: linear-gradient(135deg, #1d4ed8 0%, #0e3a9c 100%); color: #fff; border-radius: 10px; border: none; box-shadow: 0 4px 16px rgba(29,78,216,0.25);">
        <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;">
            <div>
                <h2 style="margin: 0 0 4px 0; font-size: 22px; font-weight:700;">Selamat Datang, <?php echo htmlspecialchars($namaUser, ENT_QUOTES, 'UTF-8'); ?>!</h2>
                <p style="margin: 0; opacity: 0.85; font-size: 13px;">
                    Masuk sebagai: <strong style="text-transform:uppercase; background:rgba(255,255,255,0.2); padding:2px 8px; border-radius:4px; font-size:11px;"><?php echo htmlspecialchars($role, ENT_QUOTES, 'UTF-8'); ?></strong>
                    &nbsp;|&nbsp; <?php echo date('l, d F Y'); ?>
                </p>
            </div>
        </div>
    </div>

    <?php if ($canViewStats): ?>
    <!-- ==========================================
         BOX STATISTIK (3 box)
         ========================================== -->
    <div class="dbh-stats-grid">

        <!-- Permintaan Data Masuk -->
        <div class="dbh-stat-card">
            <div class="dbh-stat-icon blue">
                <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6zm4 18H6V4h7v5h5v11z"/></svg>
            </div>
            <div class="dbh-stat-body">
                <p class="dbh-stat-label">Total Permintaan Data Masuk</p>
                <p class="dbh-stat-value"><?php echo number_format($statMasuk); ?></p>
                <p class="dbh-stat-sub">Semua permintaan tercatat</p>
            </div>
        </div>

        <!-- Permintaan Selesai (Terima Data & Selesai) -->
        <div class="dbh-stat-card">
            <div class="dbh-stat-icon green">
                <svg viewBox="0 0 24 24"><path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41L9 16.17z"/></svg>
            </div>
            <div class="dbh-stat-body">
                <p class="dbh-stat-label">Permintaan Data Selesai</p>
                <p class="dbh-stat-value"><?php echo number_format($statSelesai); ?></p>
                <p class="dbh-stat-sub">Status: Terima Data &amp; Selesai</p>
            </div>
        </div>

        <!-- Notifikasi (belum selesai — sama dengan navbar) -->
        <div class="dbh-stat-card">
            <div class="dbh-stat-icon <?php echo $statNotif > 0 ? 'red' : 'orange'; ?>">
                <svg viewBox="0 0 24 24"><path d="M12 22c1.1 0 2-.9 2-2h-4c0 1.1.9 2 2 2zm6-6v-5c0-3.07-1.63-5.64-4.5-6.32V4c0-.83-.67-1.5-1.5-1.5s-1.5.67-1.5 1.5v.68C7.64 5.36 6 7.92 6 11v5l-2 2v1h16v-1l-2-2z"/></svg>
            </div>
            <div class="dbh-stat-body">
                <p class="dbh-stat-label">Notifikasi Permintaan Data</p>
                <p class="dbh-stat-value"><?php echo number_format($statNotif); ?></p>
                <p class="dbh-stat-sub"><?php echo $statNotif > 0 ? '<strong style="color:#dc2626">Belum ditindaklanjuti</strong>' : 'Semua sudah ditindaklanjuti'; ?></p>
            </div>
        </div>

    </div><!-- /.dbh-stats-grid -->
    <?php endif; ?>

    <!-- ==========================================
         GRAFIK + NOTIFIKASI (2 kolom sejajar)
         ========================================== -->
    <div class="dbh-main-row" <?php if (!$canViewCharts): ?>style="grid-template-columns: 1fr;"<?php endif; ?>>

        <?php if ($canViewCharts): ?>
        <!-- Chart Section -->
        <div class="dbh-chart-card">
            <div class="dbh-chart-header">
                <div class="dbh-chart-title">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                    <h3>Ringkasan Aktivitas</h3>
                </div>
                <div class="dbh-chart-filter" id="dbh-filter-wrap">
                    <button class="dbh-filter-btn" data-range="today">Hari Ini</button>
                    <button class="dbh-filter-btn active" data-range="7days">7 Hari</button>
                    <button class="dbh-filter-btn" data-range="1month">1 Bulan</button>
                    <button class="dbh-filter-btn" data-range="3months">3 Bulan</button>
                    <button class="dbh-filter-btn" data-range="1year">1 Tahun</button>
                </div>
            </div>

            <div class="dbh-charts-row" <?php if (!($canViewBeritaChart && $canViewKegiatanChart)): ?>style="grid-template-columns: 1fr;"<?php endif; ?>>
                <?php if ($canViewBeritaChart): ?>
                <div class="dbh-chart-wrap">
                    <h4>Berita</h4>
                    <div class="dbh-chart-canvas-wrap">
                        <canvas id="chartBerita"></canvas>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($canViewKegiatanChart): ?>
                <div class="dbh-chart-wrap">
                    <h4>Kegiatan Terkini</h4>
                    <div class="dbh-chart-canvas-wrap">
                        <canvas id="chartKegiatan"></canvas>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($canViewNotifPanel): ?>
        <!-- Notifikasi Panel -->
        <div class="dbh-notif-card">
            <div class="dbh-notif-header">
                <h3>🔔 Notifikasi Terbaru</h3>
                <a href="#" id="dbh-notif-lihat-semua">Lihat Semua</a>
            </div>
            <ul class="dbh-notif-list">
                <?php foreach (array_slice($notifications, 0, 3) as $notif): ?>
                <li class="dbh-notif-item <?php echo htmlspecialchars($notif['type'], ENT_QUOTES, 'UTF-8'); ?>">
                    <span class="dbh-notif-dot"></span>
                    <div class="dbh-notif-body">
                        <p><?php echo $notif['text']; ?></p>
                        <span><?php echo htmlspecialchars($notif['sub'], ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                    <span class="dbh-notif-icon"><?php echo $notif['icon']; ?></span>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php if (count($notifications) > 3): ?>
            <div class="dbh-notif-footer">
                <a href="#" id="dbh-notif-lihat-semua-2">Lihat Semua Notifikasi (<?php echo count($notifications); ?>)</a>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

    </div><!-- /.dbh-main-row -->

    <!-- ==========================================
         MODAL NOTIFIKASI SEMUA
         ========================================== -->
    <div id="modal-notifikasi" style="display:none; position:fixed; inset:0; z-index:9999; align-items:center; justify-content:center;">
        <div id="modal-notifikasi-backdrop" style="position:absolute; inset:0; background:rgba(0,0,0,0.45);"></div>
        <div style="position:relative; z-index:1; background:#fff; border-radius:12px; width:90%; max-width:560px; max-height:85vh; display:flex; flex-direction:column; box-shadow:0 20px 60px rgba(0,0,0,0.2);">
            <!-- Modal Header -->
            <div style="display:flex; align-items:center; justify-content:space-between; padding:18px 22px; border-bottom:1px solid #f1f5f9;">
                <h3 style="margin:0; font-size:15px; font-weight:700; color:#1e293b;">🔔 Semua Notifikasi <span style="font-size:12px; background:#ef4444; color:#fff; border-radius:9999px; padding:2px 8px; margin-left:6px; font-weight:700;"><?php echo count($notifications); ?></span></h3>
                <button id="modal-notifikasi-close" style="background:none; border:none; cursor:pointer; font-size:20px; color:#94a3b8; line-height:1; padding:4px 8px;">&times;</button>
            </div>
            <!-- Modal Body — daftar notifikasi -->
            <div style="overflow-y:auto; padding:16px 22px; flex:1;">
                <!-- Notifikasi kepatuhan/umum -->
                <?php if (!empty($statusNotifications)): ?>
                <p style="font-size:11px; font-weight:700; color:#94a3b8; text-transform:uppercase; letter-spacing:0.5px; margin:0 0 10px;">Peringatan & Status</p>
                <ul class="dbh-notif-list" style="margin-bottom:18px;">
                    <?php foreach ($statusNotifications as $notif): ?>
                    <li class="dbh-notif-item <?php echo htmlspecialchars($notif['type'], ENT_QUOTES, 'UTF-8'); ?>">
                        <span class="dbh-notif-dot"></span>
                        <div class="dbh-notif-body">
                            <p><?php echo $notif['text']; ?></p>
                            <span><?php echo htmlspecialchars($notif['sub'], ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <span class="dbh-notif-icon"><?php echo $notif['icon']; ?></span>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>

                <!-- Daftar permintaan data belum selesai (hanya admin & tu) -->
                <?php if ($canNotifPermintaanData && !empty($notifDetailList)): ?>
                <p style="font-size:11px; font-weight:700; color:#94a3b8; text-transform:uppercase; letter-spacing:0.5px; margin:0 0 10px;">Tindak Lanjut Permintaan Data</p>
                <div style="display:flex; flex-direction:column; gap:8px;">
                    <?php foreach ($notifDetailList as $nd): ?>
                    <div style="background:#fef2f2; border-radius:8px; padding:10px 14px; font-size:13px;">
                        <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap;">
                            <div>
                                <span style="font-weight:700; color:#1e293b;"><?php echo htmlspecialchars($nd['nama_lengkap'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php if (!empty($nd['instansi'])): ?>
                                <span style="color:#64748b; font-size:12px;"> — <?php echo htmlspecialchars($nd['instansi'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($nd['status_permintaan'])): ?>
                            <span style="background:#fee2e2; color:#dc2626; padding:2px 8px; border-radius:9999px; font-size:11px; font-weight:700; white-space:nowrap;"><?php echo htmlspecialchars($nd['status_permintaan'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($nd['nomor_tiket'])): ?>
                        <div style="margin-top:4px; font-size:11px; color:#94a3b8;">Tiket: <?php echo htmlspecialchars($nd['nomor_tiket'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <?php if (!empty($publicationNotifications)): ?>
                <p style="font-size:11px; font-weight:700; color:#94a3b8; text-transform:uppercase; letter-spacing:0.5px; margin:18px 0 10px;">Publikasi</p>
                <ul class="dbh-notif-list" style="margin-bottom:18px;">
                    <?php foreach ($publicationNotifications as $notif): ?>
                    <li class="dbh-notif-item <?php echo htmlspecialchars($notif['type'], ENT_QUOTES, 'UTF-8'); ?>">
                        <span class="dbh-notif-dot"></span>
                        <div class="dbh-notif-body">
                            <p><?php echo $notif['text']; ?></p>
                            <span><?php echo htmlspecialchars($notif['sub'], ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <span class="dbh-notif-icon"><?php echo $notif['icon']; ?></span>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>

                <?php if (!empty($activityNotifications)): ?>
                <p style="font-size:11px; font-weight:700; color:#94a3b8; text-transform:uppercase; letter-spacing:0.5px; margin:18px 0 10px;">Log Aktivitas</p>
                <ul class="dbh-notif-list" style="margin-bottom:18px;">
                    <?php foreach ($activityNotifications as $notif): ?>
                    <li class="dbh-notif-item <?php echo htmlspecialchars($notif['type'], ENT_QUOTES, 'UTF-8'); ?>">
                        <span class="dbh-notif-dot"></span>
                        <div class="dbh-notif-body">
                            <p><?php echo $notif['text']; ?></p>
                            <span><?php echo $notif['sub']; ?></span>
                        </div>
                        <span class="dbh-notif-icon"><?php echo $notif['icon']; ?></span>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>

                <?php if (empty($notifications) && (empty($notifDetailList) || !$canNotifPermintaanData)): ?>
                <div style="text-align:center; padding:32px; color:#94a3b8; font-size:13px;">✅ Tidak ada notifikasi saat ini</div>
                <?php endif; ?>
            </div>
            <!-- Modal Footer -->
            <div style="padding:14px 22px; border-top:1px solid #f1f5f9; display:flex; justify-content:flex-end; gap:8px;">
                <?php if ($canNotifPermintaanData): ?>
                <a href="<?php echo BASE_PATH; ?>/dashboard/permintaan-data" class="btn btn-primary" style="font-size:13px; padding:8px 16px; text-decoration:none;">Kelola Permintaan Data</a>
                <?php endif; ?>
                <button id="modal-notifikasi-close2" class="btn" style="font-size:13px; padding:8px 16px;">Tutup</button>
            </div>
        </div>
    </div>

    <?php if ($canViewSchedule): ?>
    <!-- ==========================================
         JADWAL & KEPATUHAN DATA
         ========================================== -->
    <div class="dbh-sched-card">
        <div class="dbh-sched-header">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
            <div>
                <h3>Jadwal &amp; Kepatuhan Data</h3>
                <p>Pantau kegiatan rutin dan kepatuhan penambahan data</p>
            </div>
        </div>

        <div class="table-scroll-wrap">
            <table class="dbh-sched-table">
                <thead>
                    <tr>
                        <th>Kegiatan</th>
                        <th>Jadwal</th>
                        <th>Jam</th>
                        <th>Dilakukan Pada</th>
                        <th style="color:#ef4444;">Status Kepatuhan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (in_array($role, ['admin', 'forecaster'], true)): ?>
                    <!-- 1. Potensi Hujan Harian -->
                    <tr class="dbh-sched-row" onclick="window.location='<?php echo BASE_PATH; ?>/dashboard/potensi-hujan-harian';">
                        <td>
                            <div style="display:flex;align-items:center;gap:10px;">
                                <span style="color:#3b82f6; display:inline-flex;">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:20px;height:20px;"><path d="M4 14.899A7 7 0 1 1 15.71 8h1.79a4.5 4.5 0 0 1 2.5 8.242"/><path d="M16 14v6"/><path d="M8 14v6"/><path d="M12 16v6"/></svg>
                                </span>
                                <div>
                                    <a href="<?php echo BASE_PATH; ?>/dashboard/potensi-hujan-harian" class="dbh-sched-link" onclick="event.stopPropagation();">
                                        <span class="dbh-sched-name"><?php echo htmlspecialchars('Potensi Hujan Harian', ENT_QUOTES, 'UTF-8'); ?></span>
                                        <svg class="dbh-sched-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                                    </a>
                                    <div class="dbh-sched-desc">Penambahan data potensi hujan harian</div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span style="display:inline-flex; align-items:center; gap:4px; font-size:12.5px;">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;color:#64748b;"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>
                                <?php echo htmlspecialchars('Setiap Hari', ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </td>
                        <td>
                            <span style="display:inline-flex; align-items:center; gap:4px; font-size:12.5px;">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;color:#64748b;"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                <?php echo htmlspecialchars('08.00 WIB', ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </td>
                        <td style="font-size:12px;color:#64748b;"><?php echo htmlspecialchars($lastPotensiHujan, ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo schedBadge($potensiHujanCount); ?></td>
                    </tr>

                    <!-- 2. Peringatan Dini Cuaca 3 Hari -->
                    <tr class="dbh-sched-row" onclick="window.location='<?php echo BASE_PATH; ?>/dashboard/peringatan-dini-cuaca-3-hari';">
                        <td>
                            <div style="display:flex;align-items:center;gap:10px;">
                                <span style="color:#f59e0b; display:inline-flex;">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:20px;height:20px;"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" x2="12" y1="9" y2="13"/><line x1="12" x2="12.01" y1="17" y2="17"/></svg>
                                </span>
                                <div>
                                    <a href="<?php echo BASE_PATH; ?>/dashboard/peringatan-dini-cuaca-3-hari" class="dbh-sched-link" onclick="event.stopPropagation();">
                                        <span class="dbh-sched-name"><?php echo htmlspecialchars('Peringatan Dini Cuaca 3 Hari', ENT_QUOTES, 'UTF-8'); ?></span>
                                        <svg class="dbh-sched-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                                    </a>
                                    <div class="dbh-sched-desc">Penambahan data peringatan dini cuaca 3 hari</div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span style="display:inline-flex; align-items:center; gap:4px; font-size:12.5px;">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;color:#64748b;"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>
                                <?php echo htmlspecialchars('Setiap Hari', ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </td>
                        <td>
                            <span style="display:inline-flex; align-items:center; gap:4px; font-size:12.5px;">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;color:#64748b;"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                <?php echo htmlspecialchars('08.00 WIB', ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </td>
                        <td style="font-size:12px;color:#64748b;"><?php echo htmlspecialchars($lastPdc3, ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo schedBadge($pdc3Count); ?></td>
                    </tr>

                    <!-- 3. Prakicu Perairan -->
                    <tr class="dbh-sched-row" onclick="window.location='<?php echo BASE_PATH; ?>/dashboard/prakicu-perairan';">
                        <td>
                            <div style="display:flex;align-items:center;gap:10px;">
                                <span style="color:#0284c7; display:inline-flex;">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:20px;height:20px;"><path d="M2 12c.6.5 1.2.8 2.5.8 2.5 0 2.5-2 5-2 2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.2 0 1.9.3 2.5.8"/><path d="M2 6c.6.5 1.2.8 2.5.8 2.5 0 2.5-2 5-2 2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.2 0 1.9.3 2.5.8"/><path d="M2 18c.6.5 1.2.8 2.5.8 2.5 0 2.5-2 5-2 2.6 0 2.4 2 5 2 2.5 0 2.5-2 5-2 1.2 0 1.9.3 2.5.8"/></svg>
                                </span>
                                <div>
                                    <a href="<?php echo BASE_PATH; ?>/dashboard/prakicu-perairan" class="dbh-sched-link" onclick="event.stopPropagation();">
                                        <span class="dbh-sched-name"><?php echo htmlspecialchars('Prakicu Perairan', ENT_QUOTES, 'UTF-8'); ?></span>
                                        <svg class="dbh-sched-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                                    </a>
                                    <div class="dbh-sched-desc">Penambahan data prakicu perairan</div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span style="display:inline-flex; align-items:center; gap:4px; font-size:12.5px;">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;color:#64748b;"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>
                                <?php echo htmlspecialchars('Setiap Hari', ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </td>
                        <td>
                            <span style="display:inline-flex; align-items:center; gap:4px; font-size:12.5px;">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;color:#64748b;"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                <?php echo htmlspecialchars('14.00 WIB', ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </td>
                        <td style="font-size:12px;color:#64748b;"><?php echo htmlspecialchars($lastPerairan, ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo schedBadge($perairanCount); ?></td>
                    </tr>

                    <!-- 4. Prakicu Pelabuhan -->
                    <tr class="dbh-sched-row" onclick="window.location='<?php echo BASE_PATH; ?>/dashboard/prakicu-pelabuhan';">
                        <td>
                            <div style="display:flex;align-items:center;gap:10px;">
                                <span style="color:#0ea5e9; display:inline-flex;">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:20px;height:20px;"><circle cx="12" cy="5" r="3"/><line x1="12" x2="12" y1="8" y2="21"/><path d="M5 12H2a10 10 0 0 0 20 0h-3"/></svg>
                                </span>
                                <div>
                                    <a href="<?php echo BASE_PATH; ?>/dashboard/prakicu-pelabuhan" class="dbh-sched-link" onclick="event.stopPropagation();">
                                        <span class="dbh-sched-name"><?php echo htmlspecialchars('Prakicu Pelabuhan', ENT_QUOTES, 'UTF-8'); ?></span>
                                        <svg class="dbh-sched-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                                    </a>
                                    <div class="dbh-sched-desc">Penambahan data prakicu pelabuhan</div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span style="display:inline-flex; align-items:center; gap:4px; font-size:12.5px;">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;color:#64748b;"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>
                                <?php echo htmlspecialchars('Setiap Hari', ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </td>
                        <td>
                            <span style="display:inline-flex; align-items:center; gap:4px; font-size:12.5px;">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;color:#64748b;"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                <?php echo htmlspecialchars('14.00 WIB', ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </td>
                        <td style="font-size:12px;color:#64748b;"><?php echo htmlspecialchars($lastPelabuhan, ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo schedBadge($pelabuhanCount); ?></td>
                    </tr>

                    <!-- 5. Prakicu Mingguan -->
                    <tr class="dbh-sched-row" onclick="window.location='<?php echo BASE_PATH; ?>/dashboard/prakicu-mingguan';">
                        <td>
                            <div style="display:flex;align-items:center;gap:10px;">
                                <span style="color:#6366f1; display:inline-flex;">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:20px;height:20px;"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>
                                </span>
                                <div>
                                    <a href="<?php echo BASE_PATH; ?>/dashboard/prakicu-mingguan" class="dbh-sched-link" onclick="event.stopPropagation();">
                                        <span class="dbh-sched-name"><?php echo htmlspecialchars('Prakicu Mingguan', ENT_QUOTES, 'UTF-8'); ?></span>
                                        <svg class="dbh-sched-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                                    </a>
                                    <div class="dbh-sched-desc">Penambahan data prakicu mingguan</div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span style="display:inline-flex; align-items:center; gap:4px; font-size:12.5px;">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;color:#64748b;"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>
                                <?php echo htmlspecialchars('Senin', ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </td>
                        <td>
                            <span style="display:inline-flex; align-items:center; gap:4px; font-size:12.5px;">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;color:#64748b;"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                <?php echo htmlspecialchars('13.00 WIB', ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </td>
                        <td style="font-size:12px;color:#64748b;"><?php echo htmlspecialchars($lastMingguan, ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo schedBadge($mingguanCount); ?></td>
                    </tr>

                    <!-- 6. Ikhtisar Cuaca -->
                    <tr class="dbh-sched-row" onclick="window.location='<?php echo BASE_PATH; ?>/dashboard/ikhtisar-cuaca';">
                        <td>
                            <div style="display:flex;align-items:center;gap:10px;">
                                <span style="color:#059669; display:inline-flex;">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:20px;height:20px;"><path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><polyline points="14 2 14 8 20 8"/><line x1="16" x2="8" y1="13" y2="13"/><line x1="16" x2="8" y1="17" y2="17"/></svg>
                                </span>
                                <div>
                                    <a href="<?php echo BASE_PATH; ?>/dashboard/ikhtisar-cuaca" class="dbh-sched-link" onclick="event.stopPropagation();">
                                        <span class="dbh-sched-name"><?php echo htmlspecialchars('Ikhtisar Cuaca', ENT_QUOTES, 'UTF-8'); ?></span>
                                        <svg class="dbh-sched-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                                    </a>
                                    <div class="dbh-sched-desc">Penambahan data ikhtisar cuaca</div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span style="display:inline-flex; align-items:center; gap:4px; font-size:12.5px;">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;color:#64748b;"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>
                                <?php echo htmlspecialchars('Setiap Hari', ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </td>
                        <td>
                            <span style="display:inline-flex; align-items:center; gap:4px; font-size:12.5px;">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;color:#64748b;"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                <?php echo htmlspecialchars('07.00 WIB', ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </td>
                        <td style="font-size:12px;color:#64748b;"><?php echo htmlspecialchars($lastIkhtisar, ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo schedBadge($ikhtisarCount); ?></td>
                    </tr>

                    <!-- 7. Hotspot Pagi -->
                    <tr class="dbh-sched-row" onclick="window.location='<?php echo BASE_PATH; ?>/dashboard/hotspot';">
                        <td>
                            <div style="display:flex;align-items:center;gap:10px;">
                                <span style="color:#ef4444; display:inline-flex;">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:20px;height:20px;"><path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z"/></svg>
                                </span>
                                <div>
                                    <a href="<?php echo BASE_PATH; ?>/dashboard/hotspot" class="dbh-sched-link" onclick="event.stopPropagation();">
                                        <span class="dbh-sched-name"><?php echo htmlspecialchars('Hotspot Pagi', ENT_QUOTES, 'UTF-8'); ?></span>
                                        <svg class="dbh-sched-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                                    </a>
                                    <div class="dbh-sched-desc">Penambahan data hotspot pagi</div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span style="display:inline-flex; align-items:center; gap:4px; font-size:12.5px;">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;color:#64748b;"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>
                                <?php echo htmlspecialchars('Setiap Hari', ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </td>
                        <td>
                            <span style="display:inline-flex; align-items:center; gap:4px; font-size:12.5px;">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;color:#64748b;"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                <?php echo htmlspecialchars('05.00 WIB', ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </td>
                        <td style="font-size:12px;color:#64748b;"><?php echo htmlspecialchars($lastHotspot, ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo schedBadge($hotspotPagiCount); ?></td>
                    </tr>

                    <!-- 8. Hotspot Sore -->
                    <tr class="dbh-sched-row" onclick="window.location='<?php echo BASE_PATH; ?>/dashboard/hotspot';">
                        <td>
                            <div style="display:flex;align-items:center;gap:10px;">
                                <span style="color:#f97316; display:inline-flex;">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:20px;height:20px;"><path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z"/></svg>
                                </span>
                                <div>
                                    <a href="<?php echo BASE_PATH; ?>/dashboard/hotspot" class="dbh-sched-link" onclick="event.stopPropagation();">
                                        <span class="dbh-sched-name"><?php echo htmlspecialchars('Hotspot Sore', ENT_QUOTES, 'UTF-8'); ?></span>
                                        <svg class="dbh-sched-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                                    </a>
                                    <div class="dbh-sched-desc">Penambahan data hotspot sore</div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span style="display:inline-flex; align-items:center; gap:4px; font-size:12.5px;">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;color:#64748b;"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>
                                <?php echo htmlspecialchars('Setiap Hari', ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </td>
                        <td>
                            <span style="display:inline-flex; align-items:center; gap:4px; font-size:12.5px;">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;color:#64748b;"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                <?php echo htmlspecialchars('17.00 WIB', ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </td>
                        <td style="font-size:12px;color:#64748b;"><?php echo htmlspecialchars($lastHotspot, ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo schedBadge($hotspotSoreCount); ?></td>
                    </tr>
                    <?php endif; ?>

                    <?php if (in_array($role, ['admin', 'publikasi'], true)): ?>
                    <!-- 9. Buletin Bulanan -->
                    <tr class="dbh-sched-row" onclick="window.location='<?php echo BASE_PATH; ?>/dashboard/buletin';">
                        <td>
                            <div style="display:flex;align-items:center;gap:10px;">
                                <span style="color:#8b5cf6; display:inline-flex;">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:20px;height:20px;"><path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1 0-5H20"/><path d="M6 6h10"/><path d="M6 10h10"/></svg>
                                </span>
                                <div>
                                    <a href="<?php echo BASE_PATH; ?>/dashboard/buletin" class="dbh-sched-link" onclick="event.stopPropagation();">
                                        <span class="dbh-sched-name"><?php echo htmlspecialchars('Buletin Bulanan', ENT_QUOTES, 'UTF-8'); ?></span>
                                        <svg class="dbh-sched-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                                    </a>
                                    <div class="dbh-sched-desc">Penambahan publikasi buletin bulanan</div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span style="display:inline-flex; align-items:center; gap:4px; font-size:12.5px;">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;color:#64748b;"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>
                                <?php echo htmlspecialchars('Setiap Bulan (Tgl 5)', ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </td>
                        <td>
                            <span style="display:inline-flex; align-items:center; gap:4px; font-size:12.5px;">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:13px;height:13px;color:#64748b;"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                <?php echo htmlspecialchars('08.00 WIB', ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </td>
                        <td style="font-size:12px;color:#64748b;"><?php echo htmlspecialchars($lastBuletin, ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo schedBadge($buletinCount); ?></td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div><!-- /.dbh-sched-card -->
    <?php endif; ?>

    <?php if (in_array($role, ['admin', 'tu'], true)): ?>
    <section class="dbh-request-queue">
        <div class="dbh-request-queue-header">
            <div class="dbh-request-queue-title">
                <span class="dbh-request-queue-title-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M8 3h8l4 4v14H4V3h4Z"/><path d="M8 3v5h8V3"/><path d="M8 13h8M8 17h5"/></svg>
                </span>
                <h3>Antrean Permintaan Data</h3>
                <p>Permintaan belum selesai, dari yang paling lama menunggu.</p>
            </div>
            <a class="dbh-request-queue-manage" href="<?php echo BASE_PATH; ?>/dashboard/permintaan-data">Kelola Permintaan</a>
        </div>

        <?php if ($requestQueue): ?>
            <?php
            $queueStart = $queueOffset + 1;
            $queueEnd = $queueOffset + count($requestQueue);
            $visibleQueuePages = [1];
            for ($pageNumber = max(2, $queuePage - 2); $pageNumber <= min($queueTotalPages - 1, $queuePage + 2); $pageNumber++) {
                $visibleQueuePages[] = $pageNumber;
            }
            if ($queueTotalPages > 1) {
                $visibleQueuePages[] = $queueTotalPages;
            }
            $visibleQueuePages = array_values(array_unique($visibleQueuePages));
            ?>
            <?php if ($statNotif > $queuePerPage): ?>
                <p class="dbh-request-queue-note">
                    Menampilkan <?php echo number_format($queueStart); ?>–<?php echo number_format($queueEnd); ?> dari <?php echo number_format($statNotif); ?> permintaan tertua.
                </p>
            <?php endif; ?>
            <div class="dbh-request-queue-list">
                <?php foreach ($requestQueue as $queueIndex => $request): ?>
                    <?php
                    $requestId = (int) ($request['id'] ?? 0);
                    $requestTicket = (string) ($request['nomor_tiket'] ?? '');
                    $requestDate = strtotime((string) ($request['created_at'] ?? ''));
                    $requestLink = BASE_PATH . '/dashboard/permintaan-data?open_id=' . $requestId . '#modal-edit-' . $requestId;
                    ?>
                    <a class="dbh-request-queue-item" href="<?php echo htmlspecialchars($requestLink, ENT_QUOTES, 'UTF-8'); ?>">
                        <span class="dbh-request-queue-index"><?php echo str_pad((string) ($queueOffset + $queueIndex + 1), 2, '0', STR_PAD_LEFT); ?></span>
                        <span class="dbh-request-queue-item-main">
                            <strong><?php echo htmlspecialchars((string) ($request['nama_lengkap'] ?? 'Pemohon'), ENT_QUOTES, 'UTF-8'); ?></strong>
                            <span>
                                <?php echo htmlspecialchars($requestTicket !== '' ? $requestTicket : 'Tiket #' . $requestId, ENT_QUOTES, 'UTF-8'); ?>
                                <?php if (!empty($request['instansi'])): ?>
                                    · <?php echo htmlspecialchars((string) $request['instansi'], ENT_QUOTES, 'UTF-8'); ?>
                                <?php endif; ?>
                            </span>
                        </span>
                        <span class="dbh-request-queue-item-meta">
                            <span class="dbh-request-queue-status"><?php echo htmlspecialchars((string) ($request['status_permintaan'] ?? 'Diterima'), ENT_QUOTES, 'UTF-8'); ?></span>
                            <time datetime="<?php echo $requestDate ? htmlspecialchars(date('c', $requestDate), ENT_QUOTES, 'UTF-8') : ''; ?>">
                                <?php echo $requestDate ? htmlspecialchars(date('d M Y · H:i', $requestDate) . ' WIB', ENT_QUOTES, 'UTF-8') : '-'; ?>
                            </time>
                        </span>
                        <span class="dbh-request-queue-action">Respons status <span aria-hidden="true">&rarr;</span></span>
                    </a>
                <?php endforeach; ?>
            </div>
            <?php if ($queueTotalPages > 1): ?>
                <nav class="dbh-request-queue-pagination" aria-label="Halaman antrean permintaan data">
                    <?php if ($queuePage > 1): ?>
                        <a class="dbh-request-queue-page-control" href="<?php echo BASE_PATH; ?>/dashboard?page=<?php echo $queuePage - 1; ?>" aria-label="Halaman sebelumnya">&larr; Sebelumnya</a>
                    <?php endif; ?>
                    <div class="dbh-request-queue-page-numbers">
                        <?php $previousQueuePage = 0; ?>
                        <?php foreach ($visibleQueuePages as $pageNumber): ?>
                            <?php if ($previousQueuePage > 0 && $pageNumber > $previousQueuePage + 1): ?>
                                <span class="dbh-request-queue-page-ellipsis" aria-hidden="true">&hellip;</span>
                            <?php endif; ?>
                            <a class="dbh-request-queue-page-number<?php echo $pageNumber === $queuePage ? ' is-active' : ''; ?>"
                               href="<?php echo BASE_PATH; ?>/dashboard?page=<?php echo $pageNumber; ?>"
                               <?php echo $pageNumber === $queuePage ? 'aria-current="page"' : ''; ?>>
                                <?php echo $pageNumber; ?>
                            </a>
                            <?php $previousQueuePage = $pageNumber; ?>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($queuePage < $queueTotalPages): ?>
                        <a class="dbh-request-queue-page-control" href="<?php echo BASE_PATH; ?>/dashboard?page=<?php echo $queuePage + 1; ?>" aria-label="Halaman berikutnya">Berikutnya &rarr;</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php else: ?>
            <div class="dbh-request-queue-empty">Tidak ada permintaan data yang menunggu tindak lanjut.</div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <!-- ==========================================
         LOG AKTIVITAS SISTEM (Admin Only)
         Tidak di-render sama sekali untuk non-admin
         ========================================== -->
    <?php if ($isAdmin): ?>
    <div class="dbh-log-card" id="dbh-log-section">
        <div class="dbh-log-header">
            <div style="display:flex;align-items:center;gap:10px;">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:20px;height:20px;color:#1d4ed8;flex-shrink:0;"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                <div>
                    <h3>Log Aktivitas Sistem</h3>
                    <p>Aktivitas terbaru yang dilakukan oleh pengguna pada sistem</p>
                </div>
            </div>
        </div>

        <!-- Table body — di-load via AJAX -->
        <div id="dbh-log-container">
            <div class="dbh-log-loading">Memuat log aktivitas...</div>
        </div>

        <!-- Footer: info + pagination -->
        <div class="dbh-log-footer" id="dbh-log-footer" style="display:none;">
            <span class="dbh-log-info" id="dbh-log-info">-</span>
            <div class="dbh-log-pages" id="dbh-log-pages"></div>
        </div>
    </div>
    <?php endif; // isAdmin ?>

</section><!-- /.container -->

<!-- Chart.js CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.js" integrity="sha384-FcQlsUOd0TJjROrBxhJdUhXTUgNJQxTMcxZe6nHbaEfFL1zjQ+bq/uRoBQxb0KMo" crossorigin="anonymous"></script>

<script>
(function () {
    'use strict';

    const BASE_PATH = <?php echo json_encode(BASE_PATH); ?>;

    /* ----------------------------------------------------------
       MODAL NOTIFIKASI
       ---------------------------------------------------------- */
    function openNotifModal() {
        var modal = document.getElementById('modal-notifikasi');
        if (modal) {
            modal.style.display = 'flex';
            document.body.style.overflow = 'hidden';
        }
    }
    function closeNotifModal() {
        var modal = document.getElementById('modal-notifikasi');
        if (modal) {
            modal.style.display = 'none';
            document.body.style.overflow = '';
        }
    }

    var btnLihat1 = document.getElementById('dbh-notif-lihat-semua');
    var btnLihat2 = document.getElementById('dbh-notif-lihat-semua-2');
    var btnClose1 = document.getElementById('modal-notifikasi-close');
    var btnClose2 = document.getElementById('modal-notifikasi-close2');
    var backdrop  = document.getElementById('modal-notifikasi-backdrop');

    if (btnLihat1) btnLihat1.addEventListener('click', function(e){ e.preventDefault(); openNotifModal(); });
    if (btnLihat2) btnLihat2.addEventListener('click', function(e){ e.preventDefault(); openNotifModal(); });
    if (btnClose1) btnClose1.addEventListener('click', closeNotifModal);
    if (btnClose2) btnClose2.addEventListener('click', closeNotifModal);
    if (backdrop)  backdrop.addEventListener('click', closeNotifModal);
    document.addEventListener('keydown', function(e){ if (e.key === 'Escape') closeNotifModal(); });

    /* ----------------------------------------------------------
       CHART
       ---------------------------------------------------------- */
    let chartBerita   = null;
    let chartKegiatan = null;
    let currentRange  = '7days';

    const chartOptions = {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor: '#1e293b',
                titleFont: { size: 11 },
                bodyFont: { size: 12 },
                padding: 10,
            }
        },
        scales: {
            x: {
                grid: { display: false },
                ticks: { font: { size: 10 }, color: '#94a3b8' }
            },
            y: {
                beginAtZero: true,
                grid: { color: '#f1f5f9' },
                ticks: { font: { size: 10 }, color: '#94a3b8', stepSize: 1, precision: 0 }
            }
        }
    };

    function makeDataset(data, color) {
        return {
            data,
            borderColor: color,
            backgroundColor: color + '22',
            borderWidth: 2,
            pointRadius: 3,
            pointHoverRadius: 5,
            fill: true,
            tension: 0.35,
        };
    }

    function initCharts(labels, berita, kegiatan) {
        const canvasB = document.getElementById('chartBerita');
        const canvasK = document.getElementById('chartKegiatan');

        if (canvasB) {
            if (chartBerita) chartBerita.destroy();
            chartBerita = new Chart(canvasB, {
                type: 'line',
                data: { labels, datasets: [makeDataset(berita, '#2563eb')] },
                options: chartOptions
            });
        }

        if (canvasK) {
            if (chartKegiatan) chartKegiatan.destroy();
            chartKegiatan = new Chart(canvasK, {
                type: 'line',
                data: { labels, datasets: [makeDataset(kegiatan, '#16a34a')] },
                options: chartOptions
            });
        }
    }

    function loadChart(range) {
        const canvasB = document.getElementById('chartBerita');
        const canvasK = document.getElementById('chartKegiatan');
        if (!canvasB && !canvasK) return;

        const allowed = ['today', '7days', '1month', '3months', '1year'];
        if (!allowed.includes(range)) range = '7days';

        fetch(BASE_PATH + '/api/dashboard-chart?range=' + encodeURIComponent(range), {
            credentials: 'same-origin'
        })
        .then(function (r) {
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r.json();
        })
        .then(function (data) {
            initCharts(data.labels || [], data.berita || [], data.kegiatan || []);
        })
        .catch(function (e) {
            console.error('Chart load error:', e);
        });
    }

    // Filter buttons
    document.querySelectorAll('.dbh-filter-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.querySelectorAll('.dbh-filter-btn').forEach(function (b) { b.classList.remove('active'); });
            btn.classList.add('active');
            currentRange = btn.dataset.range;
            loadChart(currentRange);
        });
    });

    loadChart(currentRange);

    /* ----------------------------------------------------------
       LOG AKTIVITAS (Admin Only)
       ---------------------------------------------------------- */
    <?php if ($isAdmin): ?>
    let dbhLogCurrentPage = 1;
    let dbhLogTotalPages  = 1;
    let dbhLogTotal       = 0;
    const dbhPerPage      = 10;

    function dbhLogRoleBadge(role) {
        const classes = { admin: 'admin', tu: 'tu', publikasi: 'publikasi', forecaster: 'forecaster' };
        const cls = classes[role] || 'tu';
        return '<span class="dbh-role-badge ' + cls + '">' + role + '</span>';
    }

    function dbhLogFormatWaktu(waktuStr) {
        if (!waktuStr) return '-';
        const d = new Date(waktuStr.replace(' ', 'T'));
        if (isNaN(d)) return waktuStr;
        const pad = n => String(n).padStart(2, '0');
        return (
            pad(d.getDate()) + ' ' +
            ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'][d.getMonth()] +
            ' ' + d.getFullYear() + ' ' +
            pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds())
        );
    }

    window.dbhLogLoad = function (page) {
        const container = document.getElementById('dbh-log-container');
        const footer    = document.getElementById('dbh-log-footer');
        if (!container) return;

        page = Math.max(1, parseInt(page, 10) || 1);

        container.innerHTML = '<div class="dbh-log-loading">Memuat...</div>';
        if (footer) footer.style.display = 'none';

        fetch(BASE_PATH + '/api/dashboard-log?page=' + encodeURIComponent(page), {
            credentials: 'same-origin'
        })
        .then(function (r) {
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r.json();
        })
        .then(function (data) {
            dbhLogCurrentPage = data.page       || 1;
            dbhLogTotalPages  = data.totalPages || 1;
            dbhLogTotal       = data.total      || 0;

            let html = '<table class="dbh-log-table"><thead><tr>'
                + '<th>Waktu</th><th>Pengguna</th><th>Role</th><th>Aktivitas</th><th>Modul / Menu</th><th>Keterangan</th>'
                + '</tr></thead><tbody>';

            function escapeHtml(str) {
                if (typeof str !== 'string') return str || '';
                return str.replace(/&/g, '&amp;')
                          .replace(/</g, '&lt;')
                          .replace(/>/g, '&gt;')
                          .replace(/"/g, '&quot;')
                          .replace(/'/g, '&#039;');
            }

            if (!data.rows || data.rows.length === 0) {
                html += '<tr><td colspan="6" style="text-align:center;padding:32px;color:#94a3b8;">'
                      + '<div style="font-size:32px;margin-bottom:8px;">📋</div>'
                      + '<div style="font-weight:600;color:#64748b;margin-bottom:4px;">Belum ada log aktivitas</div>'
                      + '<div style="font-size:12px;">Log akan muncul setelah pengguna melakukan aktivitas di sistem</div>'
                      + '</td></tr>';
            } else {
                data.rows.forEach(function (row) {
                    html += '<tr>'
                        + '<td class="dbh-log-time">'    + dbhLogFormatWaktu(row.waktu) + '</td>'
                        + '<td><div class="dbh-log-user-name">' + row.nama + '</div><div class="dbh-log-user-email">' + row.username + '</div></td>'
                        + '<td>' + dbhLogRoleBadge(row.role) + '</td>'
                        + '<td>' + row.aktivitas + '</td>'
                        + '<td class="dbh-log-modul">' + row.modul + '</td>'
                        + '<td class="dbh-log-ket">'    + row.keterangan + '</td>'
                        + '</tr>';
                });
            }

            html += '</tbody></table>';
            container.innerHTML = html;

            if (footer) {
                const start = (dbhLogCurrentPage - 1) * dbhPerPage + 1;
                const end   = Math.min(dbhLogCurrentPage * dbhPerPage, dbhLogTotal);

                document.getElementById('dbh-log-info').textContent =
                    dbhLogTotal > 0
                        ? 'Menampilkan ' + start + ' sampai ' + end + ' dari ' + dbhLogTotal + ' aktivitas'
                        : 'Belum ada log aktivitas';

                const pagesEl = document.getElementById('dbh-log-pages');
                pagesEl.innerHTML = '';

                if (dbhLogTotalPages > 1) {
                    const prevBtn = document.createElement('button');
                    prevBtn.textContent = '‹';
                    prevBtn.disabled    = dbhLogCurrentPage <= 1;
                    prevBtn.onclick     = function () { dbhLogLoad(dbhLogCurrentPage - 1); };
                    pagesEl.appendChild(prevBtn);

                    const maxVisible = 5;
                    let startPage    = Math.max(1, dbhLogCurrentPage - Math.floor(maxVisible / 2));
                    let endPage      = Math.min(dbhLogTotalPages, startPage + maxVisible - 1);
                    if (endPage - startPage < maxVisible - 1) {
                        startPage = Math.max(1, endPage - maxVisible + 1);
                    }

                    for (let p = startPage; p <= endPage; p++) {
                        const btn = document.createElement('button');
                        btn.textContent = p;
                        if (p === dbhLogCurrentPage) btn.classList.add('active');
                        btn.onclick = (function (pg) { return function () { dbhLogLoad(pg); }; })(p);
                        pagesEl.appendChild(btn);
                    }

                    const nextBtn = document.createElement('button');
                    nextBtn.textContent = '›';
                    nextBtn.disabled    = dbhLogCurrentPage >= dbhLogTotalPages;
                    nextBtn.onclick     = function () { dbhLogLoad(dbhLogCurrentPage + 1); };
                    pagesEl.appendChild(nextBtn);
                }

                footer.style.display = dbhLogTotal > 0 ? 'flex' : 'none';
            }
        })
        .catch(function (e) {
            container.innerHTML = '<div style="text-align:center;padding:24px;color:#ef4444;">Gagal memuat log aktivitas. Silakan refresh halaman.</div>';
            console.error('Log load error:', e);
        });
    };

    dbhLogLoad(1);
    <?php endif; ?>

})();
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
