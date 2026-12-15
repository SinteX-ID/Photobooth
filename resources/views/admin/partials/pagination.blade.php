@if ($paginator->hasPages())
    <nav class="admin-pagination" aria-label="Navigasi halaman">
        @if ($paginator->onFirstPage())
            <span class="admin-page is-disabled" aria-hidden="true">&laquo; Sebelumnya</span>
        @else
            <a class="admin-page" href="{{ $paginator->previousPageUrl() }}" rel="prev">&laquo; Sebelumnya</a>
        @endif

        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="admin-page is-disabled" aria-hidden="true">{{ $element }}</span>
            @endif

            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page === $paginator->currentPage())
                        <span class="admin-page is-current" aria-current="page">{{ $page }}</span>
                    @else
                        <a class="admin-page" href="{{ $url }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach

        @if ($paginator->hasMorePages())
            <a class="admin-page" href="{{ $paginator->nextPageUrl() }}" rel="next">Berikutnya &raquo;</a>
        @else
            <span class="admin-page is-disabled" aria-hidden="true">Berikutnya &raquo;</span>
        @endif
    </nav>
@endif
