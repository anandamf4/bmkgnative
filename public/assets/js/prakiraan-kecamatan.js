/*
|==========================================================================
| PRAKIRAAN CUACA HARIAN — BMKG
| HALAMAN KECAMATAN
|==========================================================================
*/

/*
|--------------------------------------------------------------------------
| KONFIGURASI
|--------------------------------------------------------------------------
*/

const API_URL = "api/bmkg-cuaca.php";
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
| BACA PARAMETER DARI PHP (di-inject via <script> di PHP)
|--------------------------------------------------------------------------
*/

const adm2 = (typeof PAGE_ADM2 !== "undefined")
    ? PAGE_ADM2
    : new URLSearchParams(window.location.search).get("adm2") || "";

const namaKabupaten = (typeof PAGE_NAMA !== "undefined")
    ? PAGE_NAMA
    : new URLSearchParams(window.location.search).get("nama") || "Kabupaten";

/*
|--------------------------------------------------------------------------
| ELEMENT
|--------------------------------------------------------------------------
*/

const loadingEl          = document.getElementById("loading-cuaca");
const errorEl            = document.getElementById("error-cuaca");
const emptyEl            = document.getElementById("empty-result");
const kecamatanContainer = document.getElementById("kecamatan-container");
const searchInput        = document.getElementById("search-wilayah");
const filterCuaca        = document.getElementById("filter-cuaca");
const lastUpdateEl       = document.getElementById("last-update");
const totalWilayahEl     = document.getElementById("total-wilayah");
const badgeText          = document.getElementById("badge-text");
const badgeDot           = document.getElementById("badge-dot");
const badgeWrapper       = document.getElementById("api-status-badge");
const dayFilterEl        = document.getElementById("day-filter");

/*
|--------------------------------------------------------------------------
| STATE
|--------------------------------------------------------------------------
*/

let dataKecamatan    = [];
let selectedDayIndex = (typeof PAGE_INITIAL_DAY !== "undefined")
    ? PAGE_INITIAL_DAY
    : 0;

/*
|--------------------------------------------------------------------------
| INIT
|--------------------------------------------------------------------------
*/

document.addEventListener("DOMContentLoaded", () => {
    init();
});

function init()
{
    if (!adm2) {
        showError("Parameter wilayah tidak ditemukan. Silakan kembali dan pilih kabupaten.");
        showLoading(false);
        return;
    }

    bindFilterEvent();
    loadKecamatan();
}

/*
|--------------------------------------------------------------------------
| LOAD DATA KECAMATAN
|--------------------------------------------------------------------------
*/

async function loadKecamatan()
{
    showLoading(true);
    hideError();
    hideEmpty();

    try {

        const response = await fetch(
            `${API_URL}?level=kecamatan&adm2=${encodeURIComponent(adm2)}`
        );

        if (!response.ok) {
            throw new Error("Gagal mengambil data server.");
        }

        const json = await response.json();

        if (!json.status) {
            throw new Error(json.message || "Data BMKG gagal dimuat.");
        }

        dataKecamatan = json.data?.result?.data || [];

        setApiStatus("online");
        updateLastUpdate(dataKecamatan);
        renderDayFilter();
        renderKecamatan(dataKecamatan);

    } catch (error) {

        console.error(error);
        setApiStatus("offline");
        showError("Gagal memuat data prakiraan cuaca kecamatan.");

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
    if (!dayFilterEl || !dataKecamatan.length) return;

    const hariList = dataKecamatan?.[0]?.cuaca || [];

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
    if (index === 0) return "Hari Ini";
    return formatHari(datetime);
}

function bindDayFilterEvent()
{
    const buttons = document.querySelectorAll(".day-button");

    buttons.forEach(button => {

        button.addEventListener("click", async () => {

            selectedDayIndex = parseInt(button.dataset.day);

            kecamatanContainer.classList.add("loading");

            renderDayFilter();

            await new Promise(resolve => setTimeout(resolve, 180));

            rerenderActiveTimeline();

            await applyFilter();

            kecamatanContainer.classList.remove("loading");

        });

    });
}

/*
|--------------------------------------------------------------------------
| RE-RENDER TIMELINE AKTIF SAAT GANTI HARI
|--------------------------------------------------------------------------
*/

function rerenderActiveTimeline()
{
    const activeCards = document.querySelectorAll(".kecamatan-card.active");

    activeCards.forEach(card => {

        const index    = parseInt(card.dataset.index ?? -1);
        const itemData = dataKecamatan[index];

        if (!itemData) return;

        const detailInner = card.querySelector(".detail-cuaca-inner");

        if (detailInner) {
            detailInner.innerHTML = renderTimeline(itemData);
        }

    });
}

/*
|--------------------------------------------------------------------------
| RENDER KECAMATAN
|
| Header card kondisional:
|
|   Hari Ini  →
|     Kiri : ikon terkini + nama kecamatan + deskripsi cuaca terkini
|     Kanan : suhu terkini + kelembapan terkini
|
|   Hari Lain →
|     Kiri : ikon terburuk + nama kecamatan + deskripsi cuaca terburuk
|     Kanan : rentang suhu + rentang kelembapan (horizontal, sejajar)
|
| Font/style teks deskripsi disamakan melalui kelas yang sama (.kecamatan-text p)
| agar tampilan konsisten di kedua mode.
|--------------------------------------------------------------------------
*/

function renderKecamatan(data)
{
    kecamatanContainer.innerHTML = "";

    updateTotalWilayah(data.length);

    if (!data.length) {
        showEmpty();
        return;
    }

    hideEmpty();

    const isHariIni  = selectedDayIndex === 0;
    const listWrapper = document.createElement("div");
    listWrapper.className = "kecamatan-list";

    data.forEach((item, index) => {

        const lokasi        = item.lokasi || {};
        const cuacaTerkini  = getTerkiniWeather(item);
        const cuacaTerburuk = getWorstWeather(item);
        const summary       = getKecamatanSummary(item);

        /*
        |----------------------------------------------------------------------
        | Bagian KIRI — ikon + nama + deskripsi (font sama di kedua mode)
        |----------------------------------------------------------------------
        */

        // Selaraskan dengan hari lain: selalu tampilkan cuaca terburuk di kiri
        const cuacaForLeft  = cuacaTerburuk;
        const safeImage = safeBmkgImageUrl(cuacaForLeft.image);

        const leftHTML = `
            ${safeImage ? `<img src="${escapeHtml(safeImage)}" alt="${escapeHtml(cuacaForLeft.weather_desc)}" loading="lazy">` : ""}

            <div class="kecamatan-text">

                <h4>${escapeHtml(lokasi.kecamatan || "-")}</h4>

                <p>${escapeHtml(cuacaForLeft.weather_desc || "-")}</p>

            </div>
        `;

        /*
        |----------------------------------------------------------------------
        | Bagian KANAN — kondisional
        | Hari Ini  : suhu + kelembapan terkini (vertikal)
        | Hari Lain : rentang suhu + rentang kelembapan (horizontal sejajar)
        |----------------------------------------------------------------------
        */

        // Untuk keseragaman, kanan juga tampilkan rentang suhu & kelembapan
        const rightHTML = `
            <div class="kecamatan-range">

                <span class="kecamatan-range-item">
                    🌡️ ${escapeHtml(summary.suhuMin)}°–${escapeHtml(summary.suhuMax)}°C
                </span>

                <span class="kecamatan-range-item">
                    💧 ${escapeHtml(summary.huMin)}%–${escapeHtml(summary.huMax)}%
                </span>

            </div>

            <div class="kecamatan-toggle">+</div>
        `;

        const card = document.createElement("div");
        card.className     = "kecamatan-card fade-in";
        card.dataset.index = index;

        card.innerHTML = `

            <div
                class="kecamatan-header"
                data-kecamatan="${index}"
            >

                <div class="kecamatan-left">
                    ${leftHTML}
                </div>

                <div class="kecamatan-right">
                    ${rightHTML}
                </div>

            </div>

            <!-- DETAIL TIMELINE (accordion) -->
            <div class="detail-cuaca">

                <div class="detail-cuaca-inner">
                    ${renderTimeline(item)}
                </div>

            </div>

        `;

        listWrapper.appendChild(card);

    });

    kecamatanContainer.appendChild(listWrapper);

    bindKecamatanClick();
}

/*
|--------------------------------------------------------------------------
| EVENT KLIK KECAMATAN — TOGGLE ACCORDION
|--------------------------------------------------------------------------
*/

function bindKecamatanClick()
{
    const headers = document.querySelectorAll(".kecamatan-header");

    headers.forEach(header => {

        header.addEventListener("click", () => {

            const card   = header.closest(".kecamatan-card");
            const toggle = card.querySelector(".kecamatan-toggle");

            card.classList.toggle("active");

            if (toggle) {
                toggle.textContent = card.classList.contains("active") ? "−" : "+";
            }

            if (card.classList.contains("active")) {

                const index    = parseInt(card.dataset.index ?? -1);
                const itemData = dataKecamatan[index];

                if (itemData) {

                    const detailInner = card.querySelector(".detail-cuaca-inner");

                    if (detailInner) {
                        detailInner.innerHTML = renderTimeline(itemData);
                    }

                }

            }

        });

    });
}

/*
|--------------------------------------------------------------------------
| RENDER TIMELINE CUACA (per kecamatan, per hari terpilih)
|--------------------------------------------------------------------------
*/

function renderTimeline(item)
{
    const semuaHari = item.cuaca || [];

    if (!semuaHari.length) {
        return `<div class="empty-data">Tidak ada timeline cuaca.</div>`;
    }

    const hariData = semuaHari[selectedDayIndex];

    if (!hariData?.length) {
        return `<div class="empty-data">Data hari ini tidak tersedia.</div>`;
    }

    const tanggalLabel = hariData?.[0]?.local_datetime;

    let html = `
        <div class="hari-group">

            <div class="hari-title">
                📅 ${escapeHtml(getDayLabel(selectedDayIndex, tanggalLabel))}
            </div>

            <div class="timeline-cuaca">
    `;

    hariData.forEach(cuaca => {

        const windDir = getWindDirection(cuaca.wd_deg);
        const safeImage = safeBmkgImageUrl(cuaca.image);

        html += `

            <div class="timeline-item">

                <div class="timeline-jam">
                    ${escapeHtml(formatJam(cuaca.local_datetime))}
                </div>

                ${safeImage ? `<img src="${escapeHtml(safeImage)}" alt="${escapeHtml(cuaca.weather_desc)}" loading="lazy">` : ""}

                <div class="timeline-suhu">
                    ${escapeHtml(cuaca.t)}°C
                </div>

                <div class="timeline-cuaca-text">
                    ${escapeHtml(cuaca.weather_desc)}
                </div>

                <div class="timeline-extra">

                    <div class="info-item">
                        <span class="info-icon">💧</span>
                        <span class="info-value">${escapeHtml(cuaca.hu)}%</span>
                    </div>

                    <div class="info-item wind-info">
                        <span class="wind-arrow">${escapeHtml(windDir.arrow)}</span>
                        <span class="info-value">${escapeHtml(windDir.label)} ${escapeHtml(cuaca.ws)} km/j</span>
                    </div>

                    <div class="info-item">
                        <span class="info-icon">☁️</span>
                        <span class="info-value">${escapeHtml(cuaca.tcc || "-")}%</span>
                    </div>

                </div>

            </div>

        `;

    });

    html += `
            </div>
        </div>
    `;

    return html;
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
| GET KECAMATAN SUMMARY — Rentang suhu & kelembapan hari yang dipilih
|--------------------------------------------------------------------------
*/

function getKecamatanSummary(item)
{
    const hariData = item.cuaca?.[selectedDayIndex] || [];

    if (!hariData.length) {
        return { suhuMin: "-", suhuMax: "-", huMin: "-", huMax: "-" };
    }

    const suhu = hariData.map(c => c.t).filter(v => v !== null && v !== undefined);
    const hu   = hariData.map(c => c.hu).filter(v => v !== null && v !== undefined);

    return {
        suhuMin : suhu.length ? Math.min(...suhu) : "-",
        suhuMax : suhu.length ? Math.max(...suhu) : "-",
        huMin   : hu.length   ? Math.min(...hu)   : "-",
        huMax   : hu.length   ? Math.max(...hu)   : "-"
    };
}

/*
|--------------------------------------------------------------------------
| MATCH WEATHER ON SELECTED DATE (untuk filter cuaca)
|--------------------------------------------------------------------------
*/

function hasWeatherOnSelectedDate(item, cuacaFilter)
{
    if (cuacaFilter === "all") return true;

    const hariData = item.cuaca?.[selectedDayIndex];

    if (!hariData?.length) return false;

    for (const cuaca of hariData) {

        const desc = cuaca.weather_desc?.toLowerCase() || "";

        if (desc.includes(cuacaFilter.toLowerCase())) return true;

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
        <span class="total-label">Total Kecamatan</span>
        <strong>${total} Kecamatan</strong>
    `;
}

/*
|--------------------------------------------------------------------------
| FILTER — SEARCH + CUACA
|--------------------------------------------------------------------------
*/

function bindFilterEvent()
{
    searchInput.addEventListener("keydown", (event) => {
        if (event.key === "Enter") applyFilter();
    });

    filterCuaca.addEventListener("change", applyFilter);
}

function applyFilter()
{
    const keyword     = searchInput.value.toLowerCase().trim();
    const cuacaFilter = filterCuaca.value.toLowerCase();

    const hasil = dataKecamatan.filter(item => {

        const namaKecamatan = item?.lokasi?.kecamatan?.toLowerCase() || "";

        if (!hasWeatherOnSelectedDate(item, cuacaFilter)) return false;

        if (!keyword) return true;

        return namaKecamatan.includes(keyword);

    });

    renderKecamatan(hasil);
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