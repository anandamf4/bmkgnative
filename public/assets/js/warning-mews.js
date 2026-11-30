/*
|==========================================================================
| PERINGATAN DINI CUACA — BMKG NOWCASTING
| Jambi
|==========================================================================
*/

/*
|--------------------------------------------------------------------------
| KONFIGURASI
|--------------------------------------------------------------------------
*/

const API_URL = "api/bmkg-nowcast.php";

/*
|--------------------------------------------------------------------------
| ELEMENT
|--------------------------------------------------------------------------
*/

const loadingEl    = document.getElementById("loading-warning");
const errorEl      = document.getElementById("error-warning");
const warningCard  = document.getElementById("warning-card");
const amanCard     = document.getElementById("aman-card");
const infoNowcast  = document.getElementById("info-nowcast");
const lastUpdateEl = document.getElementById("last-update");
const badgeText    = document.getElementById("badge-text");
const badgeDot     = document.getElementById("badge-dot");
const badgeWrapper = document.getElementById("api-status-badge");

function escapeHtml(value)
{
    const element = document.createElement("div");
    element.textContent = String(value ?? "");
    return element.innerHTML;
}

function safeBmkgImageUrl(value)
{
    if (typeof value !== "string" || value.trim() === "") {
        return "";
    }

    try {
        const url = new URL(value, window.location.origin);
        const allowedHosts = ["api-apps.bmkg.go.id", "static.bmkg.go.id", "cuaca.bmkg.go.id"];
        return url.protocol === "https:" && allowedHosts.includes(url.hostname)
            ? url.href
            : "";
    } catch {
        return "";
    }
}

/*
|--------------------------------------------------------------------------
| INIT
|--------------------------------------------------------------------------
*/

document.addEventListener("DOMContentLoaded", () => {
    loadWarning();
});

/*
|--------------------------------------------------------------------------
| LOAD DATA PERINGATAN
|--------------------------------------------------------------------------
*/

async function loadWarning()
{
    showLoading(true);
    hideError();
    warningCard.style.display = "none";
    amanCard.style.display    = "none";
    infoNowcast.style.display = "none";

    try {

        const response = await fetch(API_URL);

        if (!response.ok) {
            throw new Error("Gagal mengambil data server.");
        }

        const json = await response.json();

        if (!json.status) {
            throw new Error(json.message || "Data BMKG gagal dimuat.");
        }

        const peringatan = json.data?.peringatan || [];

        setApiStatus("online");

        if (!peringatan.length) {

            updateLastUpdate(null);
            amanCard.style.display    = "block";
            infoNowcast.style.display = "block";

        } else {

            const data = peringatan[0];

            updateLastUpdate(data.effective);
            renderWarningCard(data);

            warningCard.style.display = "block";
            infoNowcast.style.display = "block";

        }

    } catch (error) {

        console.error(error);
        setApiStatus("offline");
        showError("Gagal memuat data peringatan dini cuaca dari BMKG.");

    } finally {

        showLoading(false);

    }
}

/*
|--------------------------------------------------------------------------
| RENDER PERINGATAN CARD
|--------------------------------------------------------------------------
*/

function renderWarningCard(data)
{
    const parsed = parseDescription(data.description);
    const images = data.images || {};
    const img0 = safeBmkgImageUrl(images.image0);
    const img1 = safeBmkgImageUrl(images.image1);

    const imagesHTML = `
        <div class="nowcast-images">

            <div class="nowcast-images-label">
                <span class="images-label-dot"></span>
                Gambar Nowcasting
            </div>

            <div class="nowcast-images-grid">

                <div class="nowcast-image-wrap ${img0 ? 'loading' : ''}" data-slot="0">

                    <div class="nowcast-image-loader" aria-hidden="true"></div>

                    ${img0 ? `
                        <img
                            src="${escapeHtml(img0)}"
                            alt="Gambar Nowcasting BMKG"
                            decoding="async"
                            fetchpriority="high"
                        >
                    ` : `<div class="nowcast-image-placeholder">Gambar Tidak Tersedia</div>`}

                </div>

                <div class="nowcast-image-wrap ${img1 ? 'loading' : ''}" data-slot="1">

                    <div class="nowcast-image-loader" aria-hidden="true"></div>

                    ${img1 ? `
                        <img
                            src="${escapeHtml(img1)}"
                            alt="Gambar Deskripsi Nowcasting BMKG"
                            decoding="async"
                            fetchpriority="low"
                        >
                    ` : `<div class="nowcast-image-placeholder">Gambar Deskripsi Tidak Tersedia</div>`}

                </div>

            </div>

        </div>
    `;

    const severityBadge = getSeverityBadge(data.severity, data.event);

    const kodeHTML = data.kode
        ? `
            <div class="warning-kode">
                <span class="kode-label">Kode</span>
                <span class="kode-value">${escapeHtml(data.kode)}</span>
            </div>
        `
        : "";

    const waktuHTML = `
        <div class="warning-waktu-row">

            <div class="waktu-item">
                <span class="waktu-label">Berlaku mulai</span>
                <span class="waktu-value">${escapeHtml(data.effective || "-")}</span>
            </div>

            <div class="waktu-divider">→</div>

            <div class="waktu-item">
                <span class="waktu-label">Berlaku hingga</span>
                <span class="waktu-value">${escapeHtml(data.expires || "-")}</span>
            </div>

        </div>
    `;

    const deskripsiHTML = parsed.full
        ? `<div class="warning-desc-full">${parsed.full}</div>`
        : `<div class="warning-desc-full">${escapeHtml(data.description || "-")}</div>`;

    warningCard.innerHTML = `

        <div class="warning-card fade-in">

            <!-- HEADER -->
            <div class="warning-card-header">

                <div class="warning-header-left">

                    <h2 class="warning-headline">
                        ${escapeHtml(data.headline || "Peringatan Dini Cuaca")}
                    </h2>
                
                    <div class="warning-badge-row">
                        ${severityBadge}
                        ${kodeHTML}
                    </div>

                </div>

                <div class="warning-header-right">

                    <div class="warning-nomor">
                        <span class="nomor-value">${escapeHtml(data.nomor || "-")}</span>
                    </div>

                </div>

            </div>

            <!-- WAKTU -->
            <div class="warning-card-section">
                ${waktuHTML}
            </div>

            <!-- GAMBAR NOWCAST -->
            ${imagesHTML}

            <!-- DESKRIPSI -->
            <div class="warning-card-section warning-desc-section">

                <div class="section-label">
                    <span class="section-dot"></span>
                    Detail Peringatan
                </div>

                ${deskripsiHTML}

            </div>

            <!-- AREA -->
            ${data.areaDesc && data.areaDesc !== "-" ? `

                <div class="warning-card-section">

                    <div class="section-label">
                        <span class="section-dot"></span>
                        Wilayah Terdampak
                    </div>

                    <div class="warning-area">
                        ${escapeHtml(data.areaDesc)}
                    </div>

                </div>

            ` : ""}

            <!-- FOOTER -->
            <div class="warning-card-footer">

                <div class="footer-sender">
                    <span class="footer-icon">👤</span>
                    Stasiun Meteorologi Kelas 1 Sultan Thaha Jambi
                </div>

                <div class="footer-source">
                    <span class="source-dot source-dot--green"></span>
                    Forecaster on Duty
                </div>

            </div>

        </div>

    `;

    initNowcastImages(warningCard);
}

function initNowcastImages(container)
{
    container.querySelectorAll(".nowcast-image-wrap").forEach((wrap) => {

        const img = wrap.querySelector("img");
        if (!img) return;

        const finish = () => wrap.classList.remove("loading");
        const fail   = () => {
            wrap.classList.add("img-error");
            wrap.classList.remove("loading");
        };

        if (img.complete && img.naturalHeight > 0) {
            finish();
            return;
        }

        img.addEventListener("load", finish, { once: true });
        img.addEventListener("error", fail, { once: true });

    });
}

/*
|--------------------------------------------------------------------------
| PARSE DESCRIPTION
|--------------------------------------------------------------------------
*/


/*
|--------------------------------------------------------------------------
| PARSE DESCRIPTION
|--------------------------------------------------------------------------
*/

function parseDescription(desc)
{
    if (!desc) return { full: "" };

    const lines = String(desc)
        .replace(/\r\n/g, "\n")
        .split("\n")
        .map(l => l.trim())
        .filter(Boolean);

    let html      = "";
    let inWilayah = false;

    lines.forEach(line => {

        const isWilayahLine = /^(Kabupaten|Kota)\s+.+:/i.test(line);

        if (isWilayahLine) {

            if (!inWilayah) {
                html      += `<div class="desc-wilayah-list">`;
                inWilayah  = true;
            }

            const colonIdx = line.indexOf(":");
            const nama     = line.substring(0, colonIdx).trim();
            const isi      = line.substring(colonIdx + 1).trim();

            html += `
                <div class="desc-wilayah-item">
                    <span class="desc-wilayah-nama">${escapeHtml(nama)}:</span>
                    <span class="desc-wilayah-isi">${escapeHtml(isi)}</span>
                </div>
            `;

        } else {

            if (inWilayah) {
                html      += `</div>`;
                inWilayah  = false;
            }

            if (/^Dan dapat meluas/i.test(line)) {
                html += `<p class="desc-meluas">${escapeHtml(line)}</p>`;
            } else {
                html += `<p class="desc-para">${escapeHtml(line)}</p>`;
            }

        }

    });

    if (inWilayah) html += `</div>`;

    return { full: html };
}

/*
|--------------------------------------------------------------------------
| SEVERITY BADGE
|--------------------------------------------------------------------------
*/

function getSeverityBadge(severity, event)
{
    const eventText = escapeHtml(event || "Peringatan Cuaca Ekstrem");

    let badgeClass = "badge-warning";
    let icon       = "⚠️";

    if (severity) {
        const s = String(severity).toLowerCase();
        if (s === "extreme")  { badgeClass = "badge-extreme";  icon = "🔴"; }
        if (s === "severe")   { badgeClass = "badge-severe";   icon = "🟠"; }
        if (s === "moderate") { badgeClass = "badge-moderate"; icon = "🟡"; }
        if (s === "minor")    { badgeClass = "badge-minor";    icon = "🔵"; }
    }

    return `
        <div class="warning-badge ${badgeClass}">
            <span class="badge-icon">${icon}</span>
            <span>${eventText}</span>
        </div>
    `;
}

/*
|--------------------------------------------------------------------------
| UPDATE LAST UPDATE
|--------------------------------------------------------------------------
*/

function updateLastUpdate(effectiveTime)
{
    if (!lastUpdateEl) return;

    if (!effectiveTime || effectiveTime === "-") {
        lastUpdateEl.textContent = "Tidak ada peringatan";
        return;
    }

    lastUpdateEl.innerHTML = `<strong>${escapeHtml(effectiveTime)}</strong>`;
}

/*
|--------------------------------------------------------------------------
| UI HELPERS
|--------------------------------------------------------------------------
*/

function showLoading(show)
{
    loadingEl.style.display = show ? "flex" : "none";
}

function showError(message)
{
    errorEl.style.display = "flex";
    errorEl.innerHTML     = `
        <div class="error-icon">⚠️</div>
        <div class="error-content">
            <h3>Terjadi Kesalahan</h3>
            <p>${escapeHtml(message)}</p>
        </div>
    `;
}

function hideError()
{
    errorEl.style.display = "none";
    errorEl.innerHTML     = "";
}

/*
|--------------------------------------------------------------------------
| API STATUS BADGE
|--------------------------------------------------------------------------
*/

function setApiStatus(status)
{
    if (!badgeText || !badgeDot || !badgeWrapper) return;

    if (status === "online") {

        badgeText.textContent = "Online";
        badgeWrapper.classList.remove("offline");
        badgeWrapper.classList.add("online");

    } else {

        badgeText.textContent = "Offline";
        badgeWrapper.classList.remove("online");
        badgeWrapper.classList.add("offline");

    }
}
