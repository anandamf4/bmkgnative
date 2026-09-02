/*
|==========================================================================
| CUACA BANDARA — METAR/SPECI & TAF
| WIJJ — Sultan Thaha, Jambi
|==========================================================================
*/

const APP_BASE_PATH = typeof BASE_PATH !== 'undefined' ? BASE_PATH : '';
const CB_API_URL = APP_BASE_PATH ? `${APP_BASE_PATH}/api/bmkg-bandara.php` : '/api/bmkg-bandara.php';
const CB_ICAO = typeof CB_DEFAULT_ICAO !== 'undefined' ? CB_DEFAULT_ICAO : 'WIJJ';

/*
|--------------------------------------------------------------------------
| INIT
|--------------------------------------------------------------------------
*/

document.addEventListener('DOMContentLoaded', () => {
    loadBandaraData();
});

/*
|--------------------------------------------------------------------------
| LOAD DATA
|--------------------------------------------------------------------------
*/

async function loadBandaraData()
{
    setStatus('connecting', 'Menghubungkan...');

    try {

        const response = await fetch(`${CB_API_URL}?icao=${encodeURIComponent(CB_ICAO)}`);
        const json = await response.json();

        if (!json.status) {
            throw new Error(json.message || 'Gagal memuat data cuaca bandara.');
        }

        const result = json.data?.result || {};

        renderStation(result);
        renderMetar(result.last_observation || '');
        renderTaf(result.last_forecast || '');

        setStatus('online', 'Data Aktif');

    } catch (error) {

        console.error(error);
        setStatus('offline', 'Gagal memuat data');

    }
}

/*
|--------------------------------------------------------------------------
| STATUS BADGE
|--------------------------------------------------------------------------
*/

function setStatus(state, text)
{
    const blip = document.getElementById('cb-status-blip');
    const label = document.getElementById('cb-status-text');

    if (!blip || !label) {
        return;
    }

    blip.classList.remove('online', 'offline');

    if (state === 'online') {
        blip.classList.add('online');
    } else if (state === 'offline') {
        blip.classList.add('offline');
    }

    label.textContent = text;
}

/*
|--------------------------------------------------------------------------
| RENDER STATION INFO
|--------------------------------------------------------------------------
*/

function renderStation(result)
{
    const nameEl = document.getElementById('cb-station-name');
    const icaoTag = document.getElementById('cb-icao-tag');
    const wmoEl = document.getElementById('cb-wmo-id');
    const coordEl = document.getElementById('cb-coord');
    const elevEl = document.getElementById('cb-elevation');
    const updatedEl = document.getElementById('cb-updated-at');

    if (nameEl) nameEl.textContent = result.station_name || 'Nama stasiun tidak tersedia';
    if (icaoTag) icaoTag.textContent = result.icao_id || CB_ICAO;
    if (wmoEl) wmoEl.textContent = result.wmo_id || '-';

    if (coordEl) {
        const lat = result.latitude ? Number(result.latitude).toFixed(4) : '-';
        const lon = result.longitude ? Number(result.longitude).toFixed(4) : '-';
        coordEl.textContent = `${lat}, ${lon}`;
    }

    if (elevEl) {
        elevEl.textContent = result.elevation ? `${result.elevation} m dpl` : '-';
    }

    if (updatedEl) {
        updatedEl.textContent = new Date().toLocaleTimeString('id-ID', {
            hour: '2-digit',
            minute: '2-digit'
        }) + ' WIB';
    }
}

/*
|--------------------------------------------------------------------------
| RENDER METAR / SPECI
|--------------------------------------------------------------------------
*/

function renderMetar(raw)
{
    const kindEl = document.getElementById('cb-metar-kind');
    const timeEl = document.getElementById('cb-metar-time');
    const rawEl = document.getElementById('cb-metar-raw');
    const decodeEl = document.getElementById('cb-metar-decode');

    if (!rawEl) {
        return;
    }

    if (!raw) {
        rawEl.innerHTML = '<span class="cb-raw-loading">Data observasi tidak tersedia.</span>';
        return;
    }

    /*
    |----------------------------------------------------------------------
    | Deteksi apakah laporan ini METAR atau SPECI dari kata pertama
    |----------------------------------------------------------------------
    */

    const isSpeci = raw.trim().toUpperCase().startsWith('SPECI');

    if (kindEl) {
        kindEl.textContent = isSpeci ? 'SPECI' : 'METAR';
    }

    rawEl.textContent = raw;

    /*
    |----------------------------------------------------------------------
    | Ambil waktu observasi dari grup DDHHMMZ, contoh: 300400Z
    |----------------------------------------------------------------------
    */

    const timeMatch = raw.match(/\b(\d{2})(\d{2})(\d{2})Z\b/);

    if (timeEl && timeMatch) {
        const [, day, hour, minute] = timeMatch;
        timeEl.textContent = `Tgl ${day}, ${hour}:${minute} UTC`;
    }

    /*
    |----------------------------------------------------------------------
    | Decode nilai-nilai penting dari kode METAR
    |----------------------------------------------------------------------
    */

    if (decodeEl) {
        decodeEl.innerHTML = decodeMetar(raw);
    }
}

function decodeMetar(raw)
{
    const items = [];

    /*
    |----------------------------------------------------------------------
    | ANGIN — contoh: 33003KT atau VRB02KT
    |----------------------------------------------------------------------
    */

    const windMatch = raw.match(/\b(\d{3}|VRB)(\d{2,3})(?:G(\d{2,3}))?KT\b/);

    if (windMatch) {
        const [, dir, speed, gust] = windMatch;
        const dirLabel = dir === 'VRB' ? 'Berubah-ubah' : `${dir}°`;
        items.push([
            'Angin',
            gust ? `${dirLabel} · ${speed}G${gust} kt` : `${dirLabel} · ${speed} kt`
        ]);
    }

    /*
    |----------------------------------------------------------------------
    | JARAK PANDANG — contoh: 9999 atau 4000
    |----------------------------------------------------------------------
    */

    const visMatch = raw.match(/\s(\d{4})\s/);

    if (visMatch) {
        const vis = visMatch[1];
        items.push([
            'Jarak Pandang',
            vis === '9999' ? '≥ 10 km' : `${(Number(vis) / 1000).toFixed(1)} km`
        ]);
    }

    /*
    |----------------------------------------------------------------------
    | SUHU / TITIK EMBUN — contoh: 31/23
    |----------------------------------------------------------------------
    */

    const tempMatch = raw.match(/\s(M?\d{2})\/(M?\d{2})\s/);

    if (tempMatch) {
        const parseTemp = (v) => v.startsWith('M') ? `-${v.slice(1)}` : v;
        items.push(['Suhu', `${parseTemp(tempMatch[1])}°C`]);
        items.push(['Titik Embun', `${parseTemp(tempMatch[2])}°C`]);
    }

    /*
    |----------------------------------------------------------------------
    | TEKANAN UDARA (QNH) — contoh: Q1011
    |----------------------------------------------------------------------
    */

    const qnhMatch = raw.match(/\bQ(\d{4})\b/);

    if (qnhMatch) {
        items.push(['Tekanan (QNH)', `${qnhMatch[1]} hPa`]);
    }

    /*
    |----------------------------------------------------------------------
    | AWAN — contoh: FEW017, SCT018, BKN, OVC
    |----------------------------------------------------------------------
    */

    const cloudMatches = [...raw.matchAll(/\b(FEW|SCT|BKN|OVC)(\d{3})\b/g)];

    if (cloudMatches.length) {

        const cloudLabels = {
            FEW: '1 - 2 Oktas',
            SCT: '3 - 4 Oktas',
            BKN: '5 - 7 Oktas',
            OVC: '8 Oktas'
        };

        const cloudText = cloudMatches
            .map(m => `${cloudLabels[m[1]] || m[1]}<br>${Number(m[2]) * 100} ft`)
            .join('<br>');

        items.push(['Awan', cloudText]);

    } else if (raw.includes('CAVOK')) {
        items.push(['Awan', 'Cerah (CAVOK)']);
    }

    if (!items.length) {
        return '';
    }

    return items.map(([label, value]) => `
        <div class="cb-decode-item">
            <span class="cb-decode-label">${label}</span>
            <span class="cb-decode-value">${value}</span>
        </div>
    `).join('');
}

/*
|--------------------------------------------------------------------------
| RENDER TAF
|--------------------------------------------------------------------------
*/

function renderTaf(raw)
{
    const timeEl = document.getElementById('cb-taf-time');
    const rawEl = document.getElementById('cb-taf-raw');

    if (!rawEl) {
        return;
    }

    if (!raw) {
        rawEl.innerHTML = '<span class="cb-raw-loading">Data prakiraan tidak tersedia.</span>';
        return;
    }

    /*
    |----------------------------------------------------------------------
    | Pisahkan tiap segmen (BECMG/TEMPO/PROB) ke baris baru agar mudah dibaca
    |----------------------------------------------------------------------
    */

    const formatted = raw
        .replace(/\|/g, '\n')
        .trim();

    rawEl.textContent = formatted;

    /*
    |----------------------------------------------------------------------
    | Ambil periode berlaku, contoh: 3000/3024
    |----------------------------------------------------------------------
    */

    const periodMatch = raw.match(/\b(\d{4})\/(\d{4})\b/);

    if (timeEl && periodMatch) {
        const [, start, end] = periodMatch;
        timeEl.textContent = `Berlaku ${start.slice(0,2)}/${start.slice(2)} – ${end.slice(0,2)}/${end.slice(2)} UTC`;
    }
}