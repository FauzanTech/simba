<?php

namespace App\Http\Controllers;

use App\Exceptions\StokTidakCukup;
use App\Models\Barang;
use App\Models\BarangKeluar;
use App\Models\BarangKeluarRinci;
use App\Models\MutasiStok;
use App\Models\Pegawai;
use App\Models\Pengaturan;
use App\Services\AuditService;
use App\Services\NotaBuilder;
use App\Services\PenomoranService;
use App\Services\StokService;
use App\Support\Pesan;
use App\Support\Teks;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class BarangKeluarController extends Controller
{
    public function __construct(
        private readonly StokService $stok,
        private readonly PenomoranService $penomoran,
    ) {
    }

    public function index(Request $request): View
    {
        $q = BarangKeluar::query()->select('barang_keluar.*')->addSelect([
            'rinci_count' => BarangKeluarRinci::query()->selectRaw('count(*)')->whereColumn('barang_keluar_id', 'barang_keluar.id'),
        ]);

        $kata = trim((string) $request->query('q', ''));
        if ($kata !== '') {
            $like = '%' . Teks::likeAman($kata) . '%';
            $q->where(function ($w) use ($like) {
                $w->where('nomor', 'like', $like)
                    ->orWhere('penerima_nama', 'like', $like)
                    ->orWhere('unit_kerja', 'like', $like);
            });
        }
        if ($dari = $this->tanggalAman($request->query('dari'))) {
            $q->whereDate('tanggal', '>=', $dari);
        }
        if ($sampai = $this->tanggalAman($request->query('sampai'))) {
            $q->whereDate('tanggal', '<=', $sampai);
        }
        if (in_array($request->query('status'), ['terbit', 'dibatalkan'], true)) {
            $q->where('status', $request->query('status'));
        }

        $daftar = $q->orderByDesc('tanggal')->orderByDesc('id')->paginate(30)->withQueryString();

        return view('keluar.index', compact('daftar'));
    }

    public function create(): View
    {
        $pegawai = Pegawai::query()->aktif()->orderBy('nama')->get(['id', 'nama', 'nip', 'unit_kerja']);

        // Bila formulir ditolak validasi, isi keranjang dikembalikan seperti semula.
        $awal = [];
        $lama = old('baris', []);
        if (is_array($lama) && $lama !== []) {
            $ids = collect($lama)->pluck('barang_id')->filter()->map(fn ($v) => (int) $v)->all();
            $barang = Barang::query()->whereIn('id', $ids)->get()->keyBy('id');
            foreach ($lama as $b) {
                $m = $barang->get((int) ($b['barang_id'] ?? 0));
                if ($m === null) {
                    continue;
                }
                $awal[] = [
                    'id' => $m->id,
                    'nama' => $m->nama_baku,
                    'satuan' => $m->satuan,
                    'stok' => (int) $m->stok_saat_ini,
                    'jumlah' => max(1, (int) ($b['jumlah'] ?? 1)),
                    'keterangan' => (string) ($b['keterangan'] ?? ''),
                ];
            }
        }

        return view('keluar.create', [
            'pegawai' => $pegawai,
            'awal' => $awal,
            'maks' => (int) config('simba.maks_baris_nota', 15),
            'permintaanBawaan' => Pengaturan::ambil('permintaan_bawaan', 'ATK'),
            'hariIni' => Carbon::today()->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $maks = (int) config('simba.maks_baris_nota', 15);

        $data = $request->validate([
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'pegawai_id' => ['required', 'integer', 'exists:pegawai,id'],
            'unit_kerja' => ['nullable', 'string', 'max:150'],
            'permintaan' => ['nullable', 'string', 'max:100'],
            'baris' => ['required', 'array', 'min:1', 'max:' . $maks],
            'baris.*.barang_id' => ['required', 'integer', 'distinct', 'exists:barang,id'],
            'baris.*.jumlah' => ['required', 'integer', 'min:1', 'max:1000000'],
            'baris.*.keterangan' => ['nullable', 'string', 'max:255'],
        ], array_merge(Pesan::validasi(), [
            'tanggal.before_or_equal' => 'Tanggal nota tidak boleh di masa depan.',
            'baris.required' => 'Pilih minimal satu barang.',
            'baris.min' => 'Pilih minimal satu barang.',
            'baris.max' => "Satu nota maksimal {$maks} baris (sesuai formulir). Pisahkan menjadi dua nota.",
        ]), [
            'tanggal' => 'Tanggal',
            'pegawai_id' => 'Penerima',
            'unit_kerja' => 'Unit kerja',
            'permintaan' => 'Permintaan',
            'baris.*.barang_id' => 'Barang',
            'baris.*.jumlah' => 'Jumlah',
            'baris.*.keterangan' => 'Keterangan',
        ]);

        try {
            $keluar = DB::transaction(function () use ($data, $request) {
                $pegawai = Pegawai::query()->whereKey($data['pegawai_id'])->first();
                if ($pegawai === null || ! $pegawai->aktif) {
                    throw ValidationException::withMessages(['pegawai_id' => 'Penerima tidak ditemukan atau sudah nonaktif.']);
                }

                // Kunci semua baris barang sekaligus (urut id), baru periksa stok.
                $barang = $this->stok->kunci(array_map(fn ($b) => (int) $b['barang_id'], $data['baris']));
                foreach ($data['baris'] as $b) {
                    $m = $barang->get((int) $b['barang_id']);
                    if ($m === null || ! $m->aktif) {
                        throw ValidationException::withMessages(['stok' => 'Ada barang yang sudah nonaktif atau tidak ditemukan. Muat ulang halaman.']);
                    }
                    if ($m->stok_saat_ini < (int) $b['jumlah']) {
                        throw new StokTidakCukup($m->nama_baku, (int) $b['jumlah'], $m->stok_saat_ini, $m->satuan);
                    }
                }

                $tanggal = Carbon::parse($data['tanggal']);
                $tahun = (int) $tanggal->format('Y');
                $urut = $this->penomoran->berikutnya('keluar', $tahun);
                $nomor = $this->penomoran->format(Pengaturan::ambil('pola_nomor_keluar', '{no}/NPB/{tahun}'), $urut, $tahun);

                $keluar = BarangKeluar::query()->create([
                    'nomor' => $nomor,
                    'tanggal' => $tanggal->toDateString(),
                    'pegawai_id' => $pegawai->id,
                    'penerima_nama' => $pegawai->nama,
                    'penerima_nip' => $pegawai->nip,
                    'unit_kerja' => Teks::bersih($data['unit_kerja'] ?? '') ?: $pegawai->unit_kerja,
                    'permintaan' => Teks::bersih($data['permintaan'] ?? '') ?: Pengaturan::ambil('permintaan_bawaan', 'ATK'),
                    'admin_nama' => Pengaturan::ambil('admin_gudang_nama'),
                    'admin_nip' => Pengaturan::ambil('admin_gudang_nip'),
                    'status' => 'terbit',
                    'dibuat_oleh' => $request->user()->id,
                ]);

                $urutBaris = 0;
                foreach ($data['baris'] as $b) {
                    $m = $barang->get((int) $b['barang_id']);
                    $jumlah = (int) $b['jumlah'];
                    $mutasi = $this->stok->catat($m, 'keluar', -$jumlah, $tanggal->toDateString(), 'barang_keluar', $keluar->id, 'Nota ' . $nomor);
                    BarangKeluarRinci::query()->create([
                        'barang_keluar_id' => $keluar->id,
                        'barang_id' => $m->id,
                        'mutasi_id' => $mutasi->id,
                        'urut' => ++$urutBaris,
                        'nama_barang' => $m->nama_baku,
                        'satuan' => $m->satuan,
                        'jumlah' => $jumlah,
                        'keterangan' => Teks::bersih($b['keterangan'] ?? '') ?: null,
                    ]);
                }

                AuditService::catat('terbit', 'barang_keluar', $keluar->id, null, [
                    'nomor' => $nomor,
                    'penerima' => $pegawai->nama,
                    'baris' => $urutBaris,
                ]);

                return $keluar;
            });
        } catch (StokTidakCukup $e) {
            return back()->withInput()->withErrors(['stok' => $e->getMessage()]);
        }

        return redirect()->route('keluar.show', $keluar)->with('sukses', "Nota {$keluar->nomor} diterbitkan dan stok sudah dikurangi.");
    }

    public function show(BarangKeluar $keluar): View
    {
        $keluar->load(['rinci', 'pembuat']);

        return view('keluar.show', compact('keluar'));
    }

    /** Tampilan nota di browser (siap cetak, A4). */
    public function nota(BarangKeluar $keluar): View
    {
        $n = $this->dataNota($keluar);
        $n['url_pdf'] = route('keluar.pdf', $keluar);
        $n['url_kembali'] = route('keluar.show', $keluar);

        return view('nota.dokumen', ['n' => $n, 'tampilTombol' => true, 'untukPdf' => false]);
    }

    public function pdf(Request $request, BarangKeluar $keluar): Response
    {
        $pdf = Pdf::loadView('nota.dokumen', ['n' => $this->dataNota($keluar), 'tampilTombol' => false, 'untukPdf' => true])
            ->setPaper('a4', 'portrait');
        $nama = 'Nota-' . Str::slug(str_replace('/', '-', $keluar->nomor)) . '.pdf';

        return $request->boolean('unduh') ? $pdf->download($nama) : $pdf->stream($nama);
    }

    public function batal(Request $request, BarangKeluar $keluar): RedirectResponse
    {
        $data = $request->validate([
            'alasan' => ['required', 'string', 'min:5', 'max:255'],
        ], array_merge(Pesan::validasi(), ['alasan.min' => 'Alasan pembatalan minimal :min karakter.']), ['alasan' => 'Alasan pembatalan']);

        try {
            DB::transaction(function () use ($keluar, $data, $request) {
                $k = BarangKeluar::query()->whereKey($keluar->id)->lockForUpdate()->firstOrFail();
                if ($k->dibatalkan()) {
                    throw new RuntimeException('Nota ini sudah dibatalkan sebelumnya.');
                }

                $rinci = BarangKeluarRinci::query()->where('barang_keluar_id', $k->id)->orderBy('urut')->get();
                $this->stok->kunci($rinci->pluck('barang_id')->all());
                foreach ($rinci as $r) {
                    $this->stok->batalkan(MutasiStok::query()->findOrFail($r->mutasi_id), $data['alasan']);
                }

                $k->status = 'dibatalkan';
                $k->alasan_batal = $data['alasan'];
                $k->dibatalkan_pada = Carbon::now();
                $k->dibatalkan_oleh = $request->user()->id;
                $k->save();

                AuditService::catat('batal', 'barang_keluar', $k->id, ['status' => 'terbit'], ['status' => 'dibatalkan', 'alasan' => $data['alasan']]);
            });
        } catch (RuntimeException|LogicException $e) {
            return back()->with('galat', $e->getMessage());
        }

        return back()->with('sukses', 'Nota dibatalkan dan stok dikembalikan. Dokumennya tetap tersimpan dengan tanda DIBATALKAN.');
    }

    /** @return array<string, mixed> */
    private function dataNota(BarangKeluar $keluar): array
    {
        $keluar->loadMissing('rinci');
        $logo = null;
        $berkas = public_path('img/logo-bps.png');
        if (is_file($berkas)) {
            $logo = 'data:image/png;base64,' . base64_encode((string) file_get_contents($berkas));
        }

        return NotaBuilder::bangun($keluar, Pengaturan::semua(), $logo, (int) config('simba.maks_baris_nota', 15));
    }

    private function tanggalAman(mixed $nilai): ?string
    {
        return is_string($nilai) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) ? $nilai : null;
    }
}
