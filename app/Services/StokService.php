<?php

namespace App\Services;

use App\Exceptions\StokTidakCukup;
use App\Models\Barang;
use App\Models\MutasiStok;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * Satu-satunya pintu perubahan stok. Stok tidak pernah diedit langsung:
 * setiap perubahan adalah satu baris mutasi_stok, lalu cache barang.stok_saat_ini ikut diperbarui
 * dalam transaksi database yang sama. Semua metode wajib dipanggil di dalam DB::transaction.
 */
class StokService
{
    public const JENIS = ['saldo_awal', 'masuk', 'keluar', 'penyesuaian'];

    /**
     * Kunci baris barang (urut menurut id supaya dua transaksi tidak saling tunggu / deadlock).
     *
     * @param  array<int, int|string>  $ids
     * @return Collection<int, Barang> dikunci menurut id
     */
    public function kunci(array $ids): Collection
    {
        $this->pastikanTransaksi();
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);

        return Barang::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    /**
     * Catat satu mutasi. Jumlah bertanda: positif menambah, negatif mengurangi.
     *
     * @throws StokTidakCukup bila hasil akhir stok akan negatif
     */
    public function catat(
        Barang $barang,
        string $jenis,
        int $jumlah,
        string $tanggal,
        ?string $refTipe = null,
        ?int $refId = null,
        ?string $keterangan = null,
        ?int $membatalkanId = null,
    ): MutasiStok {
        $this->pastikanTransaksi();

        if (! in_array($jenis, self::JENIS, true)) {
            throw new InvalidArgumentException("Jenis mutasi tidak dikenal: {$jenis}");
        }
        if ($jumlah === 0) {
            throw new InvalidArgumentException('Jumlah mutasi tidak boleh nol.');
        }
        if (in_array($jenis, ['saldo_awal', 'masuk'], true) && $jumlah < 0) {
            throw new InvalidArgumentException("Mutasi {$jenis} harus bernilai positif.");
        }
        if ($jenis === 'keluar' && $jumlah > 0) {
            throw new InvalidArgumentException('Mutasi keluar harus bernilai negatif.');
        }
        // Penguncian periode (opsional): berlaku untuk semua mutasi kecuali saldo awal barang baru.
        if ($jenis !== 'saldo_awal') {
            PeriodeKunci::periksa($tanggal);
        }

        // Ambil ulang dengan kunci baris: stok yang dipakai selalu nilai terbaru, bukan salinan lama di memori.
        $terkunci = Barang::query()->whereKey($barang->getKey())->lockForUpdate()->firstOrFail();
        $baru = $terkunci->stok_saat_ini + $jumlah;
        if ($baru < 0) {
            throw new StokTidakCukup($terkunci->nama_baku, abs($jumlah), $terkunci->stok_saat_ini, $terkunci->satuan);
        }

        $mutasi = MutasiStok::query()->create([
            'barang_id' => $terkunci->id,
            'tanggal' => $tanggal,
            'jenis' => $jenis,
            'jumlah' => $jumlah,
            'ref_tipe' => $refTipe,
            'ref_id' => $refId,
            'membatalkan_id' => $membatalkanId,
            'saldo_awal_kunci' => $jenis === 'saldo_awal' ? $terkunci->id : null,
            'keterangan' => $keterangan,
            'dibuat_oleh' => Auth::id(),
            'created_at' => Carbon::now(),
        ]);

        $terkunci->stok_saat_ini = $baru;
        $terkunci->save();

        // Samakan objek milik pemanggil agar tampilan setelahnya tidak memakai angka lama.
        $barang->setRawAttributes(array_merge($barang->getAttributes(), ['stok_saat_ini' => $baru]), true);

        return $mutasi;
    }

    /**
     * Batalkan mutasi dengan membuat mutasi lawan yang menaut ke asalnya. Baris asal tidak diubah atau dihapus (BR-10).
     *
     * @throws StokTidakCukup bila pembatalan membuat stok negatif (mis. membatalkan barang masuk yang sudah diambil)
     */
    public function batalkan(MutasiStok $asal, string $alasan, ?string $tanggal = null): MutasiStok
    {
        $this->pastikanTransaksi();

        if ($asal->membatalkan_id !== null) {
            throw new LogicException('Mutasi pembatalan tidak dapat dibatalkan lagi.');
        }
        if (MutasiStok::query()->where('membatalkan_id', $asal->id)->exists()) {
            throw new LogicException('Mutasi ini sudah pernah dibatalkan.');
        }

        $barang = Barang::query()->whereKey($asal->barang_id)->lockForUpdate()->firstOrFail();

        return $this->catat(
            $barang,
            'penyesuaian',
            -1 * $asal->jumlah,
            $tanggal ?? Carbon::today()->toDateString(),
            $asal->ref_tipe,
            $asal->ref_id,
            'Pembatalan: ' . $alasan,
            $asal->id,
        );
    }

    /**
     * Pemeriksaan integritas: barang yang cache stok-nya berbeda dari jumlah seluruh mutasinya.
     *
     * @return Collection<int, object>
     */
    public function periksaIntegritas(): Collection
    {
        return DB::table('barang as b')
            ->leftJoin('mutasi_stok as m', 'm.barang_id', '=', 'b.id')
            ->select('b.id', 'b.kode', 'b.nama_baku', 'b.stok_saat_ini', DB::raw('COALESCE(SUM(m.jumlah), 0) as jumlah_mutasi'))
            ->groupBy('b.id', 'b.kode', 'b.nama_baku', 'b.stok_saat_ini')
            ->havingRaw('b.stok_saat_ini <> COALESCE(SUM(m.jumlah), 0)')
            ->get();
    }

    private function pastikanTransaksi(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('StokService harus dipanggil di dalam DB::transaction().');
        }
    }
}
