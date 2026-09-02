    <!-- </main>
    <footer class="site-footer">
        <div class="container footer-grid">
            <div class="footer-col">
                <h3>About Us</h3>
                <p>
                    Stasiun Klimatologi Kelas I Sumatera Selatan merupakan Unit Pelaksana Teknis BMKG yang
                    menangani informasi iklim dan kualitas udara di Sumatera Selatan.
                </p>
                <p>
                    Selain itu, bertindak juga sebagai KOORDINATOR BMKG Provinsi Sumatera Selatan.
                </p>
                <p class="footer-hotline">HOTLINE : 0811-78-96223</p>
            </div>

            <div class="footer-col">
                <h3>Tautan</h3>
                <ul class="footer-links">
                    <li><a href="#">BMKG</a></li>
                    <li><a href="#">Info Cuaca Sumatera Selatan</a></li>
                    <li><a href="#">Cuaca Kota Indonesia</a></li>
                    <li><a href="#">Info Gempabumi</a></li>
                    <li><a href="#">Stasiun Meteorologi SMB II</a></li>
                </ul>
            </div>

            <div class="footer-col">
                <h3>Lokasi</h3>
                <div class="footer-map">
                    <iframe
                        src="https://maps.google.com/maps?q=Stasiun%20Klimatologi%20Sumatera%20Selatan&t=&z=13&ie=UTF8&iwloc=&output=embed"
                        loading="lazy"
                        referrerpolicy="no-referrer-when-downgrade"
                        title="Lokasi Stasiun Klimatologi">
                    </iframe>
                </div>
            </div>

            <div class="footer-col">
                <h3>Kontak kami</h3>
                <div class="contact-card">
                    <div class="contact-number">0811-78-96223</div>
                    <p>Pengaduan, saran dan kritik</p>
                    <a href="contact-us.php">Kontak Kami &rarr;</a>
                </div>
            </div>
        </div>
    </footer>
    <script src="assets/js/main.js?v=<?php echo (int) @filemtime(__DIR__ . '/../assets/js/main.js'); ?>"></script>
</body>
</html> -->


<?php
/*
Gunakan kode footer di atas apabila ingin menggunakan
footer lengkap yang berisi:
- About Us
- Tautan
- Lokasi
- Kontak
*/
?>

</main>

<?php
$fabContacts = [];
if (!isset($koneksi)) {
    @include __DIR__ . "/../config/koneksi.php";
}
if (isset($koneksi) && $koneksi instanceof mysqli) {
    require_once __DIR__ . "/contact-helper.php";
    ensureContactUsTable($koneksi);
    $fabContacts = getActiveFabContacts($koneksi);
}
?>

<style>
.site-footer-custom {
    background-color: #1e293b;
    color: #cbd5e1;
    padding: 32px 0 20px; /* Dikurangi agar footer tidak terlalu tinggi */
    font-family: inherit;
    width: 100%;
}
.footer-grid-custom {
    display: grid;
    grid-template-columns: 1.3fr 1fr 1fr;
    gap: 40px;
    margin-bottom: 24px; /* Dikurangi dari 45px */
}
.footer-col-custom h3 {
    color: #ffffff;
    font-size: 1.05rem;
    font-weight: 700;
    margin-bottom: 12px; /* Dikurangi dari 16px */
    position: relative;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.footer-col-custom h3::after {
    content: "";
    display: block;
    width: 30px;
    height: 3px;
    background: #2563eb;
    margin-top: 6px;
    border-radius: 2px;
}
.footer-text-custom {
    font-size: 0.9rem;
    line-height: 1.6;
    color: #94a3b8;
}
.footer-links-custom {
    list-style: none;
    padding: 0;
    margin: 0;
}
.footer-links-custom li {
    margin-bottom: 8px; /* Dikurangi dari 10px */
}
.footer-links-custom a {
    color: #94a3b8;
    text-decoration: none;
    font-size: 0.9rem;
    font-weight: 500;
    transition: color 0.2s ease, transform 0.2s ease;
    display: inline-block;
}
.footer-links-custom a:hover {
    color: #3b82f6;
    transform: translateX(4px);
}
.footer-links-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0 20px;
}
.footer-bottom-custom {
    border-top: 1px solid #334155;
    padding-top: 16px; /* Dikurangi dari 20px */
    text-align: center;
}
.footer-bottom-custom p {
    color: #64748b;
    font-size: 0.85rem;
    margin: 0;
}
.app-badge-link {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background-color: #ffffff;
    color: #0f172a !important;
    padding: 6px 12px; /* Dikurangi sedikit */
    border-radius: 8px;
    font-weight: 700;
    font-size: 0.82rem;
    text-decoration: none !important;
    border: 1.5px solid #e2e8f0;
    transition: transform 0.2s ease, box-shadow 0.2s ease, background-color 0.2s ease;
    box-shadow: 0 1px 3px rgba(0,0,0,0.08);
}
.app-badge-link:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
    background-color: #f8fafc;
}
.badge-icon {
    display: flex;
    align-items: center;
    justify-content: center;
}
.badge-icon svg {
    display: block;
}
.badge-text {
    font-size: 0.82rem;
    font-weight: 700;
    color: #0f172a;
}
.social-icons-container {
    display: flex;
    gap: 14px;
    margin-top: 10px;
}
.social-icon-link {
    color: #94a3b8;
    transition: color 0.2s ease, transform 0.2s ease;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.social-icon-link:hover {
    color: #2563eb;
    transform: scale(1.15);
}
@media (max-width: 768px) {
    .footer-grid-custom {
        grid-template-columns: 1fr;
        gap: 30px;
    }
}
</style>

<footer class="site-footer-custom">
    <div class="container" style="max-width: 1200px; margin: 0 auto; padding: 0 16px;">
        <div class="footer-grid-custom">
            <!-- Column 1: About Us -->
            <div class="footer-col-custom">
                <h3>About Us</h3>
                <div style="display: flex; align-items: center; gap: 12px; margin-top: 14px; margin-bottom: 14px;">
                    <img src="<?php echo BASE_PATH; ?>/assets/Logo_BMKG_(2010).png" alt="Logo BMKG" style="height: 42px; width: auto; flex-shrink: 0;">
                    <div style="display: flex; flex-direction: column; gap: 2px;">
                        <span style="font-weight: 800; font-size: 0.68rem; color: #ffffff; letter-spacing: 0.3px; line-height: 1.2;">BADAN METEOROLOGI KLIMATOLOGI DAN GEOFISIKA</span>
                        <span style="font-size: 0.68rem; color: #ffffff; font-weight: 500; line-height: 1.2;">Stasiun Meteorologi Kelas I Sultan Thaha Jambi</span>
                    </div>
                </div>
                <p class="footer-text-custom">
                    Menyediakan informasi Meteorologi, Klimatologi, dan Geofisika yang cepat, tepat, akurat, luas, dan mudah dipahami untuk keselamatan dan kenyamanan masyarakat.
                </p>
            </div>

        <!-- Column 2: Tautan -->
        <div class="footer-col-custom">
            <h3>Tautan</h3>
            <div class="footer-links-grid">

                <ul class="footer-links-custom">
                    <li><a href="https://www.bmkg.go.id/" target="_blank" rel="noopener noreferrer">BMKG</a></li>
                    <li><a href="https://inatews.bmkg.go.id/" target="_blank" rel="noopener noreferrer">InaTEWS</a></li>
                    <li><a href="#">OFS BMKG</a></li>
                    <li><a href="https://widis.bmkg.go.id/g/sultanthaha-departure" target="_blank" rel="noopener noreferrer">Display Informasi Cuaca</a></li>
                </ul>

                <ul class="footer-links-custom">
                    <li><a href="https://dataonline.bmkg.go.id/" target="_blank" rel="noopener noreferrer">Data Online</a></li>
                    <li><a href="https://ppid.bmkg.go.id/" target="_blank" rel="noopener noreferrer">PPID BMKG</a></li>
                    <li><a href="https://iklim.bmkg.go.id/" target="_blank" rel="noopener noreferrer">Iklim BMKG</a></li>
                </ul>

            </div>
        </div>

            <!-- Column 3: App Info BMKG & Sosmed -->
            <div class="footer-col-custom" style="display: flex; flex-direction: column; gap: 20px;">
                <div>
                    <h3>App Info BMKG</h3>
                    <div style="display: flex; gap: 10px; margin-top: 10px; flex-wrap: wrap;">
                        <a href="https://play.google.com/store/apps/details?id=com.Info_BMKG" target="_blank" rel="noopener noreferrer" class="app-badge-link">
                            <span class="badge-icon">
                                <svg viewBox="0 0 512 512" width="16" height="16">
                                    <path d="M32.05 13.07a34.72 34.72 0 0 0-7.39 25.18v435.5a34.72 34.72 0 0 0 7.39 25.18l2.67 2.67L264.44 272V240L34.72 10.4a34.72 34.72 0 0 0-2.67 2.67z" fill="#00e5ff"/>
                                    <path d="M341.22 348.8L264.44 272V240L341.22 163.2l2.67 1.51 90.04 51.2a31.42 31.42 0 0 1 0 54.4l-90.04 51.2-2.67 1.49z" fill="#ffeb3b"/>
                                    <path d="M343.89 350.31L264.44 272l-229.72 229.72a31.42 31.42 0 0 0 36.44 0l272.73-151.41z" fill="#ff1744"/>
                                    <path d="M343.89 161.69L71.16 10.28a31.42 31.42 0 0 0-36.44 0L264.44 240l79.45-78.31z" fill="#00e676"/>
                                </svg>
                            </span>
                            <span class="badge-text">Google Play</span>
                        </a>
                        <a href="https://apps.apple.com/id/app/info-bmkg/id1114372539" target="_blank" rel="noopener noreferrer" class="app-badge-link">
                            <span class="badge-icon">
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="#000000">
                                    <path d="M18.71 19.5c-.83 1.24-1.71 2.45-3.05 2.47-1.34.03-1.77-.79-3.29-.79-1.53 0-2 .77-3.27.82-1.31.05-2.3-1.32-3.14-2.53C4.25 17 2.94 12.45 4.7 9.39c.87-1.52 2.43-2.48 4.12-2.51 1.28-.02 2.5.87 3.29.87.78 0 2.26-1.07 3.81-.91.65.03 2.47.26 3.64 1.98-.09.06-2.17 1.28-2.15 3.81.03 3.02 2.65 4.03 2.68 4.04-.03.07-.42 1.44-1.38 2.83M15.97 4.17c.66-.81 1.11-1.93.99-3.06-.96.04-2.13.64-2.82 1.45-.6.69-1.12 1.84-.98 2.94.12.01 2.15-.52 2.81-1.33z"/>
                                </svg>
                            </span>
                            <span class="badge-text">App Store</span>
                        </a>
                    </div>
                </div>
                <div>
                    <h3>Sosmed</h3>
                    <div class="social-icons-container">
                        <a href="https://www.instagram.com/bmkg_jambi/" target="_blank" rel="noopener noreferrer" class="social-icon-link" aria-label="Instagram">
                            <svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor">
                                <path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.051.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 1 0 0 12.324 6.162 6.162 0 0 0 0-12.324zM12 16a4 4 0 1 1 0-8 4 4 0 0 1 0 8zm6.406-11.845a1.44 1.44 0 1 0 0 2.881 1.44 1.44 0 0 0 0-2.881z"/>
                            </svg>
                        </a>
                        <a href="https://www.youtube.com/@bmkgjambi6359" target="_blank" rel="noopener noreferrer" class="social-icon-link" aria-label="Youtube">
                            <svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor">
                                <path d="M23.498 6.163a3.003 3.003 0 0 0-2.11-2.11C19.518 3.545 12 3.545 12 3.545s-7.518 0-9.388.507a3.003 3.003 0 0 0-2.11 2.11C0 8.033 0 12 0 12s0 3.967.502 5.837a3.003 3.003 0 0 0 2.11 2.11C4.482 20.455 12 20.455 12 20.455s7.518 0 9.388-.507a3.003 3.003 0 0 0 2.11-2.11C24 15.967 24 12 24 12s0-3.967-.502-5.837zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/>
                            </svg>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div class="footer-bottom-custom">
            <p>
                @ Copyright Stasiun Meteorologi Kelas 1 Sultan Thaha <?php echo date("Y"); ?>
            </p>
        </div>
    </div>
</footer>

<?php if (count($fabContacts) > 0): ?>
<div class="contact-fab" id="contact-fab" aria-live="polite">
    <div class="contact-fab-menu" id="contact-fab-menu" hidden>
        <?php foreach ($fabContacts as $fab): ?>
            <a
                class="contact-fab-item"
                href="<?php echo htmlspecialchars((string) ($fab["href"] ?? "#"), ENT_QUOTES, "UTF-8"); ?>"
                <?php echo !empty($fab["external"]) ? 'target="_blank" rel="noopener noreferrer"' : ""; ?>
                style="--fab-item-color: <?php echo htmlspecialchars((string) ($fab["color"] ?? "#64748b"), ENT_QUOTES, "UTF-8"); ?>"
            >
                <span class="contact-fab-item-icon">
                    <?php
                    $tipe = (string) ($fab["tipe"] ?? "");
                    include __DIR__ . "/contact-icon-snippet.php";
                    ?>
                </span>
                <span><?php echo htmlspecialchars((string) ($fab["label"] ?? ""), ENT_QUOTES, "UTF-8"); ?></span>
            </a>
        <?php endforeach; ?>
    </div>
    <button type="button" class="contact-fab-toggle" id="contact-fab-toggle" aria-expanded="false" aria-controls="contact-fab-menu" aria-label="Buka menu kontak">
        <span class="contact-fab-icon contact-fab-icon-headset" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M4 14v-1a8 8 0 0 1 16 0v1" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                <rect x="3" y="13" width="4" height="7" rx="2" fill="currentColor"/>
                <rect x="17" y="13" width="4" height="7" rx="2" fill="currentColor"/>
                <path d="M12 20v1.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                <path d="M9.5 21.5h3" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                <path d="M12 13v3" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
            </svg>
        </span>
        <span class="contact-fab-icon contact-fab-icon-close" aria-hidden="true">
            <svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>
        </span>
    </button>
</div>
<script src="<?php echo BASE_PATH; ?>/assets/js/contact-fab.js?v=<?php echo (int) @filemtime(__DIR__ . '/../public/assets/js/contact-fab.js'); ?>"></script>
<?php endif; ?>

<script src="<?php echo BASE_PATH; ?>/assets/js/main.js?v=<?php echo (int) @filemtime(__DIR__ . '/../public/assets/js/main.js'); ?>"></script>
</body>
</html>