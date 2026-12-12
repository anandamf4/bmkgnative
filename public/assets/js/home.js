/*
|==========================================================================
| HOME PAGE — BMKG Stasiun Meteorologi Jambi
|==========================================================================
*/

const BASE_API_PATH = (typeof BASE_PATH !== 'undefined' ? BASE_PATH : '');
const CUACA_API = `${BASE_API_PATH}/api/bmkg-cuaca.php`;
const PM25_API = `${BASE_API_PATH}/api/bmkg-pm25.php`;
const NOWCAST_API = `${BASE_API_PATH}/api/bmkg-nowcast.php`;
const GEMPA_API = `${BASE_API_PATH}/api/bmkg-gempa.php`;
const KOTA_JAMBI = "Kota Jambi";
const KOTA_JAMBI_ADM4 = "15.71.01.1001";
const PRESENT_WEATHER_API = `${BASE_API_PATH}/api/present-weather.php`;
const BMKG_IMAGE_HOSTS = new Set(["api-apps.bmkg.go.id", "static.bmkg.go.id", "cuaca.bmkg.go.id"]);

function safeBmkgImageUrl(value) {
    if (typeof value !== "string" || value.trim() === "") return "";
    try {
        const url = new URL(value, window.location.origin);
        return url.protocol === "https:" && BMKG_IMAGE_HOSTS.has(url.hostname) ? url.href : "";
    } catch {
        return "";
    }
}

const SEVERITY_MAP = {
    "petir": 0,
    "hujan ringan": 1,
    "hujan sedang": 1,
    "hujan lebat": 0,
    "kabut": 2,
    "asap": 3,
    "udara kabur": 4,
    "berawan": 5,
    "cerah berawan": 6,
    "cerah": 7
};

let sliderCards = [];

document.addEventListener("DOMContentLoaded", () => {
    bindSliderNav();
    loadHomeData();
    initHeroSlider();
});

async function loadHomeData() {
    await Promise.allSettled([
        loadCuaca(),
        loadPresentWeatherHome(),
        loadPm25(),
        loadNowcast(),
        loadGempa()
    ]);
}

function extractLatestPm25Value(item) {
    if (!item || typeof item !== 'object' || !Array.isArray(item.data) || item.data.length === 0) {
        return null;
    }

    const latest = item.data[item.data.length - 1];
    const raw = latest?.PM25;
    if (raw === null || raw === undefined || raw === '') {
        return null;
    }

    const num = Number(raw);
    return Number.isFinite(num) ? num : null;
}

async function fetchPm25ByFile(file) {
    const response = await fetch(`${PM25_API}?file=${encodeURIComponent(file)}`);
    if (!response.ok) throw new Error(`Gagal mengambil data kualitas udara (${file}).`);

    const json = await response.json();
    if (!json.status || !json.data?.pm25) {
        throw new Error(json.message || `Data kualitas udara (${file}) gagal dimuat.`);
    }

    return json.data.pm25;
}

async function loadPm25() {
    setQuickLoading("quick-udara", true);

    try {
        let primaryData = null;
        try {
            primaryData = await fetchPm25ByFile("pm25_jm3.xml");
        } catch (primaryError) {
            console.warn("PM2.5 Kota Jambi gagal dimuat, beralih ke Muaro Jambi:", primaryError);
        }

        if (extractLatestPm25Value(primaryData) !== null) {
            renderAirQuality(primaryData);
            return;
        }

        const fallbackData = await fetchPm25ByFile("pm25_jm4.xml");
        if (extractLatestPm25Value(fallbackData) !== null || !primaryData) {
            renderAirQuality(fallbackData);
            return;
        }

        renderAirQuality(primaryData);
    } catch (error) {
        console.error(error);
        setQuickError("quick-udara", "Gagal memuat");
    }
}

/*
|--------------------------------------------------------------------------
| CUACA & SLIDER
|--------------------------------------------------------------------------
*/

async function loadCuaca() {
    setQuickLoading("quick-cuaca", true);
    setQuickLoading("quick-prakiraan", true);

    try {
        const response = await fetch(`${CUACA_API}?level=kabupaten`);
        if (!response.ok) throw new Error("Gagal mengambil data cuaca.");

        const json = await response.json();
        if (!json.status) throw new Error(json.message || "Data cuaca gagal dimuat.");

        const data = json.data?.result?.data || [];
        const jambi = data.find(item => item.lokasi?.kotkab === KOTA_JAMBI) || data[0];

        if (jambi) {
            renderPrakiraanHariIni(jambi);
        } else {
            setQuickError("quick-prakiraan", "Data tidak tersedia");
        }

        renderWilayahSlider(data);

    } catch (error) {
        console.error(error);
        setQuickError("quick-prakiraan", "Gagal memuat");
        setSliderError("Gagal memuat prakiraan cuaca.");
    }
}

function renderCuacaSaatIni(item) {
    const el = document.getElementById("quick-cuaca");
    if (!el) return;

    const cuaca = item && item.cuaca ? getTerkiniWeather(item) : { weather_desc: "Tidak tersedia", t: "-", wd_deg: null, ws: "-", local_datetime: "" };
    const lokasi = item?.lokasi?.kotkab || KOTA_JAMBI;
    const waktu = formatDateTime(cuaca.local_datetime);

    el.innerHTML = `
        <div class="home-quick-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 10a4 4 0 0 0-8 0H8a4 4 0 1 0 0 8h8a4 4 0 0 0 0-8h-2z"/></svg>
        </div>
        <div class="home-quick-body">
            <div class="home-quick-label">Cuaca Saat Ini</div>
            <div class="home-quick-value">${escapeHtml(cuaca.weather_desc)}</div>
            <div class="home-quick-sub">${escapeHtml(lokasi)}</div>
            <div class="home-quick-sub">${escapeHtml(cuaca.t)}°C · ${escapeHtml(getWindDirection(cuaca.wd_deg).arrow)} ${escapeHtml(cuaca.ws ?? "-")} km/j</div>
        </div>
        <span class="home-quick-arrow">›</span>
    `;
}

async function loadPresentWeatherHome() {
    const el = document.getElementById("quick-cuaca");
    if (!el) return;

    try {
        const response = await fetch(`${PRESENT_WEATHER_API}?adm4=${encodeURIComponent(KOTA_JAMBI_ADM4)}`);
        if (!response.ok) throw new Error("Gagal mengambil data present weather.");

        const json = await response.json();
        if (!json.status || !json.data?.present_weather?.data) {
            throw new Error(json.message || "Data present weather tidak tersedia.");
        }

        const present = json.data.present_weather.data;
        renderCuacaSaatIniPresent(present);
    } catch (error) {
        console.error(error);
        setQuickError("quick-cuaca", "Gagal memuat data cuaca saat ini");
    }
}

function renderCuacaSaatIniPresent(present) {
    const el = document.getElementById("quick-cuaca");
    if (!el) return;

    const cuaca = present?.cuaca || { weather_desc: "Tidak tersedia", t: "-", wd_deg: null, ws: "-", local_datetime: "" };
    const lokasi = present?.lokasi?.kotkab || KOTA_JAMBI;

    el.innerHTML = `
        <div class="home-quick-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 10a4 4 0 0 0-8 0H8a4 4 0 1 0 0 8h8a4 4 0 0 0 0-8h-2z"/></svg>
        </div>
        <div class="home-quick-body">
            <div class="home-quick-label">Cuaca Saat Ini</div>
            <div class="home-quick-value">${escapeHtml(cuaca.weather_desc)}</div>
            <div class="home-quick-sub">${escapeHtml(lokasi)}</div>
            <div class="home-quick-sub">${escapeHtml(cuaca.t)}°C · ${escapeHtml(getWindDirection(cuaca.wd_deg).arrow)} ${escapeHtml(cuaca.ws ?? "-")} km/j</div>
        </div>
        <span class="home-quick-arrow">›</span>
    `;
}

function renderPrakiraanHariIni(item) {
    const el = document.getElementById("quick-prakiraan");
    if (!el) return;

    const summary = getDaySummary(item, 0);
    const lokasi = item.lokasi?.kotkab || "Jambi";

    el.innerHTML = `
        <div class="home-quick-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
        </div>
        <div class="home-quick-body">
            <div class="home-quick-label">Prakiraan Hari Ini</div>
            <div class="home-quick-value">${escapeHtml(summary.kondisi)}</div>
            <div class="home-quick-sub">${escapeHtml(lokasi)}</div>
            <div class="home-quick-sub">${escapeHtml(summary.suhuMin)}°C – ${escapeHtml(summary.suhuMax)}°C · ${escapeHtml(summary.windDirection.arrow)} ${escapeHtml(summary.avgAngin)} km/j</div>
        </div>
        <span class="home-quick-arrow">›</span>
    `;
}

function renderAirQuality(item) {
    const el = document.getElementById("quick-udara");
    if (!el) return;

    if (!item || typeof item !== 'object') {
        setQuickError("quick-udara", "Data tidak tersedia");
        return;
    }

    const lokasi = item.lokasi || "Kota Jambi";
    const latest = Array.isArray(item.data) && item.data.length > 0
        ? item.data[item.data.length - 1]
        : null;

    const jam = latest?.JAM ?? "-";
    const pm25 = extractLatestPm25Value(item);

    const category = getAirQualityCategory(pm25);
    const pm25Text = pm25 !== null && !Number.isNaN(pm25) ? pm25.toFixed(1) : '-';
    const categoryLabel = category?.label ?? 'Tidak tersedia';
    const categoryClass = category?.class ?? '';

    el.innerHTML = `
        <div class="home-quick-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 13a7 7 0 0 1 14 0"/><path d="M5 17a11 11 0 0 1 14 0"/><path d="M5 9a3 3 0 0 1 6 0"/></svg>
        </div>
        <div class="home-quick-body">
            <div class="home-quick-label">Kualitas Udara</div>
            <div class="home-quick-value ${categoryClass}">PM2.5 ${escapeHtml(categoryLabel)}</div>
            <div class="home-quick-sub">${escapeHtml(lokasi)}</div>
            <div class="home-quick-sub">${escapeHtml(jam === '-' ? '-' : (String(jam).padStart(2, '0') + ':00'))} WIB · ${escapeHtml(pm25Text)} µg/m³</div>
        </div>
        <span class="home-quick-arrow">›</span>
    `;

    el.onclick = () => {
        window.location.href = BASE_PATH + "/kualitas-udara";
    };
    el.style.cursor = "pointer";
}

function getAirQualityCategory(value) {
    if (value === null || Number.isNaN(value)) {
        return null;
    }

    if (value <= 15.5) {
        return { label: 'Baik', class: 'aq-status--baik' };
    }

    if (value <= 55.4) {
        return { label: 'Sedang', class: 'aq-status--sedang' };
    }

    if (value <= 150.4) {
        return { label: 'Tidak Sehat', class: 'aq-status--tidak-sehat' };
    }

    if (value <= 250.4) {
        return { label: 'Sangat Tidak Sehat', class: 'aq-status--sangat-tidak-sehat' };
    }

    return { label: 'Berbahaya', class: 'aq-status--berbahaya' };
}

function renderWilayahSlider(data) {
    const track = document.getElementById("home-slider-track");
    if (!track) return;

    if (!data.length) {
        setSliderError("Belum ada data prakiraan.");
        return;
    }

    sliderCards = data.map(item => {
        const lokasi = item.lokasi?.kotkab || "-";
        const cuaca = getTerkiniWeather(item);
        const waktu = formatJam(cuaca.local_datetime, item.lokasi?.timezone);
        const imageUrl = safeBmkgImageUrl(cuaca.image);
        const icon = imageUrl
            ? `<img src="${escapeHtml(imageUrl)}" alt="${escapeHtml(cuaca.weather_desc)}" loading="lazy">`
            : "";
        const adm2 = item.lokasi?.adm2 || "";
        const nama = item.lokasi?.kotkab || "";

        return `
            <div class="home-wilayah-card" data-adm2="${escapeHtml(adm2)}" data-nama="${escapeHtml(nama)}">
                <div class="home-wilayah-name">${escapeHtml(lokasi)}</div>
                <div class="home-wilayah-time">${escapeHtml(waktu)}</div>
                <div class="home-wilayah-icon">${icon}</div>
                <div class="home-wilayah-temp">${escapeHtml(cuaca.t)} °C</div>
                <div class="home-wilayah-desc">${escapeHtml(cuaca.weather_desc)}</div>
            </div>
        `;
    });

    track.innerHTML = sliderCards.join("");
    const outer = document.querySelector(".home-slider-track-outer");
    if (outer) {
        outer.scrollLeft = 0;
    }
    bindSliderCardLinks();
    setTimeout(updateSliderButtons, 100);
}

function bindSliderCardLinks() {
    const cards = document.querySelectorAll(".home-wilayah-card");
    const base = typeof BASE_PATH !== 'undefined' ? BASE_PATH : '';

    cards.forEach(card => {
        const adm2 = card.dataset.adm2 || "";
        const nama = card.dataset.nama || "";

        if (!adm2) {
            return;
        }

        card.setAttribute("role", "link");
        card.setAttribute("tabindex", "0");
        card.style.cursor = "pointer";

        const navigate = () => {
            const targetUrl = `${base}/prakiraan-kecamatan?adm2=${encodeURIComponent(adm2)}&nama=${encodeURIComponent(nama)}&day=0`;
            window.location.href = targetUrl;
        };

        card.addEventListener("click", navigate);
        card.addEventListener("keydown", event => {
            if (event.key === "Enter" || event.key === " ") {
                event.preventDefault();
                navigate();
            }
        });
    });
}

function setSliderError(message) {
    const track = document.getElementById("home-slider-track");
    if (track) {
        track.innerHTML = `<p class="home-gempa-loading">${escapeHtml(message)}</p>`;
    }
}

/*
|--------------------------------------------------------------------------
| PERINGATAN DINI
|--------------------------------------------------------------------------
*/

async function loadNowcast() {
    setQuickLoading("quick-nowcast", true);

    try {
        const response = await fetch(NOWCAST_API);
        if (!response.ok) throw new Error("Gagal mengambil data nowcast.");

        const json = await response.json();
        if (!json.status) throw new Error(json.message || "Data nowcast gagal dimuat.");

        const peringatan = json.data?.peringatan || [];
        renderNowcast(peringatan);

    } catch (error) {
        console.error(error);
        setQuickError("quick-nowcast", "Gagal memuat");
    }
}

function renderNowcast(peringatan) {
    const el = document.getElementById("quick-nowcast");
    if (!el) return;

    if (!peringatan.length) {
        el.innerHTML = `
            <div class="home-quick-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 9v4M12 17h.01"/><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/></svg>
            </div>
            <div class="home-quick-body">
                <div class="home-quick-label">Peringatan Dini</div>
                <div class="home-quick-value">Aman</div>
                <div class="home-quick-sub is-safe">Tidak ada peringatan dini cuaca</div>
            </div>
            <span class="home-quick-arrow">›</span>
        `;
        return;
    }

    const first = peringatan[0];
    const judul = first.judul || first.headline || "Peringatan Cuaca Aktif";

    el.innerHTML = `
        <div class="home-quick-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 9v4M12 17h.01"/><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/></svg>
        </div>
        <div class="home-quick-body">
            <div class="home-quick-label">Peringatan Dini</div>
            <div class="home-quick-value">Aktif</div>
            <div class="home-quick-sub is-warning">${escapeHtml(judul)}</div>
        </div>
        <span class="home-quick-arrow">›</span>
    `;
}

/*
|--------------------------------------------------------------------------
| GEMPA BUMI
|--------------------------------------------------------------------------
*/

async function loadGempa() {
    const body = document.getElementById("home-gempa-body");
    if (!body) return;

    body.innerHTML = `<p class="home-gempa-loading">Memuat data gempabumi...</p>`;

    try {
        const response = await fetch(GEMPA_API);
        if (!response.ok) throw new Error("Gagal mengambil data gempa.");

        const json = await response.json();
        if (!json.status) throw new Error(json.message || "Data gempa gagal dimuat.");

        renderGempa(json.data?.gempa || null);

    } catch (error) {
        console.error(error);
        body.innerHTML = `<p class="home-gempa-error">Gagal memuat data gempabumi terkini.</p>`;
    }
}

function renderGempa(gempa) {
    const body = document.getElementById("home-gempa-body");
    if (!body) return;

    if (!gempa) {
        body.innerHTML = `<p class="home-gempa-error">Data gempabumi tidak tersedia.</p>`;
        return;
    }

    const targetUrl = "https://inatews.bmkg.go.id/wrs/index3.html";
    const shakemapUrl = safeBmkgImageUrl(gempa.shakemap_url);
    const shakemapHtml = shakemapUrl
        ? `<img class="home-gempa-shakemap" src="${escapeHtml(shakemapUrl)}" alt="BMKG ShakeMap" loading="lazy" style="cursor:zoom-in;">`
        : "";

    body.innerHTML = `
        ${shakemapHtml}
        <a class="home-gempa-link" href="${targetUrl}" target="_blank" rel="noopener noreferrer">
            <div class="home-gempa-meta">${escapeHtml(gempa.tanggal)} | ${escapeHtml(gempa.jam)}</div>
            <div class="home-gempa-wilayah">${escapeHtml(gempa.wilayah)}</div>
            <div class="home-gempa-stats">
                <div class="home-gempa-stat magnitude">
                    <svg viewBox="0 0 24 24" fill="currentColor"><path d="M13 2L3 14h8l-1 8 10-12h-8l1-8z"/></svg>
                    ${escapeHtml(gempa.magnitude)} SR
                </div>
                <div class="home-gempa-stat depth">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 21s7-4.5 7-10a7 7 0 1 0-14 0c0 5.5 7 10 7 10z"/><circle cx="12" cy="11" r="2"/></svg>
                    Kedalaman: ${escapeHtml(gempa.kedalaman)}
                </div>
            </div>
            ${gempa.potensi ? `<div class="home-gempa-potensi">Potensi: ${escapeHtml(gempa.potensi)}</div>` : ""}
            <p class="home-gempa-source">Sumber: ${escapeHtml(gempa.sumber || "BMKG")}</p>
        </a>
    `;

    // Preserve gempa image popup while making the rest of the card a link
    try {
        const img = body.querySelector("img.home-gempa-shakemap");
        const lightbox = document.getElementById("sat-lightbox");
        const backdrop = document.getElementById("sat-lightbox-backdrop");
        const closeBtn = document.getElementById("sat-lightbox-close");
        const lbImg = document.getElementById("sat-lightbox-img");
        const lbCaption = document.getElementById("sat-lightbox-caption");

        function openLightbox(src, alt, caption) {
            if (!lightbox || !lbImg) return;
            lbImg.src = src;
            lbImg.alt = alt || caption || "Gambar Gempa";
            if (lbCaption) lbCaption.textContent = caption || "";
            lightbox.classList.add("is-open");
            document.body.style.overflow = "hidden";
        }

        function closeLightbox() {
            if (!lightbox) return;
            lightbox.classList.remove("is-open");
            if (lbImg) lbImg.src = "";
            document.body.style.overflow = "";
        }

        if (img && lightbox && lbImg) {
            img.style.cursor = "zoom-in";
            img.addEventListener("click", (event) => {
                event.preventDefault();
                event.stopPropagation();
                openLightbox(img.src, img.alt || "Gambar Gempa", "");
            });

            if (backdrop) backdrop.addEventListener("click", closeLightbox);
            if (closeBtn) closeBtn.addEventListener("click", closeLightbox);

            document.addEventListener("keydown", (ev) => {
                if (ev.key === "Escape" && lightbox.classList.contains("is-open")) {
                    closeLightbox();
                }
            });
        }
    } catch (e) {
        console.error("Error binding gempa lightbox:", e);
    }
}

/*
|--------------------------------------------------------------------------
| SLIDER NAVIGATION
|--------------------------------------------------------------------------
*/

function bindSliderNav() {
    const prev = document.getElementById("home-slider-prev");
    const next = document.getElementById("home-slider-next");
    const outer = document.querySelector(".home-slider-track-outer");

    if (!outer) return;

    if (prev) {
        prev.addEventListener("click", () => {
            const card = outer.querySelector(".home-wilayah-card");
            if (!card) return;
            const gap = 12;
            const amount = card.offsetWidth + gap;
            outer.scrollBy({ left: -amount, behavior: "smooth" });
        });
    }

    if (next) {
        next.addEventListener("click", () => {
            const card = outer.querySelector(".home-wilayah-card");
            if (!card) return;
            const gap = 12;
            const amount = card.offsetWidth + gap;
            outer.scrollBy({ left: amount, behavior: "smooth" });
        });
    }

    // Mengizinkan scroll wheel mouse vertikal diterjemahkan ke horizontal scroll
    outer.addEventListener("wheel", (event) => {
        if (event.deltaY !== 0) {
            event.preventDefault();
            outer.scrollLeft += event.deltaY;
        }
    }, { passive: false });

    outer.addEventListener("scroll", debounce(updateSliderButtons, 50));
}

function updateSliderButtons() {
    const prev = document.getElementById("home-slider-prev");
    const next = document.getElementById("home-slider-next");
    const outer = document.querySelector(".home-slider-track-outer");

    if (!outer) return;

    const scrollLeft = outer.scrollLeft;
    const maxScroll = outer.scrollWidth - outer.clientWidth;

    if (prev) prev.disabled = scrollLeft <= 2;
    if (next) next.disabled = scrollLeft >= maxScroll - 2;
}

/*
|--------------------------------------------------------------------------
| HELPERS
|--------------------------------------------------------------------------
*/

function getTerkiniWeather(item) {
    const hariIni = item.cuaca?.[0] || [];

    if (!hariIni.length) {
        return { t: "-", weather_desc: "Tidak tersedia", image: "", local_datetime: "" };
    }

    const now = Date.now();

    return hariIni.reduce((closest, cuaca) => {
        const diffThis = Math.abs(now - new Date(cuaca.local_datetime).getTime());
        const diffClosest = Math.abs(now - new Date(closest.local_datetime).getTime());
        return diffThis < diffClosest ? cuaca : closest;
    });
}

function getDaySummary(item, dayIndex) {
    const hariData = item.cuaca?.[dayIndex] || [];

    if (!hariData.length) {
        return {
            suhuMin: "-",
            suhuMax: "-",
            huMin: "-",
            huMax: "-",
            avgAngin: "-",
            windDirection: { arrow: "", label: "" },
            kondisi: "Tidak tersedia"
        };
    }

    const suhu = hariData.map(c => c.t).filter(v => v !== null && v !== undefined);
    const hu = hariData.map(c => c.hu).filter(v => v !== null && v !== undefined);
    const windSpeed = hariData.map(c => c.ws).filter(v => v !== null && v !== undefined);
    const windDirDeg = hariData.map(c => c.wd_deg).filter(v => v !== null && v !== undefined);
    const worst = hariData.reduce((w, c) =>
        getSeverityScore(c.weather_desc) < getSeverityScore(w.weather_desc) ? c : w
    );

    const avgAngin = windSpeed.length
        ? Math.round(windSpeed.reduce((a, b) => a + b, 0) / windSpeed.length)
        : "-";

    const windDirection = windSpeed.length && windDirDeg.length
        ? (function () {
            let u = 0;
            let v = 0;

            windSpeed.forEach((speed, index) => {
                const deg = windDirDeg[index] || 0;
                const rad = deg * Math.PI / 180;
                u += -speed * Math.sin(rad);
                v += -speed * Math.cos(rad);
            });

            let avgDeg = Math.atan2(-u / windSpeed.length, -v / windSpeed.length) * 180 / Math.PI;
            if (avgDeg < 0) avgDeg += 360;

            const directions = [
                { label: "U", arrow: "↑" },
                { label: "TL", arrow: "↗" },
                { label: "T", arrow: "→" },
                { label: "TG", arrow: "↘" },
                { label: "S", arrow: "↓" },
                { label: "BD", arrow: "↙" },
                { label: "B", arrow: "←" },
                { label: "BL", arrow: "↖" }
            ];

            return directions[Math.round(avgDeg / 45) % 8];
        })()
        : { arrow: "", label: "" };

    return {
        suhuMin: suhu.length ? Math.min(...suhu) : "-",
        suhuMax: suhu.length ? Math.max(...suhu) : "-",
        huMin: hu.length ? Math.min(...hu) : "-",
        huMax: hu.length ? Math.max(...hu) : "-",
        avgAngin,
        windDirection,
        kondisi: worst.weather_desc
    };
}

function getSeverityScore(desc) {
    const key = (desc || "").toLowerCase().trim();
    return SEVERITY_MAP[key] ?? 4;
}

function getWindDirection(deg) {
    if (deg === null || deg === undefined) {
        return { arrow: "↑", label: "U" };
    }

    const directions = [
        { label: "U", arrow: "↑" },
        { label: "TL", arrow: "↗" },
        { label: "T", arrow: "→" },
        { label: "TG", arrow: "↘" },
        { label: "S", arrow: "↓" },
        { label: "BD", arrow: "↙" },
        { label: "B", arrow: "←" },
        { label: "BL", arrow: "↖" }
    ];

    return directions[Math.round(deg / 45) % 8];
}

function formatDateTime(datetime) {
    if (!datetime) return "-";
    const date = new Date(datetime);
    if (isNaN(date.getTime())) return datetime;

    return date.toLocaleDateString("id-ID", {
        day: "numeric",
        month: "long",
        year: "numeric",
        hour: "2-digit",
        minute: "2-digit"
    }) + " WIB";
}

function formatJam(datetime, timezone) {
    if (!datetime) return "- WIB";
    const date = new Date(datetime);
    if (isNaN(date.getTime())) return "- WIB";

    const jam = date.toLocaleTimeString("id-ID", {
        hour: "2-digit",
        minute: "2-digit",
        hour12: false
    });

    let tz = "WIB";
    if (timezone === "+0800") tz = "WITA";
    if (timezone === "+0900") tz = "WIT";

    return `${jam} ${tz}`;
}

function setQuickLoading(id, loading) {
    const el = document.getElementById(id);
    if (!el) return;

    if (loading) {
        el.innerHTML = `<span class="home-quick-loading">Memuat data...</span>`;
    }
}

function setQuickError(id, message) {
    const el = document.getElementById(id);
    if (!el) return;
    el.innerHTML = `<span class="home-quick-loading">${escapeHtml(message)}</span>`;
}

function escapeHtml(text) {
    const div = document.createElement("div");
    div.textContent = text ?? "";
    return div.innerHTML;
}

function debounce(fn, delay) {
    let timer;
    return (...args) => {
        clearTimeout(timer);
        timer = setTimeout(() => fn(...args), delay);
    };
}

/*
|--------------------------------------------------------------------------
| HERO CAROUSEL SLIDER (KEGIATAN TERKINI)
|--------------------------------------------------------------------------
*/
let currentHeroSlide = 0;
let heroSlideInterval = null;

function initHeroSlider() {
    const slides = document.querySelectorAll(".hero-slide");
    const dots = document.querySelectorAll(".hero-dot");
    if (!slides.length) return;

    // Otomatis mengecilkan ukuran font jika judul kepanjangan
    slides.forEach(slide => {
        const titleEl = slide.querySelector(".home-hero-title");
        if (titleEl) {
            const len = titleEl.textContent.trim().length;
            if (len > 100) {
                titleEl.classList.add("title-long");
            } else if (len > 65) {
                titleEl.classList.add("title-medium");
            }
        }
    });

    window.moveHeroSlide = (direction) => {
        clearInterval(heroSlideInterval);
        let nextIndex = currentHeroSlide + direction;
        if (nextIndex < 0) nextIndex = slides.length - 1;
        if (nextIndex >= slides.length) nextIndex = 0;
        showHeroSlide(nextIndex);
        startHeroSliderTimer();
    };

    window.setHeroSlide = (index) => {
        clearInterval(heroSlideInterval);
        showHeroSlide(index);
        startHeroSliderTimer();
    };

    function showHeroSlide(index) {
        slides.forEach((slide, i) => {
            if (i === index) {
                slide.style.opacity = "1";
                slide.style.zIndex = "2";
                slide.classList.add("active");
            } else {
                slide.style.opacity = "0";
                slide.style.zIndex = "1";
                slide.classList.remove("active");
            }
        });
        dots.forEach((dot, i) => {
            if (i === index) {
                dot.classList.add("active");
            } else {
                dot.classList.remove("active");
            }
        });
        currentHeroSlide = index;
    }

    function startHeroSliderTimer() {
        if (slides.length <= 1) return;
        heroSlideInterval = setInterval(() => {
            window.moveHeroSlide(1);
        }, 5000);
    }

    startHeroSliderTimer();
}
