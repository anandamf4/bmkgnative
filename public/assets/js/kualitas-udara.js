/*
|==========================================================================
| KUALITAS UDARA — PM2.5
| Canvas bar chart custom + auto-refresh mendeteksi perubahan cache API
|==========================================================================
*/

/*
|--------------------------------------------------------------------------
| KONFIGURASI
|--------------------------------------------------------------------------
*/

const APP_BASE_PATH = typeof BASE_PATH !== 'undefined' ? BASE_PATH : '';
const KUALITAS_POLLUTANT_API = APP_BASE_PATH ? `${APP_BASE_PATH}/api/bmkg-pm25.php` : '/api/bmkg-pm25.php';

const KUALITAS_CITIES = [
    { label: 'Kota Jambi', file: 'pm25_jm3.xml' },
    { label: 'Muaro Jambi', file: 'pm25_jm4.xml' }
];

// Interval polling untuk mendeteksi perubahan cache (5 menit)
const REFRESH_INTERVAL_MS = 5 * 60 * 1000;

/*
|--------------------------------------------------------------------------
| STATE
|--------------------------------------------------------------------------
*/

let currentCity = KUALITAS_CITIES[0];
let lastDataHash = '';
let refreshTimer = null;
let chartData = [];
let chartHoverIndex = -1;

/*
|--------------------------------------------------------------------------
| KATEGORI PM2.5
|--------------------------------------------------------------------------
*/

const CATEGORY_COLORS = {
    'baik': '#16a34a',
    'sedang': '#2563eb',
    'tidak-sehat': '#d97706',
    'sangat-tidak-sehat': '#dc2626',
    'berbahaya': '#6b21a8'
};

function getAirQualityCategory(value)
{
    if (value === null || Number.isNaN(value)) {
        return { label: 'Tidak tersedia', class: '' };
    }
    if (value <= 15.5) {
        return { label: 'Baik', class: 'baik' };
    }
    if (value <= 55.4) {
        return { label: 'Sedang', class: 'sedang' };
    }
    if (value <= 150.4) {
        return { label: 'Tidak Sehat', class: 'tidak-sehat' };
    }
    if (value <= 250.4) {
        return { label: 'Sangat Tidak Sehat', class: 'sangat-tidak-sehat' };
    }
    return { label: 'Berbahaya', class: 'berbahaya' };
}

/*
|--------------------------------------------------------------------------
| GAUGE PERCENTAGE — skala PM2.5 0-250+ dipetakan ke 0-100%
|--------------------------------------------------------------------------
*/

function getGaugePercent(value)
{
    if (value === null || Number.isNaN(value)) {
        return 0;
    }
    const capped = Math.min(value, 250);
    return Math.round((capped / 250) * 100);
}

/*
|--------------------------------------------------------------------------
| RENDER HERO + META
|--------------------------------------------------------------------------
*/

function renderSummary(data, cityLabel)
{
    const updatedAt = document.getElementById('kualitas-updated-at');
    const valueEl = document.getElementById('kualitas-value');
    const locationEl = document.getElementById('kualitas-location');
    const categoryEl = document.getElementById('kualitas-category');
    const statusEl = document.getElementById('kualitas-status');
    const gaugeRing = document.getElementById('ku-gauge-ring');

    if (!updatedAt || !valueEl || !locationEl || !categoryEl || !statusEl || !gaugeRing) {
        return;
    }

    const latest = Array.isArray(data.data) && data.data.length > 0
        ? data.data[data.data.length - 1]
        : null;

    const pm25 = latest?.PM25 !== undefined ? Number(latest.PM25) : null;
    const jam = latest?.JAM ?? '-';
    const formattedJam = String(jam).padStart(2, '0');
    const category = getAirQualityCategory(pm25);

    updatedAt.textContent = data.tanggal ? `${data.tanggal} ${formattedJam}:00 WIB` : '-';
    valueEl.textContent = pm25 !== null && !Number.isNaN(pm25) ? pm25.toFixed(1) : '–';
    locationEl.textContent = `di ${cityLabel}`;
    categoryEl.textContent = category.label;
    statusEl.textContent = category.label;

    const color = CATEGORY_COLORS[category.class] || '#4ade80';
    const pct = getGaugePercent(pm25);

    gaugeRing.style.setProperty('--gauge-color', color);
    gaugeRing.style.setProperty('--pct', String(pct));
}

/*
|--------------------------------------------------------------------------
| CANVAS BAR CHART
|--------------------------------------------------------------------------
*/

function getCanvasContext()
{
    const canvas = document.getElementById('kualitas-chart-canvas');
    if (!canvas) {
        return null;
    }

    const wrapper = canvas.parentElement;
    const dpr = window.devicePixelRatio || 1;

    const width = wrapper.clientWidth;
    const height = wrapper.clientHeight;

    canvas.width = width * dpr;
    canvas.height = height * dpr;

    const ctx = canvas.getContext('2d');
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);

    return { ctx, width, height, canvas };
}

function drawChart()
{
    const setup = getCanvasContext();
    const emptyEl = document.getElementById('ku-chart-empty');

    if (!setup) {
        return;
    }

    const { ctx, width, height } = setup;

    ctx.clearRect(0, 0, width, height);

    if (!chartData.length) {
        if (emptyEl) {
            emptyEl.hidden = false;
            emptyEl.style.display = 'flex';
        }
        return;
    }

    if (emptyEl) {
        emptyEl.hidden = true;
        emptyEl.style.display = 'none';
    }

            const paddingLeft = 64;
            const paddingRight = 24;
            const paddingTop = 16;
            const paddingBottom = 48;

    const plotWidth = width - paddingLeft - paddingRight;
    const plotHeight = height - paddingTop - paddingBottom;

    const values = chartData.map(d => Number(d.PM25) || 0);
    const maxValue = Math.max(...values, 15.5) * 1.15;

    /*
    |----------------------------------------------------------------------
    | Grid horizontal + label sumbu Y
    |----------------------------------------------------------------------
    */

    ctx.strokeStyle = '#eef2f8';
    ctx.lineWidth = 1;
    ctx.fillStyle = '#8592a6';
    ctx.font = '11px Arial, sans-serif';
    ctx.textAlign = 'right';
    ctx.textBaseline = 'middle';

    const gridLines = 4;
    for (let i = 0; i <= gridLines; i++) {
        const y = paddingTop + (plotHeight / gridLines) * i;
        const value = maxValue - (maxValue / gridLines) * i;

        ctx.beginPath();
        ctx.moveTo(paddingLeft, y);
        ctx.lineTo(width - paddingRight, y);
        ctx.stroke();

        ctx.fillText(value.toFixed(0), paddingLeft - 8, y);
    }

    /*
    |----------------------------------------------------------------------
    | Batang PM2.5
    |----------------------------------------------------------------------
    */

    const barCount = chartData.length;
    const gap = Math.max(4, plotWidth / barCount * 0.28);
    const barWidth = (plotWidth - gap * (barCount - 1)) / barCount;

    chartData.forEach((item, index) => {

        const value = Number(item.PM25) || 0;
        const category = getAirQualityCategory(value);
        const color = CATEGORY_COLORS[category.class] || '#94a3b8';

        const barHeight = Math.max(2, (value / maxValue) * plotHeight);
        const x = paddingLeft + index * (barWidth + gap);
        const y = paddingTop + plotHeight - barHeight;

        const isHovered = index === chartHoverIndex;

        ctx.fillStyle = isHovered ? shadeColor(color, -12) : color;

        drawRoundedRect(ctx, x, y, barWidth, barHeight, 4);
        ctx.fill();

        /*
        |------------------------------------------------------------------
        | Label jam di sumbu X (setiap beberapa batang agar tidak padat)
        |------------------------------------------------------------------
        */

        const labelStep = barCount > 16 ? 3 : (barCount > 10 ? 2 : 1);

        if (index % labelStep === 0) {
            ctx.fillStyle = '#8592a6';
            ctx.font = '10px Arial, sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'top';
            ctx.fillText(
                `${String(item.JAM).padStart(2, '0')}`,
                x + barWidth / 2,
                paddingTop + plotHeight + 8
            );
        }

    });
}

function drawRoundedRect(ctx, x, y, w, h, r)
{
    const radius = Math.min(r, w / 2, h);
    ctx.beginPath();
    ctx.moveTo(x, y + h);
    ctx.lineTo(x, y + radius);
    ctx.arcTo(x, y, x + radius, y, radius);
    ctx.lineTo(x + w - radius, y);
    ctx.arcTo(x + w, y, x + w, y + radius, radius);
    ctx.lineTo(x + w, y + h);
    ctx.closePath();
}

function shadeColor(hex, percent)
{
    const num = parseInt(hex.replace('#', ''), 16);
    const amt = Math.round(2.55 * percent);
    const r = Math.max(0, Math.min(255, (num >> 16) + amt));
    const g = Math.max(0, Math.min(255, ((num >> 8) & 0x00FF) + amt));
    const b = Math.max(0, Math.min(255, (num & 0x0000FF) + amt));
    return `#${(0x1000000 + r * 0x10000 + g * 0x100 + b).toString(16).slice(1)}`;
}

/*
|--------------------------------------------------------------------------
| HOVER / TOOLTIP INTERACTION
|--------------------------------------------------------------------------
*/

function bindChartInteraction()
{
    const canvas = document.getElementById('kualitas-chart-canvas');
    const tooltip = document.getElementById('ku-chart-tooltip');

    if (!canvas || !tooltip) {
        return;
    }

    canvas.addEventListener('mousemove', (event) => {

        if (!chartData.length) {
            return;
        }

        const rect = canvas.getBoundingClientRect();
        const x = event.clientX - rect.left;
        const y = event.clientY - rect.top;

            const paddingLeft = 64;
            const paddingRight = 24;
        const plotWidth = rect.width - paddingLeft - paddingRight;

        const barCount = chartData.length;
        const gap = Math.max(4, plotWidth / barCount * 0.28);
        const barWidth = (plotWidth - gap * (barCount - 1)) / barCount;

        let index = Math.floor((x - paddingLeft) / (barWidth + gap));
        index = Math.max(0, Math.min(barCount - 1, index));

        if (x < paddingLeft || x > rect.width - paddingRight) {
            hideTooltip();
            return;
        }

        if (index !== chartHoverIndex) {
            chartHoverIndex = index;
            drawChart();
        }

        const item = chartData[index];
        const value = Number(item.PM25);
        const category = getAirQualityCategory(value);

        tooltip.hidden = false;
        tooltip.innerHTML = `
            <strong>${String(item.JAM).padStart(2, '0')}:00 WIB</strong>
            ${isNaN(value) ? '-' : value.toFixed(1)} µg/m³ &middot; ${category.label}
        `;
        tooltip.style.left = `${x}px`;
        tooltip.style.top = `${y}px`;

    });

    canvas.addEventListener('mouseleave', hideTooltip);

    function hideTooltip()
    {
        tooltip.hidden = true;
        if (chartHoverIndex !== -1) {
            chartHoverIndex = -1;
            drawChart();
        }
    }
}

/*
|--------------------------------------------------------------------------
| RESIZE HANDLING
|--------------------------------------------------------------------------
*/

let resizeTimeout = null;

window.addEventListener('resize', () => {
    clearTimeout(resizeTimeout);
    resizeTimeout = setTimeout(drawChart, 150);
});

/*
|--------------------------------------------------------------------------
| LOAD DATA
|--------------------------------------------------------------------------
*/

function setLoadingState(loading)
{
    const statusEl = document.getElementById('kualitas-status');
    if (!statusEl || !loading) {
        return;
    }
    statusEl.textContent = 'Memuat data...';
}

async function loadCityData(city, options = {})
{
    const { silent = false } = options;

    if (!silent) {
        setLoadingState(true);
    }

    try {

        const response = await fetch(`${KUALITAS_POLLUTANT_API}?file=${encodeURIComponent(city.file)}`);

        if (!response.ok) {
            throw new Error('Gagal memuat data kualitas udara.');
        }

        const json = await response.json();

        if (!json.status || !json.data || !json.data.pm25) {
            throw new Error(json.message || 'Data tidak tersedia.');
        }

        /*
        |--------------------------------------------------------------
        | Bandingkan hash data — hanya re-render jika benar-benar berubah
        | (mendeteksi update cache API tanpa perlu reload halaman)
        |--------------------------------------------------------------
        */

        const rawString = JSON.stringify(json.data.pm25);

        if (rawString === lastDataHash && silent) {
            return;
        }

        lastDataHash = rawString;

        renderSummary(json.data.pm25, city.label);

        chartData = Array.isArray(json.data.pm25.data) ? json.data.pm25.data : [];
        chartHoverIndex = -1;
        drawChart();

    } catch (error) {

        const statusEl = document.getElementById('kualitas-status');
        if (statusEl) {
            statusEl.textContent = 'Gagal memuat data.';
        }
        console.error(error);

    }
}

/*
|--------------------------------------------------------------------------
| AUTO-REFRESH — polling berkala untuk menangkap update cache API
|--------------------------------------------------------------------------
*/

function startAutoRefresh()
{
    if (refreshTimer) {
        clearInterval(refreshTimer);
    }

    refreshTimer = setInterval(() => {
        loadCityData(currentCity, { silent: true });
    }, REFRESH_INTERVAL_MS);
}

/*
|--------------------------------------------------------------------------
| INIT
|--------------------------------------------------------------------------
*/

function initKualitasUdaraPage()
{
    const select = document.getElementById('kualitas-city-select');

    bindChartInteraction();

    if (select) {
        select.addEventListener('change', () => {

            const selected = KUALITAS_CITIES.find(city => city.file === select.value);

            if (selected) {
                currentCity = selected;
                lastDataHash = '';
                loadCityData(selected);
            }

        });
    }

    loadCityData(currentCity);
    startAutoRefresh();

    /*
    |----------------------------------------------------------------------
    | Refresh langsung saat tab kembali aktif (misal user balik dari tab lain)
    |----------------------------------------------------------------------
    */

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            loadCityData(currentCity, { silent: true });
        }
    });
}

document.addEventListener('DOMContentLoaded', initKualitasUdaraPage);