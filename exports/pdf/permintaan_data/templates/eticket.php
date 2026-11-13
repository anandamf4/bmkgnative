<?php
/**
 * Template HTML E-Ticket Permintaan Data untuk Dompdf.
 *
 * Variabel yang tersedia (di-set oleh generate.php):
 *   $data        — array row dari tabel permintaan_data
 *   $css         — string konten eticket.css
 *   $logoBase64  — string "data:image/png;base64,..." untuk logo BMKG
 *
 * Catatan desain:
 *   - Gunakan table-based layout, BUKAN flexbox/grid (tidak didukung Dompdf).
 *   - Semua style via <style> di <head> (dimuat dari eticket.css).
 */

// Helper escape HTML
function e(string $val): string {
    return htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
}

// Normalisasi nilai dari database
$nomorTiket       = e((string)($data['nomor_tiket']          ?? '-'));
$namaLengkap      = e((string)($data['nama_lengkap']         ?? '-'));
$instansi         = e((string)($data['instansi']             ?? '-'));
$jabatan          = e((string)($data['jabatan']              ?? '-'));
$email            = e((string)($data['email']                ?? '-'));
$noHpWa           = e((string)($data['no_hp_wa']             ?? '-'));
$alamat           = e((string)($data['alamat']               ?? '-'));
$kebutuhanData    = nl2br(e((string)($data['kebutuhan_data'] ?? '-')));
$periodeWaktu     = e((string)($data['periode_waktu']        ?? '-'));
$lokasiWilayah    = e((string)($data['lokasi_wilayah']       ?? '-'));
$caraPengambilan  = e((string)($data['cara_pengambilan']     ?? '-'));
$statusPermintaan = e((string)($data['status_permintaan']    ?? 'Diterima'));
$contactPersonNumber = trim((string)($contactPersonNumber ?? ''));
$contactPersonWhatsapp = preg_replace('/\D/', '', $contactPersonNumber);
if (is_string($contactPersonWhatsapp) && str_starts_with($contactPersonWhatsapp, '0')) {
    $contactPersonWhatsapp = '62' . substr($contactPersonWhatsapp, 1);
}
$contactPersonLink = is_string($contactPersonWhatsapp) && $contactPersonWhatsapp !== ''
    ? 'https://wa.me/' . $contactPersonWhatsapp
    : '';

$suratPermohonan  = ($data['surat_permohonan'] ?? '') !== ''
    ? e(basename((string)$data['surat_permohonan']))
    : 'Terunggah';

$proposal = (isset($data['proposal']) && $data['proposal'] !== '' && $data['proposal'] !== null)
    ? e(basename((string)$data['proposal']))
    : 'Tidak ada';
$isZeroRate = (int)($data['tarif_nol_rupiah'] ?? 0) === 1;
$jenisTarif = $isZeroRate ? 'Tarif Nol Rupiah' : 'PNBP';
$suratTarifNolRupiah = (isset($data['surat_tarif_nol_rupiah']) && $data['surat_tarif_nol_rupiah'] !== '')
    ? e(basename((string)$data['surat_tarif_nol_rupiah']))
    : 'Belum tersedia';
$suratPernyataanNolRupiah = (isset($data['surat_pernyataan_nol_rupiah']) && $data['surat_pernyataan_nol_rupiah'] !== '')
    ? e(basename((string)$data['surat_pernyataan_nol_rupiah']))
    : 'Belum tersedia';
$ticketBannerClass = $isZeroRate ? 'ticket-banner ticket-banner-zero-rate' : 'ticket-banner';
$tariffClass = $isZeroRate ? 'tariff-badge tariff-badge-zero-rate' : 'tariff-badge tariff-badge-pnbp';
$pageContentClass = $isZeroRate ? 'page-content page-content-zero-rate' : 'page-content';

// Format tanggal ke Bahasa Indonesia
$tanggalPengajuan = '-';
if (!empty($data['tanggal_permintaan_data'])) {
    $ts = strtotime($data['tanggal_permintaan_data']);
    if ($ts !== false) {
        $bulanId = [
            1 => 'Januari',  2 => 'Februari', 3 => 'Maret',     4 => 'April',
            5 => 'Mei',      6 => 'Juni',      7 => 'Juli',       8 => 'Agustus',
            9 => 'September',10 => 'Oktober', 11 => 'November',  12 => 'Desember',
        ];
        $tanggalPengajuan = (int)date('d', $ts)
            . ' ' . $bulanId[(int)date('n', $ts)]
            . ' ' . date('Y', $ts);
    }
}

// Tanggal & waktu cetak
$tanggalCetak = date('d F Y, H:i');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <title>E-Ticket <?php echo $nomorTiket; ?></title>
    <style><?php echo $css; ?></style>
</head>
<body>
<div class="<?php echo $pageContentClass; ?>">
    <!-- ===== KOP SURAT (table-based untuk Dompdf) ===== -->
    <table class="kop-table">
        <tr>
            <!-- Logo -->
            <td class="kop-logo">
                <?php if ($logoBase64 !== ''): ?>
                    <img src="<?php echo $logoBase64; ?>" alt="Logo BMKG">
                <?php endif; ?>
            </td>
            <!-- Nama Instansi -->
            <td class="kop-info">
                <div class="kop-title">Badan Meteorologi, Klimatologi dan Geofisika</div>
                <div class="kop-subtitle">Stasiun Meteorologi Kelas I Sultan Thaha Jambi</div>
                <div class="kop-address">Jl. Bandara Sultan Thaha, Kota Jambi &nbsp;|&nbsp; stamet-sultan-thaha.bmkg.go.id</div>
            </td>
        </tr>
    </table>

    <!-- ===== BANNER NOMOR E-TICKET ===== -->
    <div class="<?php echo $ticketBannerClass; ?>">
        <table class="ticket-heading-table" cellpadding="0" cellspacing="0">
            <tr>
                <td class="ticket-label">Nomor E-Ticket Permintaan Data</td>
                <td class="ticket-tariff-cell"><span class="<?php echo $tariffClass; ?>"><?php echo e($jenisTarif); ?></span></td>
            </tr>
        </table>
        <div class="ticket-number"><?php echo $nomorTiket; ?></div>
        <?php if ($isZeroRate): ?>
            <div class="zero-rate-note">Permohonan ini tidak melalui tahap pembayaran PNBP.</div>
        <?php endif; ?>

        <table class="ticket-meta-table">
            <tr>
                <td>
                    <span class="meta-label">Tanggal Pengajuan</span>
                    <span class="meta-value"><?php echo $tanggalPengajuan; ?></span>
                </td>
                <td>
                    <span class="meta-label">Nama Pemohon</span>
                    <span class="meta-value"><?php echo $namaLengkap; ?></span>
                </td>
                <td>
                    <span class="meta-label">Status Permintaan</span>
                    <span class="meta-value-blue"><?php echo $statusPermintaan; ?></span>
                </td>
            </tr>
        </table>
    </div>

    <!-- ===== BAGIAN 1: INFORMASI PEMOHON ===== -->
    <div class="data-section">
        <h3 class="section-title">1. Informasi Pemohon</h3>
        <table class="data-table">
            <tr>
                <td class="col-label">Nama Lengkap</td>
                <td class="col-sep">:</td>
                <td class="col-value"><?php echo $namaLengkap; ?></td>
            </tr>
            <tr>
                <td class="col-label">Instansi / Perusahaan</td>
                <td class="col-sep">:</td>
                <td class="col-value"><?php echo $instansi; ?></td>
            </tr>
            <tr>
                <td class="col-label">Status/Jabatan</td>
                <td class="col-sep">:</td>
                <td class="col-value"><?php echo $jabatan; ?></td>
            </tr>
            <tr>
                <td class="col-label">Email</td>
                <td class="col-sep">:</td>
                <td class="col-value"><?php echo $email; ?></td>
            </tr>
            <tr>
                <td class="col-label">No. HP / Whatsapp</td>
                <td class="col-sep">:</td>
                <td class="col-value"><?php echo $noHpWa; ?></td>
            </tr>
            <tr>
                <td class="col-label">Alamat Lengkap</td>
                <td class="col-sep">:</td>
                <td class="col-value"><?php echo $alamat; ?></td>
            </tr>
        </table>
    </div>

    <!-- ===== BAGIAN 2: RINCIAN PERMINTAAN DATA ===== -->
    <div class="data-section">
        <h3 class="section-title">2. Rincian Permintaan Data</h3>
        <table class="data-table">
            <tr>
                <td class="col-label">Jenis Tarif</td>
                <td class="col-sep">:</td>
                <td class="col-value"><?php echo e($jenisTarif); ?></td>
            </tr>
            <tr>
                <td class="col-label" style="vertical-align: top;">Rincian Informasi / Jasa</td>
                <td class="col-sep" style="vertical-align: top;">:</td>
                <td class="col-value" style="vertical-align: top;"><?php echo $kebutuhanData; ?></td>
            </tr>
            <tr>
                <td class="col-label">Periode / Waktu Data</td>
                <td class="col-sep">:</td>
                <td class="col-value"><?php echo $periodeWaktu; ?></td>
            </tr>
            <tr>
                <td class="col-label">Lokasi / Wilayah</td>
                <td class="col-sep">:</td>
                <td class="col-value"><?php echo $lokasiWilayah; ?></td>
            </tr>
            <tr>
                <td class="col-label">Cara Pengambilan</td>
                <td class="col-sep">:</td>
                <td class="col-value"><?php echo $caraPengambilan; ?></td>
            </tr>
            <tr>
                <td class="col-label">Surat Permohonan</td>
                <td class="col-sep">:</td>
                <td class="col-value"><?php echo $suratPermohonan; ?></td>
            </tr>
            <tr>
                <td class="col-label">Proposal</td>
                <td class="col-sep">:</td>
                <td class="col-value"><?php echo $proposal; ?></td>
            </tr>
            <?php if ($isZeroRate): ?>
                <tr>
                    <td class="col-label">Surat Permohonan Tarif Nol Rupiah</td>
                    <td class="col-sep">:</td>
                    <td class="col-value"><?php echo $suratTarifNolRupiah; ?></td>
                </tr>
                <tr>
                    <td class="col-label">Surat Pernyataan</td>
                    <td class="col-sep">:</td>
                    <td class="col-value"><?php echo $suratPernyataanNolRupiah; ?></td>
                </tr>
            <?php endif; ?>
        </table>
    </div>

    <!-- ===== CATATAN PENTING ===== -->
    <div class="note-box">
        <strong>Catatan Penting:</strong>
        Simpan dokumen E-Ticket ini sebagai bukti pengajuan.
        Gunakan nomor <strong><?php echo $nomorTiket; ?></strong> untuk memantau
        status permintaan data Anda melalui menu
        <em>"Cek E-Tiket Permintaan"</em> pada portal resmi BMKG.
        <?php if ($isZeroRate): ?>
            Permohonan Tarif Nol Rupiah tidak melalui pembayaran PNBP. Setelah menerima data, pemohon wajib mengunggah hasil penelitian sesuai tenggat yang ditetapkan petugas.
        <?php endif; ?>
    </div>

    <?php if ($contactPersonNumber !== ''): ?>
        <div class="contact-box">
            <strong>Butuh bantuan terkait permintaan data?</strong><br>
            Hubungi contact person kami:
            <a href="<?php echo e($contactPersonLink); ?>"><?php echo e($contactPersonNumber); ?></a>
        </div>
    <?php endif; ?>

    <!-- ===== FOOTER ===== -->
    <div class="pdf-footer">
        Dicetak pada <?php echo $tanggalCetak; ?> WIB &bull; Sistem Informasi Stasiun Meteorologi Kelas I Sultan Thaha Jambi
    </div>

</div>
</body>
</html>
