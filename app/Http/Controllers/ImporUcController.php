<?php

namespace App\Http\Controllers;

use App\Models\ImporBaris;
use App\Models\ImporBatch;
use App\Services\ImporUcService;
use App\Support\Pesan;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class ImporUcController extends Controller
{
    public function index(): View
    {
        $batch = ImporBatch::query()->with('pembuat')->latest('id')->limit(20)->get();

        return view('impor.index', compact('batch'));
    }

    public function unggah(Request $request, ImporUcService $layanan): RedirectResponse
    {
        $request->validate([
            'berkas' => ['required', 'file', 'max:20480', function ($atribut, $nilai, $gagal) {
                if (! in_array(strtolower((string) $nilai->getClientOriginalExtension()), ['xlsx', 'csv'], true)) {
                    $gagal('Berkas harus berformat .xlsx (hasil ekspor UC dari SAKTI) atau .csv.');
                }
            }],
            'tanggal_cutoff' => ['nullable', 'date', 'before_or_equal:today'],
        ], Pesan::validasi(), ['berkas' => 'Berkas UC', 'tanggal_cutoff' => 'Tanggal cut-off']);

        $berkas = $request->file('berkas');
        try {
            $batch = $layanan->buatBatch(
                (string) $berkas->getRealPath(),
                $berkas->getClientOriginalName(),
                $request->input('tanggal_cutoff') ?: null,
                (int) $request->user()->id,
            );
        } catch (RuntimeException $e) {
            return back()->withErrors(['berkas' => $e->getMessage()]);
        }

        return redirect()->route('impor.tinjau', $batch);
    }

    public function tinjau(Request $request, ImporBatch $batch): View
    {
        $status = (string) $request->query('status', '');
        if (! in_array($status, ['bersaldo', 'siap', 'lewati', 'galat', 'semua'], true)) {
            $status = $batch->jumlah_galat > 0 ? 'galat' : 'bersaldo';
        }

        $q = ImporBaris::query()->where('impor_batch_id', $batch->id);
        if ($status === 'bersaldo') {
            $q->where('status', 'siap')->where('saldo', '>', 0);
        } elseif ($status !== 'semua') {
            $q->where('status', $status);
        }
        $baris = $q->orderBy('baris_ke')->paginate(50)->withQueryString();

        return view('impor.tinjau', compact('batch', 'baris', 'status'));
    }

    public function sahkan(Request $request, ImporBatch $batch, ImporUcService $layanan): RedirectResponse
    {
        $data = $request->validate([
            'tanggal_cutoff' => ['required', 'date', 'before_or_equal:today'],
            'konfirmasi' => ['accepted'],
        ], Pesan::validasi(), ['tanggal_cutoff' => 'Tanggal cut-off']);

        try {
            $hasil = $layanan->sahkan($batch, $data['tanggal_cutoff']);
        } catch (RuntimeException $e) {
            return back()->withErrors(['impor' => $e->getMessage()]);
        } catch (QueryException $e) {
            report($e);

            return back()->withErrors(['impor' => 'Gagal mengesahkan karena bentrok data (mis. nama barang aktif kembar). Muat ulang berkas UC lalu periksa kembali pratinjaunya.']);
        }

        return redirect()->route('barang.index')->with(
            'sukses',
            "Impor disahkan: {$hasil['barang_baru']} barang ditambahkan ke master dan {$hasil['saldo_awal']} saldo awal dicatat."
        );
    }

    public function hapus(ImporBatch $batch, ImporUcService $layanan): RedirectResponse
    {
        try {
            $layanan->hapusDraft($batch);
        } catch (RuntimeException $e) {
            return back()->withErrors(['impor' => $e->getMessage()]);
        }

        return redirect()->route('impor.index')->with('sukses', 'Draft impor dihapus.');
    }
}
