<?php
/**
 * Templat PDF semua laporan (A4). PHP biasa, bukan direktif Blade, supaya bisa diuji di luar Laravel.
 *
 * @var array       $l           laporan (lihat App\Services\Laporan\LaporanBuilder)
 * @var string|null $logo        data URI logo
 * @var array       $pengaturan  Pengaturan::semua()
 */
$rata = static fn (string $r): string => $r === 'kanan' ? 'right' : ($r === 'tengah' ? 'center' : 'left');
$cetak = \App\Support\Tanggal::indo(now()) . ' ' . now()->format('H:i');
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title><?= e($l['judul']) ?></title>
<style>
@page { margin: 1.5cm 1.5cm 1.9cm 1.5cm; }
body { font-family: Helvetica, Arial, sans-serif; font-size: 9pt; color: #000; }
table.kop { border-collapse: collapse; margin-bottom: 0.3cm; }
table.kop td { padding: 0; vertical-align: middle; }
.kop-teks { font-weight: bold; font-style: italic; color: #0070C0; font-size: 8.8pt; line-height: 12pt; padding-left: 0.2cm; }
.judul { text-align: center; font-weight: bold; font-size: 12pt; margin: 0.2cm 0 0.05cm; }
.sub { text-align: center; font-size: 9pt; margin-bottom: 0.35cm; }
table.lap { border-collapse: collapse; width: 100%; font-size: 8.3pt; line-height: 1.2; }
table.lap th { background: #d9d9d9; border: 0.6pt solid #000; font-weight: bold; text-align: center; padding: 0.1cm 0.1cm; }
table.lap td { border: 0.6pt solid #000; padding: 0.07cm 0.12cm; vertical-align: top; }
.catatan { font-size: 8pt; margin-top: 0.3cm; }
.kaki { position: fixed; bottom: -1.2cm; left: 0; right: 0; font-size: 7pt; color: #666; }
</style>
</head>
<body>
<table class="kop">
    <tr>
        <td><?php if (! empty($logo)): ?><img src="<?= $logo ?>" style="height: 1.1cm" alt=""><?php endif; ?></td>
        <td class="kop-teks"><?= e($pengaturan['instansi_baris1'] ?? '') ?><br><?= e($pengaturan['instansi_baris2'] ?? '') ?></td>
    </tr>
</table>
<div class="judul"><?= e($l['judul']) ?></div>
<div class="sub"><?= e($l['subjudul']) ?></div>

<table class="lap">
    <thead>
        <tr>
        <?php foreach ($l['kolom'] as $k): ?>
            <th><?= e($k['label']) ?></th>
        <?php endforeach; ?>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($l['baris'] as $b): ?>
        <tr>
        <?php foreach ($l['kolom'] as $k): ?>
            <td style="text-align: <?= $rata($k['rata'] ?? 'kiri') ?>"><?= e(\App\Support\Angka::format($b[$k['kunci']] ?? null, $k['format'] ?? 'teks')) ?></td>
        <?php endforeach; ?>
        </tr>
    <?php endforeach; ?>
    <?php if (count($l['baris']) === 0): ?>
        <tr><td colspan="<?= count($l['kolom']) ?>" style="text-align: center">Tidak ada data pada kriteria ini.</td></tr>
    <?php endif; ?>
    </tbody>
</table>
<?php if (! empty($l['catatan'])): ?><div class="catatan"><?= e($l['catatan']) ?></div><?php endif; ?>
<div class="kaki">Dicetak dari SIMBA, <?= e($cetak) ?></div>
</body>
</html>
