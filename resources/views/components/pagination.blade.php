@if($paginator->hasPages())
<nav class="app-pagination" aria-label="Pagination">
    <p>{{ number_format($paginator->firstItem() ?? 0) }}–{{ number_format($paginator->lastItem() ?? 0) }} of {{ number_format($paginator->total()) }}</p>
    <div class="app-page-controls">
        @if($paginator->onFirstPage())<span aria-disabled="true" class="page-step">‹ <span>Previous</span></span>@else<a class="page-step" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous page">‹ <span>Previous</span></a>@endif
        @php $pages=collect([1,$paginator->currentPage()-1,$paginator->currentPage(),$paginator->currentPage()+1,$paginator->lastPage()])->filter(fn($page)=>$page>=1 && $page<=$paginator->lastPage())->unique()->sort(); $last=0; @endphp
        @foreach($pages as $page)
            @if($last && $page>$last+1)<span class="page-gap" aria-hidden="true">…</span>@endif
            @if($page===$paginator->currentPage())<span aria-current="page" aria-label="Page {{ $page }}">{{ $page }}</span>@else<a href="{{ $paginator->url($page) }}" aria-label="Page {{ $page }}">{{ $page }}</a>@endif
            @php $last=$page; @endphp
        @endforeach
        @if($paginator->hasMorePages())<a class="page-step" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next page"><span>Next</span> ›</a>@else<span aria-disabled="true" class="page-step"><span>Next</span> ›</span>@endif
    </div>
</nav>
@endif
