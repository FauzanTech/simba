<?php

namespace App\Http\Controllers;

use App\Models\Pegawai;
use App\Services\AuditService;
use App\Support\Pesan;
use App\Support\Teks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PegawaiController extends Controller
{
    private const ATRIBUT = ['nama' => 'Nama', 'nip' => 'NIP', 'unit_kerja' => 'Unit kerja', 'jabatan' => 'Jabatan'];

    public function index(Request $request): View
    {
        $status = (string) $request->query('status', 'aktif');
        $q = Pegawai::query();

        $kata = trim((string) $request->query('q', ''));
        if ($kata !== '') {
            $like = '%' . Teks::likeAman($kata) . '%';
            $q->where(function ($w) use ($like) {
                $w->where('nama', 'like', $like)->orWhere('nip', 'like', $like)->orWhere('unit_kerja', 'like', $like);
            });
        }
        if ($status === 'aktif') {
            $q->where('aktif', true);
        } elseif ($status === 'nonaktif') {
            $q->where('aktif', false);
        }

        $pegawai = $q->orderBy('nama')->paginate(50)->withQueryString();

        return view('pegawai.index', compact('pegawai', 'status'));
    }

    public function simpan(Request $request): RedirectResponse
    {
        $data = $request->validate($this->aturan(), Pesan::validasi(), self::ATRIBUT);
        $pegawai = Pegawai::query()->create($this->bersihkan($data));
        AuditService::catat('tambah', 'pegawai', $pegawai->id, null, $pegawai->only(['nama', 'nip', 'unit_kerja']));

        return back()->with('sukses', 'Pegawai ditambahkan.');
    }

    public function edit(Pegawai $pegawai): View
    {
        return view('pegawai.form', compact('pegawai'));
    }

    public function perbarui(Request $request, Pegawai $pegawai): RedirectResponse
    {
        $data = $request->validate($this->aturan(), Pesan::validasi(), self::ATRIBUT);
        $sebelum = $pegawai->only(['nama', 'nip', 'unit_kerja', 'jabatan']);
        $pegawai->update($this->bersihkan($data));
        AuditService::catat('ubah', 'pegawai', $pegawai->id, $sebelum, $pegawai->only(['nama', 'nip', 'unit_kerja', 'jabatan']));

        return redirect()->route('pegawai.index')->with('sukses', 'Data pegawai diperbarui.');
    }

    public function toggle(Pegawai $pegawai): RedirectResponse
    {
        $pegawai->aktif = ! $pegawai->aktif;
        $pegawai->save();
        AuditService::catat($pegawai->aktif ? 'aktifkan' : 'nonaktifkan', 'pegawai', $pegawai->id);

        return back()->with('sukses', $pegawai->aktif ? 'Pegawai diaktifkan.' : 'Pegawai dinonaktifkan.');
    }

    /** Tempel daftar dari Excel: satu pegawai per baris, kolom dipisah tab, | atau ; (Nama, NIP, Unit kerja, Jabatan). */
    public function impor(Request $request): RedirectResponse
    {
        $request->validate(['daftar' => ['required', 'string', 'max:100000']], Pesan::validasi(), ['daftar' => 'Daftar pegawai']);

        $dibuat = 0;
        $dilewati = 0;
        foreach (preg_split('/\r\n|\r|\n/', (string) $request->input('daftar')) ?: [] as $baris) {
            if (trim($baris) === '') {
                continue;
            }
            $kolom = preg_split('/\t|\||;/', $baris) ?: [];
            $nama = mb_substr(Teks::bersih($kolom[0] ?? ''), 0, 150);
            if ($nama === '') {
                continue;
            }
            if (Pegawai::query()->where('nama', $nama)->exists()) {
                $dilewati++;
                continue;
            }
            Pegawai::query()->create([
                'nama' => $nama,
                'nip' => mb_substr(Teks::bersih($kolom[1] ?? ''), 0, 30) ?: null,
                'unit_kerja' => mb_substr(Teks::bersih($kolom[2] ?? ''), 0, 150) ?: null,
                'jabatan' => mb_substr(Teks::bersih($kolom[3] ?? ''), 0, 150) ?: null,
            ]);
            $dibuat++;
        }
        AuditService::catat('impor', 'pegawai', null, null, ['dibuat' => $dibuat, 'dilewati' => $dilewati]);

        return back()->with('sukses', "{$dibuat} pegawai ditambahkan, {$dilewati} dilewati karena nama sudah ada.");
    }

    /** @return array<string, array<int, string>> */
    private function aturan(): array
    {
        return [
            'nama' => ['required', 'string', 'max:150'],
            'nip' => ['nullable', 'string', 'max:30'],
            'unit_kerja' => ['nullable', 'string', 'max:150'],
            'jabatan' => ['nullable', 'string', 'max:150'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string|null>
     */
    private function bersihkan(array $data): array
    {
        return [
            'nama' => Teks::bersih($data['nama']),
            'nip' => Teks::bersih($data['nip'] ?? '') ?: null,
            'unit_kerja' => Teks::bersih($data['unit_kerja'] ?? '') ?: null,
            'jabatan' => Teks::bersih($data['jabatan'] ?? '') ?: null,
        ];
    }
}
