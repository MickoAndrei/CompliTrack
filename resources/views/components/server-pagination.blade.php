@props(['paginator', 'showTotal' => true, 'compact' => false, 'label' => 'Record pages'])
<nav @class(['app-pagination', 'app-pagination-compact' => $compact]) aria-label="{{ $label }}">
    @php($pageStatus = 'Page '.$paginator->currentPage().' of '.$paginator->lastPage())
    @if($showTotal)
        <span class="app-pagination-total">{{ $paginator->total() }} {{ $paginator->total() === 1 ? 'record' : 'records' }}@if($compact) · {{ $pageStatus }} @endif</span>
    @endif
    <x-server-page-size :paginator="$paginator" />
    @if($paginator->onFirstPage())<span class="app-pagination-button" aria-disabled="true">Previous</span>@else<a class="app-pagination-button" href="{{ $paginator->previousPageUrl() }}" rel="prev">Previous</a>@endif
    @unless($compact && $showTotal)<span class="app-pagination-status">{{ $pageStatus }}</span>@endunless
    @if($paginator->hasMorePages())<a class="app-pagination-button" href="{{ $paginator->nextPageUrl() }}" rel="next">Next</a>@else<span class="app-pagination-button" aria-disabled="true">Next</span>@endif
</nav>
