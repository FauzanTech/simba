<?php

namespace App\Services;

use App\Models\Barang;
use App\Models\ImporBaris;
use App\Models\ImporBatch;
use App\Models\MutasiStok;
use App\Support\Teks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Impor UC (Bahan Opname SAKTI) sebagai modal awal: master barang + saldo awal.
 * Alurnya dua tahap: buatBatch() membaca berkas dan menampung hasilnya untuk diperiksa,
 * sahkan() baru menulis master dan buku mutasi (FR-20 sampai FR-22).
 */
class ImporUcService
{
    public function __construct(private readonly StokService $stok)
    {
    }

    public function buatBatch(string $path, string $namaFile, ?string $tanggalCutoff, int $userId): ImporBatch
    {
        $hasil = UcParser::baca($path, $namaFile);
        $baris = $hasil['baris'];
        $meta = $hasil['meta'];
        if ($baris === []) {
            throw new RuntimeException('Tidak ada baris barang yang terbaca dari berkas.');
        }
        $cutoff = $tanggalCutoff ?: ($meta['tanggal_cetak'] ?? Carbon::today()->toDateString());

        // Barang yang sudah ada di master (menurut kode SAKTI) dan yang sudah punya saldo awal.
        $ada = [];
        foreach (array_chunk(array_column($baris, 'kode'), 1000) as $potong) {
            foreach (Barang::query()->whereIn('kode', $potong)->get(['id', 'kode', 'satuan']) as $b) {
                $ada[$b->kode] = ['id' => $b->id, 'satuan' => $b->satuan];
            }
        }
        $punyaSaldo = [];
        foreach (array_chunk(array_column($ada, 'id'), 1000) as $potong) {
            $ids = MutasiStok::query()->where('jenis', 'saldo_awal')->whereIn('barang_id', $potong)->pluck('barang_id');
            foreach ($ids as $id) {
                $punyaSaldo[$id] = true;
            }
        }
        // nama_kunci => kode, untuk barang yang saat ini aktif di master
        $kunciAktifMaster = Barang::query()->where('aktif', true)->pluck('kode', 'nama_kunci')->all();

        $data = [];
        $kunciDiBerkas = [];
        $hitung = ['siap' => 0, 'lewati' => 0, 'galat' => 0, 'bersaldo' => 0, 'total' => 0];

        foreach ($baris as $r) {
            $status = 'siap';
            $pesan = $r['galat'];
            $ex = $ada[$r['kode']] ?? null;

            if ($pesan !== null) {
                $status = 'galat';
            } elseif ($ex !== null && $ex['satuan'] !== $r['satuan']) {
                $status = 'galat';
                $pesan = 'Satuan di master (' . $ex['satuan'] . ') berbeda dengan UC (' . $r['satuan'] . ').';
            } elseif ($ex !== null && isset($punyaSaldo[$ex['id']])) {
                $status = 'lewati';
                $pesan = 'Barang sudah punya saldo awal.';
            } elseif ($ex !== null && $r['saldo'] === 0) {
                $status = 'lewati';
                $pesan = 'Sudah ada di master; saldo 0 tidak perlu dicatat.';
            } elseif ($r['saldo'] > 0) {
                // Barang bersaldo akan aktif, jadi namanya tidak boleh kembar dengan barang aktif lain.
                $kunci = Teks::kunci($r['nama']);
                if (isset($kunciDiBerkas[$kunci])) {
                    $status = 'galat';
                    $pesan = 'Nama sama dengan baris ' . $kunciDiBerkas[$kunci] . ' yang juga akan aktif.';
                } elseif (isset($kunciAktifMaster[$kunci]) && $kunciAktifMaster[$kunci] !== $r['kode']) {
                    $status = 'galat';
                    $pesan = 'Nama sama dengan barang aktif di master (kode ' . $kunciAktifMaster[$kunci] . ').';
                } else {
                    $kunciDiBerkas[$kunci] = $r['baris_ke'];
                }
            }

            $hitung[$status === 'siap' ? 'siap' : ($status === 'lewati' ? 'lewati' : 'galat')]++;
            if ($status === 'siap' && $r['saldo'] > 0) {
                $hitung['bersaldo']++;
                $hitung['total'] += $r['saldo'];
            }

            $data[] = [
                'baris_ke' => $r['baris_ke'],
                'kode' => $r['kode'],
                'nama' => $r['nama'],
                'satuan' => $r['satuan'],
                'saldo' => $r['saldo'],
                'status' => $status,
                'pesan' => $pesan,
            ];
        }

        return DB::transaction(function () use ($data, $hitung, $namaFile, $cutoff, $meta, $userId, $baris) {
            $batch = ImporBatch::query()->create([
                'nama_file' => mb_substr($namaFile, 0, 255),
                'tanggal_cutoff' => $cutoff,
                'uakpb' => $meta['uakpb'] ?? null,
                'kode_uakpb' => $meta['kode_uakpb'] ?? null,
                'status' => 'draft',
                'jumlah_baris' => count($baris),
                'jumlah_siap' => $hitung['siap'],
                'jumlah_lewati' => $hitung['lewati'],
                'jumlah_galat' => $hitung['galat'],
                'jumlah_bersaldo' => $hitung['bersaldo'],
                'total_saldo' => $hitung['total'],
                'dibuat_oleh' => $userId,
            ]);

            foreach (array_chunk($data, 500) as $potong) {
                $potong = array_map(static fn (array $r) => $r + ['impor_batch_id' => $batch->id], $potong);
                ImporBaris::query()->insert($potong);
            }

            AuditService::catat('unggah', 'impor_batch', $batch->id, null, [
                'file' => $namaFile,
                'baris' => count($baris),
                'siap' => $hitung['siap'],
                'galat' => $hitung['galat'],
            ]);

            return $batch;
        });
    }

    /**
     * Tulis master barang dan saldo awal dari baris berstatus "siap". Semua-atau-tidak-sama-sekali.
     *
     * @return array{barang_baru: int, saldo_awal: int}
     */
    public function sahkan(ImporBatch $batch, string $tanggalCutoff): array
    {
        return DB::transaction(function () use ($batch, $tanggalCutoff) {
            $batch = ImporBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
            if ($batch->status !== 'draft') {
                throw new RuntimeException('Batch impor ini sudah disahkan.');
            }
            $batch->tanggal_cutoff = $tanggalCutoff;

            $dibuat = 0;
            $saldoDicatat = 0;

            ImporBaris::query()
                ->where('impor_batch_id', $batch->id)
                ->where('status', 'siap')
                ->chunkById(500, function ($potong) use ($batch, $tanggalCutoff, &$dibuat, &$saldoDicatat) {
                    $kodeSemua = $potong->pluck('kode')->all();
                    $sudahAda = Barang::query()->whereIn('kode', $kodeSemua)->pluck('id', 'kode')->all();
                    $sekarang = Carbon::now();

                    $baru = [];
                    foreach ($potong as $r) {
                        if (isset($sudahAda[$r->kode])) {
                            continue;
                        }
                        $aktif = (int) $r->saldo > 0;
                        $baru[] = [
                            'kode' => $r->kode,
                            'nama_baku' => $r->nama,
                            'nama_kunci' => $aktif ? Teks::kunci($r->nama) : null,
                            'kelompok' => substr($r->kode, 0, 7),
                            'satuan' => $r->satuan,
                            'stok_minimum' => 0,
                            'stok_saat_ini' => 0,
                            'aktif' => $aktif,
                            'created_at' => $sekarang,
                            'updated_at' => $sekarang,
                        ];
                    }
                    if ($baru !== []) {
                        Barang::query()->insert($baru);
                        $dibuat += count($baru);
                    }

                    $idPerKode = Barang::query()->whereIn('kode', $kodeSemua)->pluck('id', 'kode')->all();
                    foreach ($potong as $r) {
                        if ((int) $r->saldo <= 0) {
                            continue;
                        }
                        $barang = Barang::query()->whereKey($idPerKode[$r->kode])->lockForUpdate()->firstOrFail();
                        if (! $barang->aktif) {
                            $barang->aktif = true; // barang bersaldo harus aktif; nama_kunci diisi otomatis saat disimpan
                            $barang->save();
                        }
                        $this->stok->catat(
                            $barang,
                            'saldo_awal',
                            (int) $r->saldo,
                            $tanggalCutoff,
                            'impor_batch',
                            $batch->id,
                            'Saldo awal dari UC (Bahan Opname SAKTI)',
                        );
                        $saldoDicatat++;
                    }
                });

            $batch->status = 'disahkan';
            $batch->disahkan_oleh = Auth::id();
            $batch->disahkan_pada = Carbon::now();
            $batch->save();

            AuditService::catat('sahkan', 'impor_batch', $batch->id, null, [
                'barang_baru' => $dibuat,
                'saldo_awal' => $saldoDicatat,
                'cutoff' => $tanggalCutoff,
            ]);

            return ['barang_baru' => $dibuat, 'saldo_awal' => $saldoDicatat];
        });
    }

    public function hapusDraft(ImporBatch $batch): void
    {
        if (! $batch->draft()) {
            throw new RuntimeException('Hanya batch berstatus draft yang boleh dihapus.');
        }
        DB::transaction(function () use ($batch) {
            AuditService::catat('hapus_draft', 'impor_batch', $batch->id, ['file' => $batch->nama_file]);
            $batch->delete();
        });
    }
}
