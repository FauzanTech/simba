<?php

namespace App\Http\Controllers;

use App\Models\Rekonsiliasi;
use App\Models\RekonsiliasiBaris;
use App\Services\AuditService;
use App\Services\Laporan\Ekspor;
use App\Services\Laporan\LaporanBuilder;
use App\Services\RekonsiliasiService;
use App\Support\Pesan;
use App\Support\Teks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class RekonsiliasiController extends Controller
{
    public function __construct(private readonly LaporanBuilder $laporan)
    {
    }

    public function index(): View
    {
        $daftar = Rekonsiliasi::query()->with('pembuat')->latest('id')->limit(30)->get();

        return view('rekonsiliasi.index', compact('daftar'));
    }

    public function unggah(Request $request, RekonsiliasiService $layanan): RedirectResponse
    {
        $request->validate([
            'berkas' => ['required', 'file', 'max:20480', function ($atribut, $nilai, $gagal) {
                if (strtolower((string) $nilai->getClientOriginalExtension()) !== 'xlsx') {
                    $gagal('Berkas harus berformat .xlsx (hasil ekspor UC dari SAKTI).');
                }
            }],
            'tanggal_acuan' => ['nullable', 'date', 'before_or_equal:today'],
        ], Pesan::validasi(), ['berkas' => 'Berkas UC', 'tanggal_acuan' => 'Tanggal acuan']);

        $berkas = $request->file('berkas');
        try {
            $rekon = $layanan->buat(
                (string) $berkas->getRealPath(),
                $berkas->getClientOriginalName(),
                $request->input('tanggal_acuan') ?: null,
                (int) $request->user()->id,
            );
        } catch (RuntimeException $e) {
            return back()->withErrors(['berkas' => $e->getMessage()]);
        }

        return redirect()->route('rekon.show', $rekon);
    }

    public function show(Request $request, Rekonsiliasi $rekon): View
    {
        // Urutan kunci = urutan tingkat perhatian; tab bawaan adalah yang pertama berisi.
        $hitung = [
            'selisih' => $rekon->jumlah_selisih,
            'satuan_beda' => $rekon->jumlah_satuan_beda,
            'hanya_sakti' => $rekon->jumlah_hanya_sakti,
            'hanya_simba' => $rekon->jumlah_hanya_simba,
            'cocok' => $rekon->jumlah_cocok,
        ];

        $status = (string) $request->query('status', '');
        if (! array_key_exists($status, $hitung) && $status !== 'semua') {
            $status = 'cocok';
            foreach ($hitung as $kunci => $n) {
                if ($n > 0) {
                    $status = $kunci;
                    break;
                }
            }
        }

        $q = RekonsiliasiBaris::query()->where('rekonsiliasi_id', $rekon->id);
        if ($status !== 'semua') {
            $q->where('status', $status);
        }
        $baris = $q->orderBy('id')->paginate(50)->withQueryString();

        return view('rekonsiliasi.show', compact('rekon', 'baris', 'status', 'hitung'));
    }

    public function catatan(Request $request, Rekonsiliasi $rekon): RedirectResponse
    {
        if ($rekon->selesai()) {
            return back()->with('galat', 'Rekonsiliasi sudah diselesaikan; catatan tidak bisa diubah lagi.');
        }
        $request->validate([
            'catatan' => ['nullable', 'array'],
            'catatan.*' => ['nullable', 'string', 'max:255'],
        ], Pesan::validasi(), ['catatan.*' => 'Catatan']);

        $input = (array) $request->input('catatan', []);
        $ada = RekonsiliasiBaris::query()->where('rekonsiliasi_id', $rekon->id)
            ->whereIn('id', array_map('intval', array_keys($input)))->get()->keyBy('id');

        $diubah = 0;
        foreach ($input as $id => $teks) {
            $baris = $ada->get((int) $id);
            if ($baris === null) {
                continue;
            }
            $baru = Teks::bersih((string) ($teks ?? ''));
            $baru = $baru === '' ? null : $baru;
            if ($baru !== $baris->catatan) {
                $baris->catatan = $baru;
                $baris->save();
                $diubah++;
            }
        }
        AuditService::catat('catatan', 'rekonsiliasi', $rekon->id, null, ['baris_diubah' => $diubah]);

        return back()->with('sukses', "{$diubah} catatan disimpan.");
    }

    public function selesai(Request $request, Rekonsiliasi $rekon): RedirectResponse
    {
        if ($rekon->selesai()) {
            return back();
        }
        $rekon->status = 'selesai';
        $rekon->diselesaikan_oleh = $request->user()->id;
        $rekon->diselesaikan_pada = Carbon::now();
        $rekon->save();
        AuditService::catat('selesai', 'rekonsiliasi', $rekon->id, ['status' => 'draft'], ['status' => 'selesai']);

        return back()->with('sukses', 'Rekonsiliasi diselesaikan. Hasilnya terkunci dan bisa diunduh sebagai Excel atau PDF.');
    }

    public function hapus(Rekonsiliasi $rekon): RedirectResponse
    {
        if ($rekon->selesai()) {
            return back()->with('galat', 'Rekonsiliasi yang sudah selesai tidak boleh dihapus.');
        }
        AuditService::catat('hapus_draft', 'rekonsiliasi', $rekon->id, ['tanggal_acuan' => $rekon->tanggal_acuan->toDateString(), 'file' => $rekon->nama_file]);
        $rekon->delete();

        return redirect()->route('rekon.index')->with('sukses', 'Draft rekonsiliasi dihapus.');
    }

    public function excel(Rekonsiliasi $rekon): Response
    {
        return Ekspor::excel($this->laporan->hasilRekonsiliasi($rekon), 'rekonsiliasi-' . $rekon->tanggal_acuan->format('Y-m-d'));
    }

    public function pdf(Request $request, Rekonsiliasi $rekon): Response
    {
        return Ekspor::pdf($this->laporan->hasilRekonsiliasi($rekon), 'rekonsiliasi-' . $rekon->tanggal_acuan->format('Y-m-d'), $request->boolean('unduh'));
    }
}
