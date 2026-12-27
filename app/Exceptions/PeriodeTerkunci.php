<?php

namespace App\Exceptions;

use App\Support\Tanggal;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Transaksi bertanggal di periode yang sudah dikunci (rekonsiliasi lengkap tanpa selisih). Turunan RuntimeException
 * agar controller yang menangkap RuntimeException pada jalur stok menampilkan pesannya; yang tidak menangkap akan
 * dijawab oleh render() dengan kembali ke formulir.
 */
class PeriodeTerkunci extends RuntimeException
{
    public function __construct(public readonly string $tanggalKunci, public readonly string $tanggalTransaksi)
    {
        parent::__construct(sprintf(
            'Periode sampai %1$s sudah direkonsiliasi tanpa selisih dan dikunci, jadi transaksi bertanggal %2$s ditolak. Pakai tanggal setelah %1$s, atau minta Admin mematikan kunci periode di Pengaturan.',
            Tanggal::pendek($tanggalKunci),
            Tanggal::pendek($tanggalTransaksi),
        ));
    }

    /** Penolakan yang disengaja, bukan galat sistem: jangan dicatat sebagai galat di log. */
    public function report(): bool
    {
        return false;
    }

    public function render(Request $request): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->getMessage(), 'errors' => ['tanggal' => [$this->getMessage()]]], 422);
        }

        return back()->withInput()->withErrors(['tanggal' => $this->getMessage()]);
    }
}
