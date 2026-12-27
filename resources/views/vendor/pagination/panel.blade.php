@if ($paginator->hasPages())
    <nav class="pagination" aria-label="Paginering">
        @if ($paginator->onFirstPage())
            <span class="pagination__link pagination__link--disabled" aria-disabled="true">Vorige</span>
        @else
            <a class="pagination__link" href="{{ $paginator->previousPageUrl() }}" rel="prev">Vorige</a>
        @endif
        <span class="pagination__status" aria-current="page">Pagina {{ $paginator->currentPage() }}@if (method_exists($paginator, 'lastPage')) van {{ $paginator->lastPage() }}@endif</span>
        @if ($paginator->hasMorePages())
            <a class="pagination__link" href="{{ $paginator->nextPageUrl() }}" rel="next">Volgende</a>
        @else
            <span class="pagination__link pagination__link--disabled" aria-disabled="true">Volgende</span>
        @endif
    </nav>
@endif
