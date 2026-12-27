@extends('layouts.app')
@section('judul', 'Jejak Audit')
@section('isi')
<h1>Jejak Audit <small>hanya-tambah: tidak bisa diubah atau dihapus</small></h1>
<form method="get" class="saring">
    <label>Objek
        <select name="objek">
            <option value="">Semua</option>
            @foreach ($objek as $o)
                <option value="{{ $o }}" {{ request('objek') === $o ? 'selected' : '' }}>{{ $o }}</option>
            @endforeach
        </select>
    </label>
    <label>Aksi <input type="text" name="aksi" value="{{ request('aksi') }}" placeholder="mis. terbit, batal"></label>
    <label>Pengguna <input type="text" name="pengguna" value="{{ request('pengguna') }}"></label>
    <button type="submit" class="btn">Terapkan</button>
</form>
<div class="tabel-wadah"><table class="tabel">
    <thead><tr><th>Waktu</th><th>Pengguna</th><th>Aksi</th><th>Objek</th><th>Rincian</th><th>IP</th></tr></thead>
    <tbody>
    @forelse ($log as $l)
        <tr>
            <td class="kecil">{{ $l->waktu ? $l->waktu->format('d/m/Y H:i:s') : '' }}</td>
            <td>{{ $l->user_nama }}</td>
            <td>{{ $l->aksi }}</td>
            <td>{{ $l->objek_tipe }}{{ $l->objek_id ? ' #' . $l->objek_id : '' }}</td>
            <td>
                @if ($l->keterangan) <div class="kecil">{{ $l->keterangan }}</div> @endif
                @if ($l->sebelum || $l->sesudah)
                    <pre class="json">{{ json_encode(['sebelum' => $l->sebelum, 'sesudah' => $l->sesudah], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                @endif
            </td>
            <td class="kecil">{{ $l->ip }}</td>
        </tr>
    @empty
        <tr><td colspan="6" class="muted">Belum ada catatan.</td></tr>
    @endforelse
    </tbody>
</table></div>
@include('partials.pager', ['p' => $log])
@endsection
