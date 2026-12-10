{{-- "1–20 of 23" plus previous / next icon buttons. Registered as the default view in ViewServiceProvider. --}}
@if ($paginator->total() > 0)
    <nav class="eph-pager" aria-label="Pagination">
        <span class="eph-pager__range">
            {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} of {{ $paginator->total() }}
        </span>

        @if ($paginator->onFirstPage())
            <span class="eph-iconbtn is-disabled" role="link" aria-disabled="true" aria-label="Previous page">
                <i class="bi bi-chevron-left" aria-hidden="true"></i>
            </span>
        @else
            <a class="eph-iconbtn" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous page">
                <i class="bi bi-chevron-left" aria-hidden="true"></i>
            </a>
        @endif

        @if ($paginator->hasMorePages())
            <a class="eph-iconbtn" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next page">
                <i class="bi bi-chevron-right" aria-hidden="true"></i>
            </a>
        @else
            <span class="eph-iconbtn is-disabled" role="link" aria-disabled="true" aria-label="Next page">
                <i class="bi bi-chevron-right" aria-hidden="true"></i>
            </span>
        @endif
    </nav>
@endif
