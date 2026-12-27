<?php

namespace App\Http\Controllers;

use App\Models\RekapDiserahkan;
use App\Services\PenyerahanRekapService;
use App\Support\Pesan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use LogicException;

/** BR-07 (opsional): tandai rentang rekap pengambilan yang sudah diserahkan ke Operator SAKTI. */
class PenyerahanRekapController extends Controller
{
    public function __construct(private readonly PenyerahanRekapService $layanan)
    {
    }

    public function simpan(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'dari' => ['required', 'date_format:Y-m-d'],
            'sampai' => ['required', 'date_format:Y-m-d', 'after_or_equal:dari', 'before_or_equal:today'],
            'catatan' => ['nullable', 'string', 'max:255'],
            'mode' => ['nullable', 'in:barang,penerima,rinci'],
        ], Pesan::validasi(), ['dari' => 'Dari', 'sampai' => 'Sampai', 'catatan' => 'Catatan']);

        $serah = $this->layanan->tandai($data['dari'], $data['sampai'], $data['catatan'] ?? null, (int) $request->user()->id);

        return redirect()->route('laporan.tampil', ['jenis' => 'pengambilan', 'dari' => $data['dari'], 'sampai' => $data['sampai'], 'mode' => $data['mode'] ?? 'barang'])
            ->with('sukses', 'Rentang ' . PenyerahanRekapService::teksRentang($serah) . ' ditandai sudah diserahkan ke Operator SAKTI.');
    }

    public function batal(Request $request, RekapDiserahkan $serah): RedirectResponse
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'min:3', 'max:255']], Pesan::validasi(), ['alasan' => 'Alasan']);
        try {
            $this->layanan->batalkan($serah, $data['alasan'], (int) $request->user()->id);
        } catch (LogicException $e) {
            return back()->with('galat', $e->getMessage());
        }

        return back()->with('sukses', 'Penandaan dibatalkan (tercatat di jejak audit).');
    }
}
