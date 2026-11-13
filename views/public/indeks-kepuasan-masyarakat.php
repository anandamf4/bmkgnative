<?php
$pageTitle = "Indeks Kepuasan Masyarakat - Website Informasi BMKG";
require_once __DIR__ . '/../../config/koneksi.php';
require_once __DIR__ . '/../../includes/ikm.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

ensureIkmLinkTable($koneksi);
$ikmLinks = getIkmLinks($koneksi);

include __DIR__ . '/../../includes/header.php';
?>

<section class="ikm-wrapper">
    <div class="ikm-header">
        <h2>Survei Kepuasan Masyarakat</h2>
        <p>Silakan pilih dan isi survei untuk membantu kami meningkatkan kualitas layanan.</p>
    </div>

    <div class="ikm-survey-list">
        <?php foreach ($ikmLinks as $link): ?>
            <article class="ikm-showcase">
                <div class="ikm-brand-line">
                    <img src="<?php echo BASE_PATH; ?>/assets/Logo_BMKG_(2010).png" alt="Logo BMKG">
                    <span>BADAN METEOROLOGI, KLIMATOLOGI DAN GEOFISIKA</span>
                </div>
                <div class="ikm-content">
                    <div class="ikm-copy">
                        <h3><?php echo htmlspecialchars((string) $link["judul"], ENT_QUOTES, "UTF-8"); ?></h3>
                        <p>Silakan isi survei untuk membantu kami meningkatkan kualitas layanan.</p>
                        <a class="ikm-start-btn" href="<?php echo htmlspecialchars((string) $link["link_url"], ENT_QUOTES, "UTF-8"); ?>" target="_blank" rel="noopener noreferrer">Mulai Survei</a>
                    </div>
                    <div class="ikm-illustration" aria-hidden="true">
                        <div class="clip-board">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M12 11h4"/><path d="M12 16h4"/><path d="M8 11h.01"/><path d="M8 16h.01"/></svg>
                        </div>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>

        <?php if (!$ikmLinks): ?>
            <p class="ikm-empty-state">Belum ada survei yang tersedia saat ini.</p>
        <?php endif; ?>
    </div>
</section>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
