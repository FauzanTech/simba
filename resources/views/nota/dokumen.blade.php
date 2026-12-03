<?php
/**
 * Nota Pengambilan Barang: dokumen A4 yang meniru formulir NOTA_PENGAMBILAN_BARANG_PERSEDIAAN_2026.docx.
 * Ditulis dengan PHP biasa (bukan direktif Blade) supaya sama persis untuk tampilan cetak browser dan dompdf.
 *
 * @var array $n  data nota (lihat App\Services\NotaBuilder)
 */
$tampilTombol = $tampilTombol ?? false;
$untukPdf = $untukPdf ?? false; // dompdf tidak boleh memuat gaya layar (pratinjau browser)
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Nota Pengambilan Barang <?= e($n['nomor']) ?></title>
<style>
@page { size: A4 portrait; margin: 0; }
* { box-sizing: border-box; }
html, body { margin: 0; padding: 0; }
body { font-family: "Times New Roman", Times, serif; font-size: 10pt; color: #000; }
.abs { position: absolute; }
.kop-logo { left: 2.6cm; top: 0.85cm; }
.kop-logo img { height: 1.15cm; }
.kop-teks { font-family: Helvetica, Arial, sans-serif; font-weight: bold; font-style: italic; color: #0070C0; font-size: 8.8pt; line-height: 12pt; white-space: nowrap; }
.unit { left: 12.1cm; top: 2.74cm; font-weight: bold; white-space: nowrap; }
.judul { left: 6.35cm; top: 3.5cm; font-weight: bold; white-space: nowrap; }
.permintaan { left: 11.9cm; top: 3.92cm; font-weight: bold; white-space: nowrap; }
.isi { left: 2.38cm; top: 4.64cm; width: 16.26cm; }
table.daftar { border-collapse: collapse; width: 16.26cm; }
table.daftar th, table.daftar td { border: 0.6pt solid #000; padding: 0 0.12cm; font-size: 10pt; vertical-align: middle; }
table.daftar th { font-weight: bold; text-align: center; height: 0.57cm; }
table.daftar tr.nomor th { font-size: 9pt; height: 0.54cm; }
table.daftar td { height: 0.715cm; line-height: 11pt; }
table.daftar tr.r1 td { height: 0.53cm; }
td.c { text-align: center; }
td.no { font-size: 11pt; padding-left: 0.38cm; }
.tgl { margin-left: 9.8cm; margin-top: 1.07cm; font-size: 11pt; font-weight: bold; white-space: nowrap; }
table.ttd { border-collapse: collapse; width: 16.26cm; margin-top: 0.19cm; }
table.ttd td { border: 0; vertical-align: top; text-align: left; font-weight: bold; font-size: 11pt; padding: 0; }
table.ttd td.kiri { width: 8.63cm; padding-left: 2.45cm; }
table.ttd td.kanan { width: 5.18cm; }
.judul-ttd { width: 3.6cm; text-align: center; line-height: 15.3pt; }
.ruang { height: 1.62cm; }
.nama { font-weight: normal; font-family: Helvetica, Arial, sans-serif; font-size: 9pt; }
.nip { font-weight: normal; font-family: Helvetica, Arial, sans-serif; font-size: 9pt; margin-top: 0.1cm; }
.nomor-dok { left: 2.38cm; bottom: 1.1cm; font-family: Helvetica, Arial, sans-serif; font-size: 7pt; color: #666; }
.batal { left: 2.5cm; top: 10cm; width: 16cm; text-align: center; font-family: Helvetica, Arial, sans-serif; font-size: 64pt; font-weight: bold; color: #d0d0d0; transform: rotate(-30deg); }
.kertas { position: relative; width: 21cm; height: 29.5cm; overflow: hidden; }
<?php if (! $untukPdf): ?>
.toolbar { position: fixed; top: 0; left: 0; right: 0; z-index: 10; background: #1f2937; color: #fff; padding: 8px 14px; font-family: Helvetica, Arial, sans-serif; font-size: 13px; }
.toolbar a, .toolbar button { color: #fff; background: #2563eb; border: 0; padding: 6px 12px; border-radius: 4px; text-decoration: none; margin-right: 8px; font-size: 13px; cursor: pointer; }
@media print { .toolbar { display: none; } }
@media screen { body { background: #e5e7eb; } .kertas { margin: 56px auto 24px; background: #fff; box-shadow: 0 1px 6px rgba(0,0,0,.3); } }
<?php endif; ?>
</style>
</head>
<body>
<?php if ($tampilTombol && ! $untukPdf): ?>
<div class="toolbar">
    <button type="button" onclick="window.print()">Cetak</button>
    <a href="<?= e($n['url_pdf'] ?? '#') ?>">Unduh PDF</a>
    <a href="<?= e($n['url_kembali'] ?? '#') ?>" style="background:#4b5563">Kembali</a>
</div>
<?php endif; ?>
<div class="kertas">
    <div class="abs kop-logo"><?php if (! empty($n['logo'])): ?><img src="<?= $n['logo'] ?>" alt=""><?php endif; ?></div>
    <div class="abs kop-teks" style="left: 4.45cm; top: 0.95cm;"><?= e($n['kop1']) ?></div>
    <div class="abs kop-teks" style="left: 4.35cm; top: 1.39cm;"><?= e($n['kop2']) ?></div>

    <div class="abs unit">Unit Kerja : <span style="font-weight: normal;"><?= e($n['unit_kerja']) ?></span></div>
    <div class="abs judul">NOTA PENGAMBILAN BARANG</div>
    <div class="abs permintaan">Permintaan ATK/ARK : <span style="font-weight: normal;"><?= e($n['permintaan']) ?></span></div>

    <?php if (! empty($n['dibatalkan'])): ?><div class="abs batal">DIBATALKAN</div><?php endif; ?>

    <div class="abs isi">
        <table class="daftar">
            <colgroup>
                <col style="width: 0.96cm"><col style="width: 6.79cm"><col style="width: 2.0cm"><col style="width: 2.25cm"><col style="width: 4.26cm">
            </colgroup>
            <tr>
                <th style="width: 0.69cm">No</th><th style="width: 6.52cm">Uraian/Nama Barang</th><th style="width: 1.73cm">Jumlah</th><th style="width: 1.98cm">Satuan</th><th style="width: 3.99cm">Keterangan</th>
            </tr>
            <tr class="nomor">
                <th>(1)</th><th>(2)</th><th>(3)</th><th>(4)</th><th>(5)</th>
            </tr>
            <?php foreach ($n['baris'] as $i => $b): ?>
            <tr<?= $i === 0 ? ' class="r1"' : '' ?>>
                <td class="no"><?= e($b['no']) ?></td>
                <td><?= e($b['nama']) ?></td>
                <td class="c"><?= e($b['jumlah']) ?></td>
                <td class="c"><?= e($b['satuan']) ?></td>
                <td><?= e($b['keterangan']) ?></td>
            </tr>
            <?php endforeach; ?>
        </table>

        <div class="tgl"><?= e($n['kota']) ?>, <?= e($n['tanggal']) ?></div>
        <table class="ttd">
            <tr>
                <td class="kiri">Administrator Gudang</td>
                <td class="kanan"><div class="judul-ttd">Penanggung Jawab/<br>Yang Menerima</div></td>
            </tr>
            <tr>
                <td class="kiri"><div class="ruang"></div></td>
                <td class="kanan"><div class="ruang"></div></td>
            </tr>
            <tr>
                <td class="kiri"><div class="nama"><?= e($n['admin_nama'] !== '' ? $n['admin_nama'] : '………………………………') ?></div><div class="nip">NIP. <?= e($n['admin_nip']) ?></div></td>
                <td class="kanan"><div class="nama"><?= e($n['penerima_nama'] !== '' ? $n['penerima_nama'] : '………………………………') ?></div><div class="nip">NIP. <?= e($n['penerima_nip']) ?></div></td>
            </tr>
        </table>
    </div>

    <?php if (! empty($n['tampilkan_nomor'])): ?>
    <div class="abs nomor-dok">No. dokumen: <?= e($n['nomor']) ?> &middot; dicetak dari SIMBA</div>
    <?php endif; ?>
</div>
</body>
</html>
