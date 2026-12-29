@php
    $boleh = auth()->user()->punyaPeran('admin', 'pengurus_barang', 'operator_sakti');
@endphp
<h2>Penyerahan rekap ke Operator SAKTI</h2>
<p class="muted kecil ket">
    Pada rentang {{ \App\Support\Tanggal::pendek($penyerahan['dari']) }} s.d. {{ \App\Support\Tanggal::pendek($penyerahan['sampai']) }}:
    <strong>{{ $penyerahan['belum'] }}</strong> nota belum diserahkan{{ $penyerahan['susulan']->count() > 0 ? ',' : '.' }}
    @if ($penyerahan['susulan']->count() > 0)
        di antaranya <strong>{{ $penyerahan['susulan']->count() }}</strong> nota susulan (tanggalnya di rentang yang sudah diserahkan, tetapi diinput sesudahnya).
    @endif
</p>

@if ($penyerahan['susulan']->count() > 0)
    <div class="alert alert-peringatan">
        Nota susulan:
        {{ $penyerahan['susulan']->take(10)->pluck('nomor')->implode(', ') }}
        @if ($penyerahan['susulan']->count() > 10)
            dan {{ $penyerahan['susulan']->count() - 10 }} lainnya
        @endif
        .
        Tandai rentang ini lagi untuk menyerahkan susulannya.
    </div>
@endif

@if ($boleh)
    <form method="post" action="{{ route('rekap.serah') }}" class="kartu lebar-form">
        @csrf
        <input type="hidden" name="dari" value="{{ $penyerahan['dari'] }}">
        <input type="hidden" name="sampai" value="{{ $penyerahan['sampai'] }}">
        <input type="hidden" name="mode" value="{{ $penyerahan['mode'] }}">
        <label>Catatan (opsional)
            <input type="text" name="catatan" maxlength="255" placeholder="mis. diserahkan lewat flashdisk">
        </label>
        <div class="aksi">
            <button type="submit" class="btn btn-primary" onclick="return confirm('Tandai rentang ini sudah diserahkan ke Operator SAKTI? {{ $penyerahan['belum'] }} nota ikut tercatat sebagai diserahkan.')">Tandai sudah diserahkan ke Operator SAKTI</button>
        </div>
    </form>
@endif

<h3>Riwayat penyerahan</h3>
<div class="tabel-wadah"><table class="tabel">
    <thead><tr><th>Rentang</th><th>Diserahkan</th><th>Oleh</th><th>Catatan</th><th>Status</th>@if ($boleh)<th></th>@endif</tr></thead>
    <tbody>
    @forelse ($penyerahan['riwayat'] as $r)
        <tr class="{{ $r->dibatalkan() ? 'redup' : '' }}">
            <td>{{ \App\Services\PenyerahanRekapService::teksRentang($r) }}</td>
            <td>{{ $r->diserahkan_pada->format('d/m/Y H:i') }}</td>
            <td>{{ $r->penyerah->name ?? '-' }}</td>
            <td>{{ $r->catatan }}</td>
            <td>
                @if ($r->dibatalkan())
                    Dibatalkan {{ $r->dibatalkan_pada->format('d/m/Y') }}: {{ $r->alasan_batal }}
                @else
                    Berlaku
                @endif
            </td>
            @if ($boleh)
                <td>
                    @unless ($r->dibatalkan())
                        <form method="post" action="{{ route('rekap.serah.batal', $r) }}" class="inline" onsubmit="var a = prompt('Alasan membatalkan penandaan ini:'); if (!a || a.trim().length < 3) { return false; } this.alasan.value = a; return true;">
                            @csrf
                            <input type="hidden" name="alasan" value="">
                            <button type="submit" class="btn btn-danger btn-kecil">Batalkan</button>
                        </form>
                    @endunless
                </td>
            @endif
        </tr>
    @empty
        <tr><td colspan="{{ $boleh ? 6 : 5 }}" class="muted">Belum pernah ditandai.</td></tr>
    @endforelse
    </tbody>
</table></div>
