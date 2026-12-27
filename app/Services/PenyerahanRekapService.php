<?php

namespace App\Services;

use App\Models\RekapDiserahkan;
use App\Support\Tanggal;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * BR-07 (opsional): penandaan rentang rekap pengambilan yang sudah diserahkan ke Operator SAKTI.
 *
 * Sebuah nota dianggap SUDAH DISERAHKAN bila ada penyerahan aktif yang rentangnya memuat tanggal nota dan waktu
 * penyerahannya tidak lebih awal dari waktu nota diinput. Nota yang diinput SESUDAH rentangnya diserahkan disebut
 * susulan; menandai ulang rentang yang sama menyerahkan susulannya. Karena itu rentang yang tumpang tindih boleh.
 */
class PenyerahanRekapService
{
    public function tandai(string $dari, string $sampai, ?string $catatan, int $userId): RekapDiserahkan
    {
        if ($sampai < $dari) {
            throw new LogicException('Tanggal "sampai" tidak boleh lebih awal dari "dari".');
        }

        return DB::transaction(function () use ($dari, $sampai, $catatan, $userId) {
            $belum = $this->belumDiserahkan($dari, $sampai)->count();
            $serah = RekapDiserahkan::query()->create([
                'dari' => $dari, 'sampai' => $sampai, 'catatan' => $catatan !== null && trim($catatan) !== '' ? mb_substr(trim($catatan), 0, 255) : null,
                'diserahkan_pada' => now(), 'diserahkan_oleh' => $userId,
            ]);
            AuditService::catat('tandai_serah', 'rekap_diserahkan', $serah->id, null, [
                'dari' => $dari, 'sampai' => $sampai, 'nota_ikut_diserahkan' => $belum, 'catatan' => $serah->catatan,
            ]);

            return $serah;
        });
    }

    public function batalkan(RekapDiserahkan $serah, string $alasan, int $userId): void
    {
        DB::transaction(function () use ($serah, $alasan, $userId) {
            $terkunci = RekapDiserahkan::query()->whereKey($serah->id)->lockForUpdate()->firstOrFail();
            if ($terkunci->dibatalkan()) {
                throw new LogicException('Penandaan ini sudah dibatalkan.');
            }
            $terkunci->update(['dibatalkan_pada' => now(), 'dibatalkan_oleh' => $userId, 'alasan_batal' => mb_substr(trim($alasan), 0, 255)]);
            AuditService::catat('batal_serah', 'rekap_diserahkan', $terkunci->id, [
                'dari' => $terkunci->dari->toDateString(), 'sampai' => $terkunci->sampai->toDateString(),
            ], null, trim($alasan));
        });
    }

    /** Nota terbit pada rentang yang belum tercakup penyerahan aktif mana pun (belum pernah diserahkan, atau susulan). */
    public function belumDiserahkan(?string $dari = null, ?string $sampai = null): Collection
    {
        return $this->kueriBelum($dari, $sampai)->get();
    }

    /** Subhimpunan "belum diserahkan" yang tanggalnya ada di dalam rentang penyerahan aktif: diinput sesudah diserahkan. */
    public function susulan(?string $dari = null, ?string $sampai = null): Collection
    {
        return $this->kueriBelum($dari, $sampai)->whereExists(function (Builder $q) {
            $q->select(DB::raw(1))->from('rekap_diserahkan as h')->whereNull('h.dibatalkan_pada')
                ->whereColumn('h.dari', '<=', 'k.tanggal')->whereColumn('h.sampai', '>=', 'k.tanggal');
        })->get();
    }

    /** @return array{belum: int, susulan: Collection, riwayat: Collection} */
    public function ringkasan(string $dari, string $sampai): array
    {
        return [
            'belum' => $this->belumDiserahkan($dari, $sampai)->count(),
            'susulan' => $this->susulan($dari, $sampai),
            'riwayat' => RekapDiserahkan::query()->with(['penyerah', 'pembatal'])->latest('id')->limit(10)->get(),
        ];
    }

    public function jumlahSusulan(): int
    {
        return $this->susulan()->count();
    }

    private function kueriBelum(?string $dari, ?string $sampai): Builder
    {
        $q = DB::table('barang_keluar as k')->where('k.status', 'terbit')
            ->whereNotExists(function (Builder $s) {
                $s->select(DB::raw(1))->from('rekap_diserahkan as h')->whereNull('h.dibatalkan_pada')
                    ->whereColumn('h.dari', '<=', 'k.tanggal')->whereColumn('h.sampai', '>=', 'k.tanggal')
                    ->whereColumn('h.diserahkan_pada', '>=', 'k.created_at');
            })
            ->orderBy('k.tanggal')->orderBy('k.id')
            ->select(['k.id', 'k.nomor', 'k.tanggal', 'k.created_at']);
        if ($dari !== null) {
            $q->where('k.tanggal', '>=', $dari);
        }
        if ($sampai !== null) {
            $q->where('k.tanggal', '<=', $sampai);
        }

        return $q;
    }

    public static function teksRentang(RekapDiserahkan $r): string
    {
        return Tanggal::pendek($r->dari) . ' s.d. ' . Tanggal::pendek($r->sampai);
    }
}
