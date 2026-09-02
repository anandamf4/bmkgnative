<?php
$pageTitle = "Daftar Pegawai - Website Informasi BMKG";
require_once __DIR__ . '/../../config/koneksi.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function ensurePegawaiTable(mysqli $koneksi): void
{
    $koneksi->query(
        "CREATE TABLE IF NOT EXISTS pegawai (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            foto VARCHAR(255) NOT NULL,
            nama VARCHAR(150) NOT NULL,
            divisi ENUM('Kasmet','TU','Forecast','Observasi','Teknisi','PPNPN') NOT NULL,
            jabatan ENUM('none','katim','kasubbag','koordinator') NOT NULL DEFAULT 'none',
            status ENUM('Pegawai Aktif','Pensiun','Alumni') NOT NULL DEFAULT 'Pegawai Aktif',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $koneksi->query("ALTER TABLE pegawai MODIFY COLUMN divisi ENUM('Kasmet','TU','Forecast','Observasi','Teknisi','PPNPN') NOT NULL");
    $koneksi->query("ALTER TABLE pegawai MODIFY COLUMN jabatan ENUM('none','katim','kasubbag','koordinator') NOT NULL DEFAULT 'none'");
}

function fetchPegawai(mysqli $koneksi): array
{
    $rows = [];
    $result = $koneksi->query("SELECT * FROM pegawai ORDER BY id DESC");
    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
        $result->free();
    }
    return $rows;
}

function roleLabel(string $jabatan): string
{
    return match ($jabatan) {
        "katim" => "Katim",
        "kasubbag" => "Kasubbag",
        "koordinator" => "Koordinator",
        default => "",
    };
}

ensurePegawaiTable($koneksi);
$rows = fetchPegawai($koneksi);

// Group by divisi and sort (Kasmet first; leaders first in each group)
$divisiOrder = ["Kasmet", "TU", "Forecast", "Observasi", "Teknisi", "PPNPN"];
$grouped = ["Kasmet" => [], "TU" => [], "Forecast" => [], "Observasi" => [], "Teknisi" => [], "PPNPN" => []];
foreach ($rows as $r) {
    $d = (string) ($r["divisi"] ?? "");
    if (isset($grouped[$d])) $grouped[$d][] = $r;
}
foreach ($grouped as $d => &$list) {
    usort($list, function ($a, $b) use ($d) {
        $ja = (string) ($a["jabatan"] ?? "none");
        $jb = (string) ($b["jabatan"] ?? "none");
        $pa = 1;
        $pb = 1;
        if ($d === "TU") {
            $pa = $ja === "kasubbag" ? 0 : 1;
            $pb = $jb === "kasubbag" ? 0 : 1;
        } elseif (in_array($d, ["Forecast", "Observasi"], true)) {
            $pa = $ja === "katim" ? 0 : 1;
            $pb = $jb === "katim" ? 0 : 1;
        } elseif ($d === "PPNPN") {
            $pa = $ja === "koordinator" ? 0 : 1;
            $pb = $jb === "koordinator" ? 0 : 1;
        }
        if ($pa !== $pb) return $pa <=> $pb;
        return ((int) ($b["id"] ?? 0)) <=> ((int) ($a["id"] ?? 0));
    });
}
unset($list);

include __DIR__ . '/../../includes/header.php';
?>

<style>
/* Centering Grid */
.pegawai-grid-custom {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 24px;
    margin-top: 16px;
    margin-bottom: 24px;
    width: 100%;
}

/* Custom Card Layout */
.pegawai-card-custom {
    width: 200px;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 24px 16px;
    display: flex;
    flex-direction: column;
    align-items: center;
    position: relative;
    transition: transform 0.2s ease, box-shadow 0.2s ease;
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
    border-bottom: 3px solid #e2e8f0;
}
.pegawai-card-custom:hover {
    transform: translateY(-4px);
    box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.08), 0 4px 6px -2px rgba(0, 0, 0, 0.04);
}

/* Kasmet Card is larger */
.pegawai-card-custom.kasmet-card {
    width: 240px;
    padding: 32px 20px;
    border-bottom: 3px solid #2563eb;
}
.pegawai-card-custom.kasmet-card .pegawai-photo-custom {
    width: 120px;
    height: 120px;
}

/* Custom Photo Layout */
.pegawai-photo-custom {
    width: 95px;
    height: 95px;
    border-radius: 50%;
    overflow: hidden;
    margin-bottom: 14px;
    border: 3px solid #f1f5f9;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}
.pegawai-photo-custom img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

/* Custom Role Badge */
.pegawai-role-badge-custom {
    position: absolute;
    top: 10px;
    left: 10px;
    background-color: #2563eb;
    color: #ffffff;
    font-size: 0.68rem;
    font-weight: 700;
    padding: 3px 8px;
    border-radius: 6px;
    text-transform: uppercase;
    box-shadow: 0 1px 2px rgba(0,0,0,0.15);
    z-index: 10;
}

/* Custom Heading & Divider line */
.pegawai-card-custom h4 {
    margin: 8px 0 4px;
    font-size: 0.95rem;
    font-weight: 700;
    color: #0f172a;
    text-align: center;
}
.pegawai-card-custom.kasmet-card h4 {
    font-size: 1.1rem;
}
.pegawai-divider-line {
    width: 32px;
    height: 3px;
    background-color: #2563eb;
    border-radius: 2px;
    margin-top: 6px;
}

/* Trigger Button style to cover the card cleanly */
.pegawai-card-main-custom {
    display: flex;
    flex-direction: column;
    align-items: center;
    width: 100%;
    border: 0;
    background: transparent;
    cursor: pointer;
    padding: 0;
}

/* Header bar like in image */
.pegawai-section-header-custom {
    background-color: #f8fafc;
    border-radius: 8px;
    padding: 10px 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    margin-bottom: 20px;
    border: 1px solid #e2e8f0;
}
.pegawai-section-header-custom h3 {
    margin: 0;
    color: #1e293b;
    font-size: 1.05rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    border-bottom: none !important;
    padding-bottom: 0 !important;
}
.pegawai-section-header-custom h3::after {
    display: none !important;
}
.pegawai-header-icon-custom {
    background-color: #2563eb;
    color: #ffffff;
    border-radius: 50%;
    width: 24px;
    height: 24px;
    display: flex;
    align-items: center;
    justify-content: center;
}
</style>

<section class="pegawai-banner">
    <h2>DAFTAR PEGAWAI</h2>
    <p>Badan Meteorologi, Klimatologi dan Geofisika Sultan Thaha Jambi</p>
</section>

<?php foreach ($divisiOrder as $divisiName): ?>
    <section class="pegawai-section" style="margin-top: 30px;">
        <div class="pegawai-section-header-custom">
            <div class="pegawai-header-icon-custom">
                <svg viewBox="0 0 24 24" width="14" height="14" fill="currentColor">
                    <path d="M16 11c1.66 0 2.99-1.34 2.99-3S17.66 5 16 5s-3 1.34-3 3 1.34 3 3 3zm-8 0c1.66 0 2.99-1.34 2.99-3S9.66 5 8 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5c0-2.33-4.67-3.5-7-3.5zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z"/>
                </svg>
            </div>
            <h3><?php echo htmlspecialchars(strtoupper($divisiName), ENT_QUOTES, "UTF-8"); ?></h3>
        </div>

        <div class="pegawai-grid-custom">
            <?php if (count($grouped[$divisiName]) === 0): ?>
                <div class="card" style="width: 100%; text-align: center; padding: 24px;">
                    <p>Belum ada data untuk divisi <strong><?php echo htmlspecialchars($divisiName, ENT_QUOTES, "UTF-8"); ?></strong>.</p>
                </div>
            <?php else: ?>
                <?php foreach ($grouped[$divisiName] as $p): ?>
                    <?php
                        $pid = (int) ($p["id"] ?? 0);
                        $jab = (string) ($p["jabatan"] ?? "none");
                        $jabLbl = roleLabel($jab);
                        $foto = (string) ($p["foto"] ?? "");
                        if ($foto !== "" && strpos($foto, 'http') === false) {
                            $foto = BASE_PATH . "/" . ltrim($foto, '/');
                        }
                    ?>
                    <div class="pegawai-card-custom<?php echo $divisiName === 'Kasmet' ? ' kasmet-card' : ''; ?>">
                        <?php if ($jabLbl !== ""): ?>
                            <span class="pegawai-role-badge-custom"><?php echo htmlspecialchars($jabLbl, ENT_QUOTES, "UTF-8"); ?></span>
                        <?php endif; ?>

                        <button type="button" class="pegawai-card-main-custom" data-modal-open="#modal-pegawai-detail-<?php echo $pid; ?>">
                            <div class="pegawai-photo-custom">
                                <img src="<?php echo htmlspecialchars($foto, ENT_QUOTES, "UTF-8"); ?>" alt="<?php echo htmlspecialchars((string) $p["nama"], ENT_QUOTES, "UTF-8"); ?>">
                            </div>
                            <h4><?php echo htmlspecialchars((string) $p["nama"], ENT_QUOTES, "UTF-8"); ?></h4>
                            <div class="pegawai-divider-line"></div>
                        </button>
                    </div>

                    <div class="modal" id="modal-pegawai-detail-<?php echo $pid; ?>" aria-hidden="true">
                        <div class="modal-backdrop" data-modal-close></div>
                        <div class="modal-dialog" role="dialog" aria-modal="true" aria-label="Detail Pegawai">
                            <div class="modal-header">
                                <h3>Detail Pegawai</h3>
                                <button type="button" class="modal-close" data-modal-close aria-label="Tutup">&times;</button>
                            </div>
                            <div class="modal-body">
                                <div class="pegawai-detail">
                                    <img src="<?php echo htmlspecialchars($foto, ENT_QUOTES, "UTF-8"); ?>" alt="<?php echo htmlspecialchars((string) $p["nama"], ENT_QUOTES, "UTF-8"); ?>">
                                    <div>
                                        <h4><?php echo htmlspecialchars((string) $p["nama"], ENT_QUOTES, "UTF-8"); ?></h4>
                                        <p><strong>Divisi:</strong> <?php echo htmlspecialchars((string) $p["divisi"], ENT_QUOTES, "UTF-8"); ?></p>
                                        <?php if ($jabLbl !== ""): ?>
                                            <p><strong>Jabatan:</strong> <?php echo htmlspecialchars($jabLbl, ENT_QUOTES, "UTF-8"); ?></p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>
<?php endforeach; ?>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
