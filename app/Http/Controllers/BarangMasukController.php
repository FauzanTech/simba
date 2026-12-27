<?php

namespace App\Http\Controllers;

use App\Exceptions\StokTidakCukup;
use App\Models\Barang;
use App\Models\BarangMasuk;
use App\Models\BarangMasukRinci;
use App\Models\MutasiStok;
use App\Models\Pengaturan;
use App\Models\SatuanBarang;
use App\Services\AuditService;
use App\Services\BstBuilder;
use App\Services\LampiranNotaService;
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

class BarangMasukController extends Controller
{
    public function __construct(
        private readonly StokService $stok,
        private readonly PenomoranService $penomoran,
    ) {
    }

    public function index(Request $request): View
    {
        $q = BarangMasuk::query()->select('barang_masuk.*')->addSelect([
            'rinci_count' => BarangMasukRinci::query()->selectRaw('count(*)')->whereColumn('barang_masuk_id', 'barang_masuk.id'),
            'nilai_total' => BarangMasukRinci::query()->selectRaw('coalesce(sum(nilai), 0)')->whereColumn('barang_masuk_id', 'barang_masuk.id'),
            'selisih_count' => BarangMasukRinci::query()->selectRaw('count(*)')->whereColumn('barang_masuk_id', 'barang_masuk.id')->where('selisih', '<>', 0),
        ]);

        $q->saring([
            'q' => $request->query('q', ''),
            'dari' => $this->tanggalAman($request->query('dari')),
            'sampai' => $this->tanggalAman($request->query('sampai')),
            'status' => $request->query('status'),
            'sakti' => $request->query('sakti'),
        ]);

        $daftar = $q->orderByDesc('tanggal')->orderByDesc('id')->paginate(30)->withQueryString();

        return view('masuk.index', compact('daftar'));
    }

    public function create(Request $request): View
    {
        $hariIni = Carbon::today();
        $tahun = (int) $hariIni->format('Y');

        $isi = [
            'penyedia_nama' => '',
            'pihak1_jabatan' => Pengaturan::ambil('bst_pihak1_jabatan', 'Pemberi Barang'),
            'pihak2_nama' => Pengaturan::ambil('bst_pihak2_nama'),
            'pihak2_alamat' => Pengaturan::ambil('bst_pihak2_alamat'),
            'pihak2_jabatan' => Pengaturan::ambil('bst_pihak2_jabatan'),
            'no_nota' => '',
            'kontrak_nomor' => '',
            'kontrak_tanggal' => '',
            'kontrak_ppk' => '',
            'catatan' => '',
        ];

        // Koreksi BST: ?salin=ID mengisi formulir dari BST lama (BST lama dibatalkan terpisah, lalu diganti yang baru; FR-36).
        $barisSumber = [];
        $salin = $request->filled('salin') ? BarangMasuk::query()->with('rinci')->find((int) $request->query('salin')) : null;
        if ($salin !== null) {
            foreach (['penyedia_nama', 'pihak1_jabatan', 'pihak2_nama', 'pihak2_alamat', 'pihak2_jabatan', 'no_nota', 'kontrak_nomor', 'kontrak_ppk', 'catatan'] as $k) {
                $isi[$k] = (string) ($salin->{$k} ?? $isi[$k]);
            }
            $isi['kontrak_tanggal'] = $salin->kontrak_tanggal?->toDateString() ?? '';
            foreach ($salin->rinci as $r) {
                $barisSumber[] = [
                    'barang_id' => $r->barang_id,
                    'jumlah' => $r->jumlah,
                    'jumlah_nota' => $r->jumlah_nota,
                    'satuan' => $r->satuan,
                    'harga_satuan' => $r->harga_satuan !== null ? rtrim(rtrim((string) $r->harga_satuan, '0'), '.') : '',
                    'keterangan' => (string) ($r->keterangan ?? ''),
                ];
            }
        }
        $lama = old('baris');
        if (is_array($lama) && $lama !== []) {
            $barisSumber = $lama;
        }

        $pola = Pengaturan::ambil('pola_nomor_bst', 'BAST/B-{n}/7309/KA.040/{tahun}');

        return view('masuk.create', [
            'isi' => $isi,
            'awal' => $this->barisAwal($barisSumber),
            'maks' => (int) config('simba.maks_baris_bst', 30),
            'hariIni' => $hariIni->toDateString(),
            'nomorBerikut' => $this->penomoran->format($pola, $this->penomoran->pratinjau('bst', $tahun), $tahun),
            'salin' => $salin,
            'penyedia' => BarangMasuk::query()->select('penyedia_nama')->distinct()->orderBy('penyedia_nama')->limit(100)->pluck('penyedia_nama'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $maks = (int) config('simba.maks_baris_bst', 30);

        $data = $request->validate([
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'nomor_manual' => ['nullable', 'string', 'max:80'],
            'penyedia_nama' => ['required', 'string', 'max:200'],
            'pihak1_jabatan' => ['nullable', 'string', 'max:100'],
            'pihak2_nama' => ['required', 'string', 'max:150'],
            'pihak2_alamat' => ['nullable', 'string', 'max:255'],
            'pihak2_jabatan' => ['nullable', 'string', 'max:150'],
            'no_nota' => ['nullable', 'string', 'max:100'],
            'kontrak_nomor' => ['nullable', 'string', 'max:150', 'required_with:kontrak_tanggal,kontrak_ppk'],
            'kontrak_tanggal' => ['nullable', 'date'],
            'kontrak_ppk' => ['nullable', 'string', 'max:150'],
            'catatan' => ['nullable', 'string', 'max:255'],
            'baris' => ['required', 'array', 'min:1', 'max:' . $maks],
            'baris.*.barang_id' => ['required', 'integer', 'distinct', 'exists:barang,id'],
            'baris.*.jumlah' => ['required', 'integer', 'min:1', 'max:1000000'],
            'baris.*.jumlah_nota' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'baris.*.satuan' => ['required', 'string', 'max:50'],
            'baris.*.harga_satuan' => ['nullable', 'numeric', 'min:0', 'max:1000000000000'],
            'baris.*.keterangan' => ['nullable', 'string', 'max:255'],
            ...LampiranNotaService::aturan(false),
        ], array_merge(Pesan::validasi(), LampiranNotaService::pesan(), [
            'tanggal.before_or_equal' => 'Tanggal BST tidak boleh di masa depan.',
            'kontrak_nomor.required_with' => 'Isi nomor kontrak bila tanggal kontrak atau nama PPK diisi.',
            'baris.required' => 'Pilih minimal satu barang.',
            'baris.min' => 'Pilih minimal satu barang.',
            'baris.max' => "Satu BST maksimal {$maks} baris. Pisahkan menjadi dua BST.",
        ]), [
            'tanggal' => 'Tanggal',
            'nomor_manual' => 'Nomor BST',
            'penyedia_nama' => 'Nama penyedia (Pihak Pertama)',
            'pihak1_jabatan' => 'Jabatan Pihak Pertama',
            'pihak2_nama' => 'Nama penerima (Pihak Kedua)',
            'pihak2_alamat' => 'Alamat Pihak Kedua',
            'pihak2_jabatan' => 'Jabatan Pihak Kedua',
            'no_nota' => 'Nomor faktur/nota',
            'kontrak_nomor' => 'Nomor kontrak',
            'kontrak_tanggal' => 'Tanggal kontrak',
            'kontrak_ppk' => 'Nama PPK',
            'catatan' => 'Catatan',
            'baris.*.barang_id' => 'Barang',
            'baris.*.jumlah' => 'Jumlah terima',
            'baris.*.jumlah_nota' => 'Jumlah menurut nota',
            'lampiran' => 'Lampiran',
            'baris.*.satuan' => 'Satuan',
            'baris.*.harga_satuan' => 'Harga satuan',
            'baris.*.keterangan' => 'Keterangan',
        ]);

        $masuk = DB::transaction(function () use ($data, $request) {
            $ids = array_map(fn ($b) => (int) $b['barang_id'], $data['baris']);
            $barang = $this->stok->kunci($ids);
            $tambahan = SatuanBarang::query()->whereIn('barang_id', $ids)->get()->groupBy('barang_id');

            // 1) Hitung dan periksa semua baris dulu (satuan, konversi, nilai).
            $baris = [];
            foreach ($data['baris'] as $k => $b) {
                $m = $barang->get((int) $b['barang_id']);
                if ($m === null) {
                    throw ValidationException::withMessages(['baris' => 'Ada barang yang tidak ditemukan. Muat ulang halaman.']);
                }

                $satuan = Teks::bersih($b['satuan']);
                $faktor = 1;
                if (mb_strtolower($satuan) === mb_strtolower((string) $m->satuan)) {
                    $satuan = (string) $m->satuan;
                } else {
                    $s = ($tambahan->get($m->id) ?? collect())->first(fn ($x) => mb_strtolower($x->nama) === mb_strtolower($satuan));
                    if ($s === null) {
                        throw ValidationException::withMessages(['baris' => "Satuan “{$satuan}” belum terdaftar untuk {$m->nama_baku}. Tambahkan konversinya di Master Barang > Ubah."]);
                    }
                    $satuan = $s->nama;
                    $faktor = (int) $s->faktor;
                }

                $jumlah = (int) $b['jumlah'];
                $terkecil = $jumlah * $faktor;
                if ($terkecil > 2000000000) {
                    throw ValidationException::withMessages(['baris' => "Jumlah {$m->nama_baku} terlalu besar setelah dikonversi."]);
                }
                $mentah = $b['harga_satuan'] ?? null;
                $harga = ($mentah === null || $mentah === '') ? null : round((float) $mentah, 2);

                // FR-32: jumlah terima boleh beda dari nota, tetapi penyebabnya wajib ditulis dan selisihnya disimpan.
                $notaMentah = $b['jumlah_nota'] ?? null;
                $nota = ($notaMentah === null || $notaMentah === '') ? null : (int) $notaMentah;
                $selisih = $nota === null ? 0 : $jumlah - $nota;
                $keterangan = Teks::bersih($b['keterangan'] ?? '') ?: null;
                if ($selisih !== 0 && $keterangan === null) {
                    throw ValidationException::withMessages([
                        "baris.{$k}.keterangan" => "Keterangan wajib diisi untuk “{$m->nama_baku}”: jumlah terima ({$jumlah} {$satuan}) berbeda dari nota ({$nota} {$satuan}). Tulis penyebabnya, mis. rusak atau kurang kirim.",
                    ]);
                }

                $baris[] = [
                    'barang' => $m,
                    'jumlah' => $jumlah,
                    'satuan' => $satuan,
                    'faktor' => $faktor,
                    'terkecil' => $terkecil,
                    'harga' => $harga,
                    'nilai' => $harga === null ? null : round($jumlah * $harga, 2),
                    'nota' => $nota,
                    'selisih' => $selisih,
                    'keterangan' => $keterangan,
                ];
            }

            // 2) Barang nonaktif (mis. stok 0 hasil impor UC) diaktifkan lagi saat barangnya masuk.
            foreach ($baris as $x) {
                $m = $x['barang'];
                if (! $m->aktif) {
                    $bentrok = Barang::query()->where('nama_kunci', Teks::kunci($m->nama_baku))->where('id', '!=', $m->id)->exists();
                    if ($bentrok) {
                        throw ValidationException::withMessages(['baris' => "“{$m->nama_baku}” tidak bisa diaktifkan lagi karena sudah ada barang aktif dengan nama yang sama. Pilih barang aktif tersebut."]);
                    }
                    $m->aktif = true;
                    $m->save();
                }
            }

            // 3) Nomor BST: manual (dari register surat kantor) atau otomatis dari penghitung.
            $tanggal = Carbon::parse($data['tanggal']);
            $tahun = (int) $tanggal->format('Y');
            $manual = Teks::bersih($data['nomor_manual'] ?? '');
            if ($manual !== '') {
                $nomor = $manual;
            } else {
                $urut = $this->penomoran->berikutnya('bst', $tahun);
                $nomor = $this->penomoran->format(Pengaturan::ambil('pola_nomor_bst', 'BAST/B-{n}/7309/KA.040/{tahun}'), $urut, $tahun);
            }
            if (BarangMasuk::query()->where('nomor', $nomor)->exists()) {
                throw ValidationException::withMessages([
                    'nomor_manual' => "Nomor BST {$nomor} sudah dipakai. Isi nomor lain, atau sesuaikan “nomor terakhir” di Pengaturan.",
                ]);
            }

            // 4) Tulis BST, rincian, dan mutasi stok.
            $masuk = BarangMasuk::query()->create([
                'nomor' => $nomor,
                'tanggal' => $tanggal->toDateString(),
                'penyedia_nama' => Teks::bersih($data['penyedia_nama']),
                'pihak1_jabatan' => Teks::bersih($data['pihak1_jabatan'] ?? '') ?: null,
                'pihak2_nama' => Teks::bersih($data['pihak2_nama']),
                'pihak2_alamat' => Teks::bersih($data['pihak2_alamat'] ?? '') ?: null,
                'pihak2_jabatan' => Teks::bersih($data['pihak2_jabatan'] ?? '') ?: null,
                'no_nota' => Teks::bersih($data['no_nota'] ?? '') ?: null,
                'kontrak_nomor' => Teks::bersih($data['kontrak_nomor'] ?? '') ?: null,
                'kontrak_tanggal' => ! empty($data['kontrak_tanggal']) ? Carbon::parse($data['kontrak_tanggal'])->toDateString() : null,
                'kontrak_ppk' => Teks::bersih($data['kontrak_ppk'] ?? '') ?: null,
                'catatan' => Teks::bersih($data['catatan'] ?? '') ?: null,
                'status' => 'terbit',
                'dibuat_oleh' => $request->user()->id,
            ]);

            $urutBaris = 0;
            $nilaiTotal = 0.0;
            $adaSelisih = [];
            foreach ($baris as $x) {
                $m = $x['barang'];
                $mutasi = $this->stok->catat($m, 'masuk', $x['terkecil'], $tanggal->toDateString(), 'barang_masuk', $masuk->id, 'BST ' . $nomor);
                BarangMasukRinci::query()->create([
                    'barang_masuk_id' => $masuk->id,
                    'barang_id' => $m->id,
                    'mutasi_id' => $mutasi->id,
                    'urut' => ++$urutBaris,
                    'nama_barang' => $m->nama_baku,
                    'jumlah' => $x['jumlah'],
                    'satuan' => $x['satuan'],
                    'faktor' => $x['faktor'],
                    'jumlah_terkecil' => $x['terkecil'],
                    'satuan_terkecil' => $m->satuan,
                    'jumlah_nota' => $x['nota'],
                    'selisih' => $x['selisih'],
                    'harga_satuan' => $x['harga'],
                    'nilai' => $x['nilai'],
                    'keterangan' => $x['keterangan'],
                ]);
                $nilaiTotal += (float) ($x['nilai'] ?? 0);
                if ($x['selisih'] !== 0) {
                    $adaSelisih[] = ['barang' => $m->nama_baku, 'nota' => $x['nota'], 'terima' => $x['jumlah'], 'satuan' => $x['satuan']];
                }
            }

            AuditService::catat('terbit', 'barang_masuk', $masuk->id, null, [
                'nomor' => $nomor,
                'penyedia' => $masuk->penyedia_nama,
                'baris' => $urutBaris,
                'nilai_total' => round($nilaiTotal, 2),
            ] + ($adaSelisih === [] ? [] : ['selisih_nota' => $adaSelisih])
              + ($masuk->kontrak_nomor === null ? [] : ['kontrak_nomor' => $masuk->kontrak_nomor, 'kontrak_ppk' => $masuk->kontrak_ppk]));

            return $masuk;
        });

        // Lampiran disimpan setelah BST terbit (FR-37): bila ada yang gagal, BST tetap sah dan lampiran bisa diunggah ulang.
        $galatLampiran = $this->simpanLampiran($request, $masuk);
        $respon = redirect()->route('masuk.show', $masuk)->with('sukses', "BST {$masuk->nomor} diterbitkan dan stok sudah bertambah.");

        return $galatLampiran === null ? $respon : $respon->with('galat', $galatLampiran);
    }

    private function simpanLampiran(Request $request, BarangMasuk $masuk): ?string
    {
        $files = $request->file('lampiran', []);
        $files = is_array($files) ? $files : [$files];
        $gagal = [];
        foreach ($files as $berkas) {
            try {
                app(LampiranNotaService::class)->simpan($masuk, $berkas, (int) $request->user()->id);
            } catch (RuntimeException $e) {
                $gagal[] = $berkas->getClientOriginalName() . ': ' . $e->getMessage();
            }
        }

        return $gagal === [] ? null : 'BST sudah terbit, tetapi lampiran gagal disimpan. ' . implode(' ', $gagal) . ' Unggah ulang dari halaman ini.';
    }

    public function show(BarangMasuk $masuk): View
    {
        $masuk->load(['rinci', 'pembuat', 'lampiran.pengunggah']);

        return view('masuk.show', compact('masuk'));
    }

    /** Tampilan BST di browser (siap cetak, A4). */
    public function bst(BarangMasuk $masuk): View
    {
        $n = $this->dataBst($masuk);
        $n['url_pdf'] = route('masuk.pdf', $masuk);
        $n['url_kembali'] = route('masuk.show', $masuk);

        return view('bst.dokumen', ['n' => $n, 'tampilTombol' => true, 'untukPdf' => false]);
    }

    public function pdf(Request $request, BarangMasuk $masuk): Response
    {
        $pdf = Pdf::loadView('bst.dokumen', ['n' => $this->dataBst($masuk), 'tampilTombol' => false, 'untukPdf' => true])
            ->setPaper('a4', 'portrait');
        $nama = 'BST-' . Str::slug(str_replace('/', '-', $masuk->nomor)) . '.pdf';

        return $request->boolean('unduh') ? $pdf->download($nama) : $pdf->stream($nama);
    }

    public function batal(Request $request, BarangMasuk $masuk): RedirectResponse
    {
        $data = $request->validate([
            'alasan' => ['required', 'string', 'min:5', 'max:255'],
        ], array_merge(Pesan::validasi(), ['alasan.min' => 'Alasan pembatalan minimal :min karakter.']), ['alasan' => 'Alasan pembatalan']);

        try {
            DB::transaction(function () use ($masuk, $data, $request) {
                $m = BarangMasuk::query()->whereKey($masuk->id)->lockForUpdate()->firstOrFail();
                if ($m->dibatalkan()) {
                    throw new RuntimeException('BST ini sudah dibatalkan sebelumnya.');
                }

                $rinci = BarangMasukRinci::query()->where('barang_masuk_id', $m->id)->orderBy('urut')->get();
                $this->stok->kunci($rinci->pluck('barang_id')->all());
                foreach ($rinci as $r) {
                    $this->stok->batalkan(MutasiStok::query()->findOrFail($r->mutasi_id), $data['alasan']);
                }

                $m->status = 'dibatalkan';
                $m->alasan_batal = $data['alasan'];
                $m->dibatalkan_pada = Carbon::now();
                $m->dibatalkan_oleh = $request->user()->id;
                $m->save();

                AuditService::catat('batal', 'barang_masuk', $m->id, ['status' => 'terbit'], ['status' => 'dibatalkan', 'alasan' => $data['alasan']]);
            });
        } catch (StokTidakCukup $e) {
            return back()->with('galat', 'Tidak bisa dibatalkan karena sebagian barang dari BST ini sudah dikeluarkan. ' . $e->getMessage());
        } catch (RuntimeException|LogicException $e) {
            return back()->with('galat', $e->getMessage());
        }

        return back()->with('sukses', 'BST dibatalkan dan stok dikurangi kembali. Dokumennya tetap tersimpan dengan tanda DIBATALKAN. Untuk menggantinya, pakai tombol “Buat pengganti”.');
    }

    /** FR-35: tandai BST sudah (atau belum) diinput di SAKTI. */
    public function tandaiSakti(Request $request, BarangMasuk $masuk): RedirectResponse
    {
        if ($masuk->dibatalkan()) {
            return back()->with('galat', 'BST yang dibatalkan tidak perlu diinput ke SAKTI.');
        }

        if ($masuk->diinput_sakti_pada === null) {
            $masuk->diinput_sakti_pada = Carbon::now();
            $masuk->diinput_sakti_oleh = $request->user()->id;
            $aksi = 'tandai_sakti';
            $pesan = 'BST ditandai sudah diinput di SAKTI.';
        } else {
            $masuk->diinput_sakti_pada = null;
            $masuk->diinput_sakti_oleh = null;
            $aksi = 'batal_tandai_sakti';
            $pesan = 'Tanda sudah diinput di SAKTI dicabut.';
        }
        $masuk->save();
        AuditService::catat($aksi, 'barang_masuk', $masuk->id);

        return back()->with('sukses', $pesan);
    }

    /** @return array<string, mixed> */
    private function dataBst(BarangMasuk $masuk): array
    {
        $masuk->loadMissing('rinci');

        return BstBuilder::bangun($masuk, (array) config('simba.bst_teks', []));
    }

    /**
     * Baris formulir (dari input lama atau BST yang disalin) dilengkapi data barang terbaru untuk JavaScript.
     *
     * @param  array<int, array<string, mixed>>  $baris
     * @return array<int, array<string, mixed>>
     */
    private function barisAwal(array $baris): array
    {
        $ids = collect($baris)->pluck('barang_id')->filter()->map(fn ($v) => (int) $v)->all();
        if ($ids === []) {
            return [];
        }
        $barang = Barang::query()->whereIn('id', $ids)->with('satuanTambahan')->get()->keyBy('id');

        $hasil = [];
        foreach ($baris as $b) {
            $m = $barang->get((int) ($b['barang_id'] ?? 0));
            if ($m === null) {
                continue;
            }
            $opsi = [['nama' => $m->satuan, 'faktor' => 1]];
            foreach ($m->satuanTambahan as $s) {
                $opsi[] = ['nama' => $s->nama, 'faktor' => (int) $s->faktor];
            }
            $hasil[] = [
                'id' => $m->id,
                'kode' => $m->kode,
                'nama' => $m->nama_baku,
                'satuan' => $m->satuan,
                'stok' => (int) $m->stok_saat_ini,
                'aktif' => (bool) $m->aktif,
                'opsi' => $opsi,
                'jumlah' => max(1, (int) ($b['jumlah'] ?? 1)),
                'jumlah_nota' => (($b['jumlah_nota'] ?? '') === '' || $b['jumlah_nota'] === null) ? null : (int) $b['jumlah_nota'],
                'satuan_pilih' => (string) ($b['satuan'] ?? $m->satuan),
                'harga' => (string) ($b['harga_satuan'] ?? ''),
                'keterangan' => (string) ($b['keterangan'] ?? ''),
            ];
        }

        return $hasil;
    }

    private function tanggalAman(mixed $nilai): ?string
    {
        return is_string($nilai) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) ? $nilai : null;
    }
}
