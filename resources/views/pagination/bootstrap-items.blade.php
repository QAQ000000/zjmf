<li class="page-item @if($paginator->onFirstPage()) disabled @endif">
    <a class="page-link" href="{{ $paginator->previousPageUrl() ?? '#' }}">&laquo;</a>
</li>
@foreach ($elements as $element)
    @if (is_string($element))
        <li class="page-item disabled"><span class="page-link">{{ $element }}</span></li>
    @else
        @foreach ($element as $page => $url)
            <li class="page-item @if($page === $paginator->currentPage()) active @endif">
                <a class="page-link" href="{{ $page === $paginator->currentPage() ? '#' : $url }}">{{ $page }}</a>
            </li>
        @endforeach
    @endif
@endforeach
<li class="page-item @unless($paginator->hasMorePages()) disabled @endunless">
    <a class="page-link" href="{{ $paginator->nextPageUrl() ?? '#' }}">&raquo;</a>
</li>
