<?php
$pageTitle = "Detail Berita - Website Informasi BMKG";
require_once __DIR__ . '/../../config/koneksi.php';

require_once __DIR__ . '/../../includes/request-validation.php';

function normalizeArticleText(string $text): string
{
    $text = trim((string) $text);
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $text = preg_replace('/[ \t]*\n[ \t]*/', "\n", $text) ?? $text;
    $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;
    $text = preg_replace('/(?:\n){2,}/', "\n\n", $text) ?? $text;
    $text = preg_replace('/^[ \t]+|[ \t]+$/m', '', $text) ?? $text;
    $text = preg_replace('/[ \t]{2,}/', ' ', $text) ?? $text;
    return trim($text);
}

function parseBeritaImagePaths(?string $value): array
{
    $raw = trim((string) ($value ?? ""));
    if ($raw === "") {
        return [];
    }

    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        return array_values(array_filter(array_map(function ($item) {
            return is_string($item) ? trim($item) : "";
        }, $decoded), function ($item) {
            return $item !== "";
        }));
    }

    $parts = preg_split('/\s*\|\s*/', $raw, -1, PREG_SPLIT_NO_EMPTY);
    if ($parts === false) {
        return [];
    }

    return array_values(array_filter(array_map('trim', $parts), function ($item) {
        return $item !== "";
    }));
}

function getExistingBeritaImagePaths(?string $value, string $publicRootDir): array
{
    $rootPath = realpath($publicRootDir);
    if ($rootPath === false) {
        return [];
    }

    $rootPrefix = rtrim($rootPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    $basePath = trim((string) BASE_PATH, "/\\");
    $existingPaths = [];

    foreach (parseBeritaImagePaths($value) as $imgPath) {
        if (preg_match('~^(?:https?:)?//~i', $imgPath)) {
            $existingPaths[] = $imgPath;
            continue;
        }

        $relativePath = ltrim($imgPath, "/\\");
        if ($basePath !== "" && strpos($relativePath, $basePath . "/") === 0) {
            $relativePath = substr($relativePath, strlen($basePath) + 1);
        }

        $filePath = realpath($rootPath . DIRECTORY_SEPARATOR . str_replace(["/", "\\"], DIRECTORY_SEPARATOR, $relativePath));
        if (
            $filePath !== false
            && is_file($filePath)
            && strncasecmp($filePath, $rootPrefix, strlen($rootPrefix)) === 0
        ) {
            $existingPaths[] = $imgPath;
        }
    }

    return $existingPaths;
}

$id = queryPositiveIntParam('id', 0);
if ($id === null) {
    http_response_code(400);
    exit('ID tidak valid.');
}
$item = null;

if ($id > 0) {
    $stmt = $koneksi->prepare("SELECT id, judul, penulis, tanggal_upload, gambar, deskripsi, status FROM berita WHERE id = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = ($res instanceof mysqli_result) ? $res->fetch_assoc() : null;
        if ($res instanceof mysqli_result) $res->free();
        $stmt->close();
        if (is_array($row) && (string) ($row["status"] ?? "") === "Publish") {
            $item = $row;
        }
    }
}

include __DIR__ . '/../../includes/header.php';
?>

<style>
    .berita-detail-slider {
        position: relative;
        display: grid;
        gap: 12px;
        width: 100%;
        max-width: 100%;
        touch-action: pan-y;
    }

    .berita-detail-slider-viewport {
        position: relative;
        overflow: hidden;
        border-radius: 16px;
        background: #f8fafc;
        border: 1px solid rgba(15, 23, 42, 0.08);
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .berita-detail-slider-track {
        display: flex;
        transition: transform 0.35s ease;
        will-change: transform;
        width: 100%;
    }

    .berita-detail-slider-slide {
        min-width: 100%;
        display: flex;
        justify-content: center;
    }

    .berita-detail-single-image {
        display: flex;
        justify-content: center;
        width: 100%;
    }

    .berita-detail-slider-slide img,
    .berita-detail-single-image img {
        display: block;
        width: auto;
        max-width: 100%;
        height: auto;
        max-height: 520px;
        object-fit: contain;
        border-radius: 16px;
        background: #f8fafc;
    }

    .detail-article-header h1 {
        font-size: 1.8rem;
        line-height: 1.2;
    }

    .detail-article-content {
        margin-top: 28px;
    }

    .berita-detail-slider-btn {
        position: absolute;
        top: 50%;
        transform: translateY(-50%);
        z-index: 2;
        border: 0;
        border-radius: 999px;
        width: 42px;
        height: 42px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: rgba(11, 81, 162, 0.92);
        color: #fff;
        font-size: 1.7rem;
        line-height: 1;
        cursor: pointer;
        box-shadow: 0 6px 18px rgba(11, 81, 162, 0.18);
    }

    .berita-detail-slider-btn[data-berita-detail-prev] {
        left: 16px;
    }

    .berita-detail-slider-btn[data-berita-detail-next] {
        right: 16px;
    }

    .berita-detail-slider-dots {
        display: flex;
        justify-content: center;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: 8px;
    }

    .berita-detail-slider-dot {
        width: 10px;
        height: 10px;
        border: 0;
        border-radius: 50%;
        background: rgba(15, 23, 42, 0.22);
        cursor: pointer;
        padding: 0;
        transition: all 0.2s ease;
    }

    .berita-detail-slider-dot.active {
        width: 26px;
        border-radius: 999px;
        background: #0b51a2;
    }

    @media (max-width: 640px) {
        .detail-article-header h1 {
            font-size: 1.4rem;
        }

        .berita-detail-slider-slide img,
        .berita-detail-single-image img {
            max-height: 360px;
        }

        .berita-detail-slider-btn {
            width: 38px;
            height: 38px;
            font-size: 1.5rem;
        }
    }
</style>

<section class="detail-article-page">
    <div class="detail-article-wrap">
        <?php if (!is_array($item)): ?>
            <div class="detail-article-empty">
                <h2>Berita tidak ditemukan</h2>
                <p>Data berita belum tersedia atau belum dipublikasikan.</p>
                <a class="detail-back-btn" href="<?php echo BASE_PATH; ?>/berita">Kembali ke daftar berita</a>
            </div>
        <?php else: ?>
            <?php
            $galleryImages = getExistingBeritaImagePaths((string) ($item["gambar"] ?? ""), __DIR__ . "/../../public");
            $newsImg = $galleryImages[0] ?? "";
            if ($newsImg !== "" && !preg_match('~^(?:https?:)?//~i', $newsImg)) {
                $newsImg = BASE_PATH . "/" . ltrim($newsImg, '/');
            }
            foreach ($galleryImages as $idx => $imgPath) {
                if ($imgPath !== "" && !preg_match('~^(?:https?:)?//~i', $imgPath)) {
                    $galleryImages[$idx] = BASE_PATH . "/" . ltrim($imgPath, '/');
                }
            }
            ?>

            <article class="detail-article-card">
                <div class="detail-article-topbar">
                    <a href="<?php echo BASE_PATH; ?>/berita" class="detail-back-link">Kembali</a>
                    <span class="detail-article-tag">Berita</span>
                </div>

                <header class="detail-article-header">
                    <h1><?php echo htmlspecialchars((string) ($item["judul"] ?? ""), ENT_QUOTES, "UTF-8"); ?></h1>
                    <div class="detail-article-meta">
                        <span>📅 <?php echo htmlspecialchars((string) ($item["tanggal_upload"] ?? ""), ENT_QUOTES, "UTF-8"); ?></span>
                        <span>✍️ <?php echo htmlspecialchars((string) ($item["penulis"] ?? ""), ENT_QUOTES, "UTF-8"); ?></span>
                    </div>
                </header>

                <?php if (!empty($galleryImages)): ?>
                    <?php if (count($galleryImages) > 1): ?>
                        <div class="berita-detail-slider" data-berita-detail-slider>
                            <div class="berita-detail-slider-viewport">
                                <button type="button" class="berita-detail-slider-btn" data-berita-detail-prev aria-label="Gambar sebelumnya">&lsaquo;</button>
                                <div class="berita-detail-slider-track" data-berita-detail-track>
                                    <?php foreach ($galleryImages as $gimg): ?>
                                        <div class="berita-detail-slider-slide">
                                            <img src="<?php echo htmlspecialchars($gimg, ENT_QUOTES, "UTF-8"); ?>" alt="<?php echo htmlspecialchars((string) ($item["judul"] ?? "Gambar Berita"), ENT_QUOTES, "UTF-8"); ?>">
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <button type="button" class="berita-detail-slider-btn" data-berita-detail-next aria-label="Gambar berikutnya">&rsaquo;</button>
                            </div>
                            <div class="berita-detail-slider-dots" data-berita-detail-dots></div>
                        </div>
                    <?php else: ?>
                        <div class="berita-detail-single-image">
                            <img src="<?php echo htmlspecialchars($galleryImages[0], ENT_QUOTES, "UTF-8"); ?>" alt="<?php echo htmlspecialchars((string) ($item["judul"] ?? "Gambar Berita"), ENT_QUOTES, "UTF-8"); ?>">
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <div class="detail-article-content">
                    <?php echo nl2br(htmlspecialchars(normalizeArticleText((string) ($item["deskripsi"] ?? "")), ENT_QUOTES, "UTF-8")); ?>
                </div>
            </article>
        <?php endif; ?>
    </div>
</section>

<script>
document.addEventListener("DOMContentLoaded", function () {
    document.querySelectorAll("[data-berita-detail-slider]").forEach(function (slider) {
        const track = slider.querySelector("[data-berita-detail-track]");
        const dotsWrap = slider.querySelector("[data-berita-detail-dots]");
        const prevBtn = slider.querySelector("[data-berita-detail-prev]");
        const nextBtn = slider.querySelector("[data-berita-detail-next]");

        if (!track || !dotsWrap || !prevBtn || !nextBtn) {
            return;
        }

        const slides = Array.from(track.children);
        if (slides.length === 0) {
            return;
        }

        let index = 0;
        let startX = 0;
        let currentX = 0;
        let isDragging = false;

        function updateDots() {
            const dots = Array.from(dotsWrap.children);
            dots.forEach(function (dot, dotIndex) {
                dot.classList.toggle("active", dotIndex === index);
            });
        }

        function goTo(nextIndex) {
            index = (nextIndex + slides.length) % slides.length;
            track.style.transform = "translateX(-" + (index * 100) + "% )";
            updateDots();
        }

        slides.forEach(function (_, i) {
            const dot = document.createElement("button");
            dot.type = "button";
            dot.className = "berita-detail-slider-dot" + (i === 0 ? " active" : "");
            dot.setAttribute("aria-label", "Ke gambar " + (i + 1));
            dot.addEventListener("click", function () {
                goTo(i);
            });
            dotsWrap.appendChild(dot);
        });

        prevBtn.addEventListener("click", function () {
            goTo(index - 1);
        });

        nextBtn.addEventListener("click", function () {
            goTo(index + 1);
        });

        slider.addEventListener("pointerdown", function (event) {
            isDragging = true;
            startX = event.clientX;
            currentX = event.clientX;
            track.style.transition = "none";
        });

        slider.addEventListener("pointermove", function (event) {
            if (!isDragging) {
                return;
            }

            currentX = event.clientX;
            const delta = currentX - startX;
            const offset = -(index * 100) + (delta / slider.clientWidth) * 100;
            track.style.transform = "translateX(" + offset + "% )";
        });

        function endDrag() {
            if (!isDragging) {
                return;
            }

            isDragging = false;
            track.style.transition = "transform 0.35s ease";
            const delta = currentX - startX;

            if (Math.abs(delta) > 60) {
                goTo(delta < 0 ? index + 1 : index - 1);
            } else {
                goTo(index);
            }
        }

        slider.addEventListener("pointerup", endDrag);
        slider.addEventListener("pointerleave", endDrag);
        slider.addEventListener("pointercancel", endDrag);

        goTo(0);
    });
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
