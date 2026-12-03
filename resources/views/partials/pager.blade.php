@if ($p->hasPages())
    <div class="pager">
        @if ($p->onFirstPage())
            <span class="off">« Sebelumnya</span>
        @else
            <a href="{{ $p->previousPageUrl() }}">« Sebelumnya</a>
        @endif
        <span>Halaman {{ $p->currentPage() }} dari {{ $p->lastPage() }} · {{ number_format($p->total(), 0, ',', '.') }} data</span>
        @if ($p->hasMorePages())
            <a href="{{ $p->nextPageUrl() }}">Berikutnya »</a>
        @else
            <span class="off">Berikutnya »</span>
        @endif
    </div>
@endif
