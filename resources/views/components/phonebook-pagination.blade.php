@if($paginator->hasPages())
<nav class="phonebook-pagination" aria-label="Staff directory pages" data-directory-pagination>
    <p>Showing <strong>{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}</strong> of {{ number_format($paginator->total()) }}</p>
    <div class="phonebook-page-controls">
        @if($paginator->onFirstPage())<span class="page-step" aria-disabled="true">‹ <span>Previous</span></span>@else<a class="page-step" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="Previous page">‹ <span>Previous</span></a>@endif
        @php $visiblePages=collect([1,$paginator->currentPage()-1,$paginator->currentPage(),$paginator->currentPage()+1,$paginator->lastPage()])->filter(fn($number)=>$number>=1 && $number<=$paginator->lastPage())->unique()->sort()->values(); $previous=0; @endphp
        @foreach($visiblePages as $number)
            @if($previous && $number>$previous+1)<span class="page-gap" aria-hidden="true">…</span>@endif
            @if($number===$paginator->currentPage())<span class="page-number current" aria-current="page" aria-label="Page {{ $number }}">{{ $number }}</span>@else<a class="page-number" href="{{ $paginator->url($number) }}" aria-label="Page {{ $number }}">{{ $number }}</a>@endif
            @php $previous=$number; @endphp
        @endforeach
        @if($paginator->hasMorePages())<a class="page-step" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="Next page"><span>Next</span> ›</a>@else<span class="page-step" aria-disabled="true"><span>Next</span> ›</span>@endif
    </div>
</nav>
@endif
