<?php
/**
 * Berita Acara Serah Terima (BST) barang masuk: A4, meniru contoh BST kantor.
 * Ditulis dengan PHP biasa (bukan direktif Blade) supaya sama persis untuk tampilan cetak browser dan dompdf.
 *
 * @var array $n  data BST (lihat App\Services\BstBuilder)
 */
$tampilTombol = $tampilTombol ?? false;
$untukPdf = $untukPdf ?? false;
$tebal = static fn (string $s): string => preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', e($s)) ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>BST <?= e($n['nomor']) ?></title>
<style>
@page { size: A4 portrait; margin: 2.3cm 2.3cm 2cm 2.5cm; }
* { box-sizing: border-box; }
body { font-family: Helvetica, Arial, sans-serif; font-size: 10.5pt; line-height: 1.5; color: #000; }
.judul { text-align: center; font-weight: bold; font-size: 11.5pt; }
.nomor { text-align: center; margin-bottom: 0.75cm; }
p { margin: 0; }
.pembuka { margin-bottom: 0.35cm; }
table.blok { border-collapse: collapse; margin-left: 1.9cm; }
table.blok td { padding: 0; vertical-align: top; }
table.blok td.lbl { width: 2.3cm; }
table.blok td.sep { width: 0.65cm; }
table.blok td.val { font-weight: bold; }
.sebutan { margin-left: 1.9cm; margin-bottom: 0.45cm; }
.penyerahan { text-indent: 1.9cm; margin-bottom: 0.1cm; }
table.barang { border-collapse: collapse; width: 105%; margin-left: -0.2cm; font-size: 9pt; line-height: 1.25; }
table.barang th { background: #d9d9d9; border: 0.7pt solid #000; font-weight: bold; text-align: center; padding: 0.23cm 0.1cm; }
table.barang td { border: 0.7pt solid #000; padding: 0.17cm 0.14cm; vertical-align: middle; }
table.barang td.c { text-align: center; white-space: nowrap; }
.penutup { margin: 0.7cm 0 0 0.55cm; text-indent: 1.25cm; }
table.ttd { border-collapse: collapse; width: 100%; margin-top: 0.8cm; page-break-inside: avoid; }
table.ttd td { padding: 0; vertical-align: top; text-align: center; }
table.ttd td.kiri { width: 8.4cm; }
table.ttd td.kanan { width: 5.6cm; padding-left: 2.2cm; }
.ruang { height: 2.2cm; }
.batal { position: fixed; left: 2cm; top: 9.5cm; width: 17cm; text-align: center; font-size: 70pt; font-weight: bold; color: #d6d6d6; transform: rotate(-30deg); }
<?php if (! $untukPdf): ?>
html, body { margin: 0; padding: 0; }
.toolbar { position: fixed; top: 0; left: 0; right: 0; z-index: 10; background: #1f2937; color: #fff; padding: 8px 14px; font-size: 13px; }
.toolbar a, .toolbar button { color: #fff; background: #2563eb; border: 0; padding: 6px 12px; border-radius: 4px; text-decoration: none; margin-right: 8px; font-size: 13px; cursor: pointer; }
@media print { .toolbar { display: none; } }
@media screen { body { background: #e5e7eb; } .kertas { width: 21cm; min-height: 29.7cm; margin: 56px auto 24px; padding: 2.3cm 2.3cm 2cm 2.5cm; background: #fff; box-shadow: 0 1px 6px rgba(0,0,0,.3); } }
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
<?php if (! empty($n['dibatalkan'])): ?><div class="batal">DIBATALKAN</div><?php endif; ?>
<div class="kertas">
    <div class="judul"><?= e($n['judul']) ?></div>
    <div class="nomor">NOMOR:<?= e($n['nomor']) ?></div>

    <p class="pembuka"><?= e($n['pembuka']) ?></p>

    <table class="blok">
        <tr><td class="lbl">Nama</td><td class="sep">:</td><td class="val"><?= e($n['pihak1_nama']) ?></td></tr>
        <tr><td class="lbl">Jabatan</td><td class="sep">:</td><td class="val"><?= e($n['pihak1_jabatan']) ?></td></tr>
    </table>
    <div class="sebutan"><?= $tebal($n['sebutan1']) ?></div>

    <table class="blok">
        <tr><td class="lbl">Nama</td><td class="sep">:</td><td class="val"><?= e($n['pihak2_nama']) ?></td></tr>
        <tr><td class="lbl">Alamat</td><td class="sep">:</td><td class="val"><?= e($n['pihak2_alamat']) ?></td></tr>
        <tr><td class="lbl">Jabatan</td><td class="sep">:</td><td class="val"><?= e($n['pihak2_jabatan']) ?></td></tr>
    </table>
    <div class="sebutan"><?= $tebal($n['sebutan2']) ?></div>

    <p class="penyerahan"><?= $tebal($n['penyerahan']) ?></p>

    <table class="barang">
        <thead>
            <tr>
                <th style="width: 9%">NO</th><th style="width: 42%">Description</th><th style="width: 7%">Qty</th>
                <th style="width: 13%">Satuan</th><th style="width: 13%">Jumlah</th><th style="width: 16%">Keterangan</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($n['baris'] as $b): ?>
            <tr>
                <td class="c"><?= e($b['no']) ?></td>
                <td><?= e($b['deskripsi']) ?></td>
                <td class="c"><?= e($b['qty']) ?></td>
                <td class="c"><?= e($b['satuan']) ?></td>
                <td class="c"><?= e($b['jumlah']) ?></td>
                <td><?= e($b['keterangan']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <p class="penutup"><?= e($n['penutup']) ?></p>

    <table class="ttd">
        <tr>
            <td class="kiri"><?= e($n['ttd1']) ?></td>
            <td class="kanan"><?= e($n['ttd2']) ?><br><?= e($n['ttd2_sub']) ?></td>
        </tr>
        <tr>
            <td class="kiri"><div class="ruang"></div></td>
            <td class="kanan"><div class="ruang"></div></td>
        </tr>
        <tr>
            <td class="kiri"></td>
            <td class="kanan"><?= e($n['pihak2_nama']) ?></td>
        </tr>
    </table>
</div>
</body>
</html>
