@if($paginator->hasPages())
<nav class="app-pagination" aria-label="Pagination"><div class="app-page-controls">
    @if($paginator->onFirstPage())<span aria-disabled="true">‹ Previous</span>@else<a href="{{ $paginator->previousPageUrl() }}" rel="prev">‹ Previous</a>@endif
    @if($paginator->hasMorePages())<a href="{{ $paginator->nextPageUrl() }}" rel="next">Next ›</a>@else<span aria-disabled="true">Next ›</span>@endif
</div></nav>
@endif
