/*
|==========================================================================
| PRAKIRAAN CUACA HARIAN — BMKG
| HALAMAN KABUPATEN
|==========================================================================
*/

/*
|--------------------------------------------------------------------------
| KONFIGURASI
|--------------------------------------------------------------------------
*/

const API_URL = "api/bmkg-cuaca.php";
const WILAYAH_DATA = typeof WILAYAH_JAMBI !== 'undefined' ? WILAYAH_JAMBI : [];
const BMKG_IMAGE_HOSTS = new Set(["api-apps.bmkg.go.id", "static.bmkg.go.id", "cuaca.bmkg.go.id"]);

function escapeHtml(value)
{
    const element = document.createElement("div");
    element.textContent = String(value ?? "");
    return element.innerHTML;
}

function safeBmkgImageUrl(value)
{
    if (typeof value !== "string" || value.trim() === "") return "";
    try {
        const url = new URL(value, window.location.origin);
        return url.protocol === "https:" && BMKG_IMAGE_HOSTS.has(url.hostname) ? url.href : "";
    } catch {
        return "";
    }
}

const WILAYAH_KABUPATEN_MAP = (WILAYAH_DATA?.[0]?.kabupaten || []).reduce((map, kab) => {
    if (kab?.kode) {
        map[kab.kode] = kab.nama || kab.nama;
    }
    return map;
}, {});

function normalizeWilayahName(name) {
    if (!name) {
        return "-";
    }

    return String(name)
        .replace(/^(Kabupaten|Kota)\s+/i, "")
        .trim();
}

function getKabupatenLocalName(adm2) {
    const localName = WILAYAH_KABUPATEN_MAP[adm2];
    return localName ? normalizeWilayahName(localName) : null;
}

function getKabupatenName(lokasi) {
    return getKabupatenLocalName(lokasi.adm2) || normalizeWilayahName(lokasi.kotkab || lokasi.nama) || "-";
}

/*
|--------------------------------------------------------------------------
| SEVERITY RANKING — index lebih kecil = cuaca lebih buruk
|--------------------------------------------------------------------------
*/

const SEVERITY_MAP = {
    "petir"        : 0,
    "hujan ringan" : 1,
    "kabut"        : 2,
    "asap"         : 3,
    "udara kabur"  : 4,
    "berawan"      : 5,
    "cerah berawan": 6,
    "cerah"        : 7
};

/*
|--------------------------------------------------------------------------
| ELEMENT
|--------------------------------------------------------------------------
*/

const loadingEl        = document.getElementById("loading-cuaca");
const errorEl          = document.getElementById("error-cuaca");
const emptyEl          = document.getElementById("empty-result");
const kabupatenListEl  = document.getElementById("kabupaten-list");
const searchInput      = document.getElementById("search-wilayah");
const filterCuaca      = document.getElementById("filter-cuaca");
const lastUpdateEl     = document.getElementById("last-update");
const totalWilayahEl   = document.getElementById("total-wilayah");
const badgeText        = document.getElementById("badge-text");
const badgeDot         = document.getElementById("badge-dot");
const badgeWrapper     = document.getElementById("api-status-badge");
const dayFilterEl      = document.getElementById("day-filter");

/*
|--------------------------------------------------------------------------
| STATE
|--------------------------------------------------------------------------
*/

let dataKabupaten    = [];
let kecamatanCache   = {};
let selectedDayIndex = 0;

/*
|--------------------------------------------------------------------------
| INIT
|--------------------------------------------------------------------------
*/

// Tombol Back memulihkan halaman dari cache browser lengkap dengan gaya "pudar" milik klik sebelumnya
window.addEventListener("pageshow", () => {
    document.querySelectorAll(".kabupaten-card").forEach(card => {
        card.style.opacity = "";
        card.style.transform = "";
    });
});

document.addEventListener("DOMContentLoaded", () => {
    init();
});

function init()
{
    bindFilterEvent();
    loadKabupaten();
}

/*
|--------------------------------------------------------------------------
| LOAD DATA KABUPATEN
|--------------------------------------------------------------------------
*/

async function loadKabupaten()
{
    showLoading(true);
    hideError();
    hideEmpty();

    try {

        const response = await fetch(`${API_URL}?level=kabupaten`);

        if (!response.ok) {
            throw new Error("Gagal mengambil data server.");
        }

        const json = await response.json();

        if (!json.status) {
            throw new Error(json.message || "Data BMKG gagal dimuat.");
        }

        dataKabupaten = json.data?.result?.data || [];

        setApiStatus("online");
        updateLastUpdate(dataKabupaten);
        renderDayFilter();
        renderKabupaten(dataKabupaten);

    } catch (error) {

        console.error(error);
        setApiStatus("offline");
        showError("Gagal memuat data prakiraan cuaca BMKG.");

    } finally {

        showLoading(false);

    }
}

/*
|--------------------------------------------------------------------------
| GLOBAL DAY FILTER
|--------------------------------------------------------------------------
*/

function renderDayFilter()
{
    if (!dayFilterEl || !dataKabupaten.length) {
        return;
    }

    const hariList = dataKabupaten?.[0]?.cuaca || [];

    let html = "";

    hariList.forEach((hariData, index) => {

        const tanggal = hariData?.[0]?.local_datetime;

        html += `
            <button
                class="day-button ${index === selectedDayIndex ? "active" : ""}"
                data-day="${index}"
            >
                ${escapeHtml(getDayLabel(index, tanggal))}
            </button>
        `;

    });

    dayFilterEl.innerHTML = html;

    bindDayFilterEvent();
}

function getDayLabel(index, datetime)
{
    if (index === 0) {
        return "Hari Ini";
    }

    return formatHari(datetime);
}

function bindDayFilterEvent()
{
    const buttons = document.querySelectorAll(".day-button");

    buttons.forEach(button => {

        button.addEventListener("click", async () => {

            selectedDayIndex = parseInt(button.dataset.day);

            kabupatenListEl.classList.add("loading");

            renderDayFilter();

            await new Promise(resolve => setTimeout(resolve, 180));

            await applyFilter();

            kabupatenListEl.classList.remove("loading");

        });

    });
}

/*
|--------------------------------------------------------------------------
| RENDER KABUPATEN
|
| Bagian kanan card (kabupaten-summary) kondisional:
|   Hari Ini  → ikon terkini + suhu + kelembapan terkini
|   Hari Lain → ikon terburuk + teks cuaca terburuk (tanpa suhu/kelembapan)
|
| Ukuran dan alignment .kabupaten-cuaca disamakan melalui CSS class
| agar semua card proporsional dan sejajar secara visual.
|--------------------------------------------------------------------------
*/

function renderKabupaten(data)
{
    kabupatenListEl.innerHTML = "";

    updateTotalWilayah(data.length);

    if (!data.length) {
        showEmpty();
        return;
    }

    hideEmpty();

    const isHariIni = selectedDayIndex === 0;

    data.forEach(item => {

        const lokasi        = item.lokasi || {};
        const kabupatenName = getKabupatenName(lokasi);
        const summary       = getKabupatenSummary(item);
        const cuacaTerkini  = getTerkiniWeather(item);
        const cuacaTerburuk = getWorstWeather(item);
        const safeImage = safeBmkgImageUrl(cuacaTerburuk.image);

        /*
        |----------------------------------------------------------------------
        | Hari Ini  → suhu & kelembapan terkini
        | Hari Lain → cuaca terburuk hari itu (tanpa label apapun)
        |----------------------------------------------------------------------
        */

        const summaryHTML = `
            <div class="kabupaten-cuaca--terburuk">

                ${safeImage ? `<img src="${escapeHtml(safeImage)}" alt="${escapeHtml(cuacaTerburuk.weather_desc)}" loading="lazy">` : ""}

                <span>${escapeHtml(cuacaTerburuk.weather_desc)}</span>

            </div>
        `;

        const card = document.createElement("div");
        card.className = "kabupaten-card fade-in";

        card.innerHTML = `

            <div
                class="kabupaten-header kabupaten-link"
                data-adm2="${escapeHtml(lokasi.adm2)}"
                data-nama="${escapeHtml(lokasi.kotkab)}"
                role="link"
                tabindex="0"
                title="Lihat prakiraan kecamatan di ${escapeHtml(kabupatenName)}"
            >

                <div class="kabupaten-info">

                    <div class="kabupaten-badge">
                        Kabupaten / Kota
                    </div>

                    <h3>
                        ${escapeHtml(kabupatenName)}
                    </h3>

                    <div class="kabupaten-overview">

                        <div class="overview-item">
                            🌡️ ${escapeHtml(summary.suhuMin)}° – ${escapeHtml(summary.suhuMax)}°C
                        </div>

                        <div class="overview-item">
                            💧 ${escapeHtml(summary.huMin)}% – ${escapeHtml(summary.huMax)}%
                        </div>

                        <div class="overview-item wind-overview">

                            <span class="wind-arrow">
                                ${escapeHtml(summary.windDirection.arrow)}
                            </span>

                            <span>
                                ${escapeHtml(summary.windDirection.label)}
                                ${escapeHtml(summary.avgAngin)} km/j
                            </span>

                        </div>

                    </div>

                    ${
                        summary.warning
                        ? `
                            <div class="kabupaten-warning">
                                ⚠️ ${escapeHtml(summary.warning)}
                            </div>
                        `
                        : ""
                    }

                </div>

                <div class="kabupaten-summary">

                    ${summaryHTML}

                    <div class="toggle-icon navigate-icon" aria-hidden="true">
                        →
                    </div>

                </div>

            </div>

        `;

        kabupatenListEl.appendChild(card);

    });

    bindKabupatenClick();
}

/*
|--------------------------------------------------------------------------
| EVENT KLIK KABUPATEN → NAVIGASI KE HALAMAN KECAMATAN
|--------------------------------------------------------------------------
*/

function bindKabupatenClick()
{
    const headers = document.querySelectorAll(".kabupaten-header");

    headers.forEach(header => {

        header.addEventListener("click", () => {
            navigateToKecamatan(header);
        });

        header.addEventListener("keydown", (event) => {

            if (event.key === "Enter" || event.key === " ") {
                event.preventDefault();
                navigateToKecamatan(header);
            }

        });

    });
}

function navigateToKecamatan(header)
{
    const adm2 = encodeURIComponent(header.dataset.adm2 || "");
    const nama = encodeURIComponent(header.dataset.nama || "");
    const day  = selectedDayIndex;

    if (!adm2) {
        console.warn("adm2 tidak ditemukan pada elemen kabupaten.");
        return;
    }

    const card = header.closest(".kabupaten-card");

    if (card) {
        card.style.opacity   = "0.6";
        card.style.transform = "scale(0.99)";
    }

    setTimeout(() => {
        const base = typeof BASE_PATH !== 'undefined' ? BASE_PATH : '';
        window.location.href =
            `${base}/prakiraan-kecamatan?adm2=${encodeURIComponent(adm2)}&nama=${encodeURIComponent(nama)}&day=${encodeURIComponent(day)}`;
    }, 120);
}

/*
|--------------------------------------------------------------------------
| GET TERKINI WEATHER — Real-time match
| Jam yang paling mendekati waktu sekarang dari data hari ini (index 0)
|--------------------------------------------------------------------------
*/

function getTerkiniWeather(item)
{
    const hariIni = item.cuaca?.[0] || [];

    if (!hariIni.length) {
        return { t: "-", hu: "-", weather_desc: "Tidak tersedia", image: "" };
    }

    const now = Date.now();

    return hariIni.reduce((closest, cuaca) => {

        const diffThis    = Math.abs(now - new Date(cuaca.local_datetime).getTime());
        const diffClosest = Math.abs(now - new Date(closest.local_datetime).getTime());

        return diffThis < diffClosest ? cuaca : closest;

    });
}

/*
|--------------------------------------------------------------------------
| GET SEVERITY SCORE
| Nilai lebih kecil = cuaca lebih buruk
|--------------------------------------------------------------------------
*/

function getSeverityScore(desc)
{
    if (!desc) return 8;

    const lower = desc.toLowerCase().trim();

    if (Object.prototype.hasOwnProperty.call(SEVERITY_MAP, lower)) {
        return SEVERITY_MAP[lower];
    }

    const keys = Object.keys(SEVERITY_MAP).sort((a, b) => b.length - a.length);

    for (const key of keys) {
        if (lower.includes(key)) return SEVERITY_MAP[key];
    }

    return 8;
}

/*
|--------------------------------------------------------------------------
| GET WORST WEATHER — Cuaca terburuk pada hari yang dipilih
|--------------------------------------------------------------------------
*/

function getWorstWeather(item)
{
    const hariData = item.cuaca?.[selectedDayIndex] || [];

    if (!hariData.length) {
        return { weather_desc: "Tidak tersedia", image: "" };
    }

    return hariData.reduce((worst, cuaca) =>
        getSeverityScore(cuaca.weather_desc) < getSeverityScore(worst.weather_desc)
            ? cuaca
            : worst
    );
}

/*
|--------------------------------------------------------------------------
| SUMMARY KABUPATEN — Rentang suhu/kelembapan + angin + mean vector wind
|--------------------------------------------------------------------------
*/

function getKabupatenSummary(item)
{
    const semuaCuaca = item.cuaca?.[selectedDayIndex] || [];

    let suhu       = [];
    let kelembapan = [];
    let angin      = [];
    let arahAngin  = [];
    let kondisi    = {};

    semuaCuaca.forEach(cuaca => {

        suhu.push(cuaca.t);
        kelembapan.push(cuaca.hu);
        angin.push(cuaca.ws);
        arahAngin.push(cuaca.wd_deg);

        const desc    = cuaca.weather_desc;
        kondisi[desc] = (kondisi[desc] || 0) + 1;

    });

    const suhuMin  = Math.min(...suhu);
    const suhuMax  = Math.max(...suhu);
    const huMin    = Math.min(...kelembapan);
    const huMax    = Math.max(...kelembapan);
    const avgAngin = Math.round(angin.reduce((a, b) => a + b, 0) / angin.length);

    let uTotal = 0;
    let vTotal = 0;

    arahAngin.forEach((deg, index) => {

        const speed = angin[index] || 0;
        const rad   = deg * Math.PI / 180;

        uTotal += -speed * Math.sin(rad);
        vTotal += -speed * Math.cos(rad);

    });

    let avgWindDeg = Math.atan2(
        -(uTotal / arahAngin.length),
        -(vTotal / arahAngin.length)
    ) * 180 / Math.PI;

    if (avgWindDeg < 0) avgWindDeg += 360;

    const windDirection = getWindDirection(avgWindDeg);

    const cuacaDominan = Object.keys(kondisi).reduce((a, b) =>
        kondisi[a] > kondisi[b] ? a : b
    );

    const warning = (
        cuacaDominan.includes("Hujan") ||
        cuacaDominan.includes("Petir")
    )
        ? "Potensi cuaca ekstrem"
        : "";

    return { suhuMin, suhuMax, huMin, huMax, avgAngin, windDirection, warning };
}

/*
|--------------------------------------------------------------------------
| MATCH WEATHER BY SELECTED DATE (untuk filter cuaca)
|--------------------------------------------------------------------------
*/

function hasWeatherOnSelectedDate(item, cuacaFilter)
{
    if (cuacaFilter === "all") return true;

    const hariData = item.cuaca?.[selectedDayIndex];

    if (!hariData?.length) return false;

    for (const cuaca of hariData) {

        const desc = cuaca.weather_desc?.toLowerCase() || "";

        if (desc.includes(cuacaFilter)) return true;

    }

    return false;
}

/*
|--------------------------------------------------------------------------
| FORMAT HELPERS
|--------------------------------------------------------------------------
*/

function getWindDirection(deg)
{
    if (deg === null || deg === undefined) {
        return { arrow: "↑", label: "U" };
    }

    const directions = [
        { label: "U",  arrow: "↑" },
        { label: "TL", arrow: "↗" },
        { label: "T",  arrow: "→" },
        { label: "TG", arrow: "↘" },
        { label: "S",  arrow: "↓" },
        { label: "BD", arrow: "↙" },
        { label: "B",  arrow: "←" },
        { label: "BL", arrow: "↖" }
    ];

    return directions[Math.round(deg / 45) % 8];
}

function formatJam(datetime)
{
    if (!datetime) return "-";

    return new Date(datetime).toLocaleTimeString("id-ID", {
        hour  : "2-digit",
        minute: "2-digit"
    });
}

function formatHari(datetime)
{
    if (!datetime) return "-";

    return new Date(datetime).toLocaleDateString("id-ID", {
        weekday: "long",
        day    : "numeric",
        month  : "long",
        year   : "numeric"
    });
}

function formatDateTime(datetime)
{
    if (!datetime) return "-";

    const date = new Date(datetime);

    const namaBulan = [
        "Januari", "Februari", "Maret", "April", "Mei", "Juni",
        "Juli", "Agustus", "September", "Oktober", "November", "Desember"
    ];

    const tanggal = date.getDate();
    const bulan   = namaBulan[date.getMonth()];
    const tahun   = date.getFullYear();
    const jam     = String(date.getHours()).padStart(2, "0");
    const menit   = String(date.getMinutes()).padStart(2, "0");

    return `${tanggal} ${bulan} ${tahun} pkl. ${jam}:${menit} WIB`;
}

/*
|--------------------------------------------------------------------------
| UPDATE UI
|--------------------------------------------------------------------------
*/

function updateLastUpdate(data)
{
    if (!lastUpdateEl || !data.length) return;

    const cuaca = data[0]?.cuaca?.[0]?.[0];

    if (!cuaca) return;

    lastUpdateEl.innerHTML = `<strong>${escapeHtml(formatDateTime(cuaca.analysis_date))}</strong>`;
}

function updateTotalWilayah(total)
{
    if (!totalWilayahEl) return;

    totalWilayahEl.innerHTML = `
        <span class="total-label">Total Wilayah</span>
        <strong>${total} Kabupaten / Kota</strong>
    `;
}

/*
|--------------------------------------------------------------------------
| FILTER — SEARCH & CUACA
|--------------------------------------------------------------------------
*/

function bindFilterEvent()
{
    searchInput.addEventListener("keydown", (event) => {
        if (event.key === "Enter") applyFilter();
    });

    filterCuaca.addEventListener("change", applyFilter);
}

async function applyFilter()
{
    const keyword     = searchInput.value.toLowerCase().trim();
    const cuacaFilter = filterCuaca.value.toLowerCase();
    const hasil       = [];

    for (const item of dataKabupaten) {

        const adm2          = item?.lokasi?.adm2;
        const namaKabupaten = getKabupatenLocalName(adm2)?.toLowerCase() || item?.lokasi?.kotkab?.toLowerCase() || "";

        if (!hasWeatherOnSelectedDate(item, cuacaFilter)) continue;

        if (!keyword) {
            hasil.push(item);
            continue;
        }

        if (namaKabupaten.includes(keyword)) {
            hasil.push(item);
            continue;
        }

        let kecamatanList = kecamatanCache[adm2];

        if (!kecamatanList) {

            try {

                const response = await fetch(
                    `${API_URL}?level=kecamatan&adm2=${encodeURIComponent(adm2)}`
                );

                const json    = await response.json();
                kecamatanList = json.data?.result?.data || [];
                kecamatanCache[adm2] = kecamatanList;

            } catch (error) {

                console.error(error);
                continue;

            }

        }

        const adaKecamatan = kecamatanList.some(kecamatan =>
            kecamatan?.lokasi?.kecamatan?.toLowerCase().includes(keyword)
        );

        if (adaKecamatan) hasil.push(item);

    }

    renderKabupaten(hasil);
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

function showEmpty() { emptyEl.style.display = "block"; }
function hideEmpty() { emptyEl.style.display = "none";  }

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