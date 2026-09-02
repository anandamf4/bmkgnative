<?php
$pageTitle = "Contact Us - Website Informasi BMKG";
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/contact-helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

ensureContactUsTable($koneksi);
$typeDefs = getContactTypeDefinitions();
$contacts = fetchAllContacts($koneksi);

include __DIR__ . '/../../includes/header.php';
?>

<section class="cu-page">
    <div class="cu-page-head">
        <div class="cu-page-icon" aria-hidden="true">
            <svg viewBox="0 0 64 64" fill="none">
                <path d="M12 24c0-8.837 7.163-16 16-16h8c8.837 0 16 7.163 16 16v16c0 8.837-7.163 16-16 16h-8c-8.837 0-16-7.163-16-16V24z" stroke="#1f4f82" stroke-width="2.2"/>
                <path d="M24 28h16M24 36h10" stroke="#2563eb" stroke-width="2.2" stroke-linecap="round"/>
                <path d="M32 8v8M20 16l4 4M44 16l-4 4" stroke="#1f3f67" stroke-width="2" stroke-linecap="round"/>
            </svg>
        </div>
        <div class="cu-page-title-wrap">
            <span class="cu-page-line"></span>
            <h2 class="cu-page-title">Hubungi Kami</h2>
            <span class="cu-page-line"></span>
        </div>
        <p class="cu-page-subtitle">Silakan hubungi kami melalui saluran informasi resmi di bawah ini</p>
    </div>
</section>

<section class="card">
    <?php if (count($contacts) === 0): ?>
        <div class="cu-empty-state">
            <p>Informasi kontak belum tersedia.</p>
        </div>
    <?php else: ?>
        <div class="cu-contact-grid" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 20px; margin-top: 20px;">
            <?php foreach ($contacts as $contact): ?>
                <?php
                $tipe = (string) ($contact["tipe"] ?? "");
                $def = $typeDefs[$tipe] ?? null;
                if (!is_array($def)) {
                    continue;
                }
                $label = getContactDisplayLabel($tipe, (string) ($contact["label_kustom"] ?? ""));
                $nilai = (string) ($contact["nilai"] ?? "");
                $href = buildContactLink($tipe, $nilai);
                if ($nilai === "") {
                    continue; // Sembunyikan kontak yang belum diisi
                }
                ?>
                <a href="<?php echo htmlspecialchars($href, ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer" class="cu-contact-box cu-contact-<?php echo htmlspecialchars($tipe, ENT_QUOTES, "UTF-8"); ?>" style="text-decoration: none; color: inherit; display: block; transition: transform 0.2s ease, box-shadow 0.2s ease; cursor: pointer;">
                    <div class="cu-contact-box-head">
                        <span class="cu-contact-icon" style="background:<?php echo htmlspecialchars((string) ($def["fab_color"] ?? "#64748b"), ENT_QUOTES, "UTF-8"); ?>; display: inline-flex; align-items: center; justify-content: center; width: 44px; height: 44px; border-radius: 50%; color: white;">
                            <?php include __DIR__ . "/../../includes/contact-icon-snippet.php"; ?>
                        </span>
                        <div style="margin-left: 12px;">
                            <h4 style="margin: 0; font-size: 1.1rem; font-weight: 600; color: #333;"><?php echo htmlspecialchars($label, ENT_QUOTES, "UTF-8"); ?></h4>
                            <span class="cu-contact-preview" style="color: #2563eb; font-size: 0.9rem; font-weight: 500;"><?php echo htmlspecialchars($nilai, ENT_QUOTES, "UTF-8"); ?></span>
                        </div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
