@if ($p->hasPages())
    <nav class="pager" aria-label="Halaman">
        @if ($p->onFirstPage())
            <span class="btn off"><x-ikon nama="kiri" /> Sebelumnya</span>
        @else
            <a class="btn" href="{{ $p->previousPageUrl() }}"><x-ikon nama="kiri" /> Sebelumnya</a>
        @endif
        <span>Halaman {{ $p->currentPage() }} dari {{ $p->lastPage() }} ({{ number_format($p->total(), 0, ',', '.') }} data)</span>
        @if ($p->hasMorePages())
            <a class="btn" href="{{ $p->nextPageUrl() }}">Berikutnya <x-ikon nama="kanan" /></a>
        @else
            <span class="btn off">Berikutnya <x-ikon nama="kanan" /></span>
        @endif
    </nav>
@endif
