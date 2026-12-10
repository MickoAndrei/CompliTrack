@props(['label' => 'Record pages', 'previousAction' => 'load(page - 1)', 'nextAction' => 'load(page + 1)', 'pageExpression' => 'page', 'lastPageExpression' => 'meta.lastPage || 1', 'pageSizeModel' => 'perPage', 'pageSizeAction' => 'load(1)', 'pageSizes' => [5, 10, 20, 50, 100], 'compact' => false, 'totalExpression' => null])
@once
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/pagination.css') }}?v={{ filemtime(public_path('css/pagination.css')) }}">
    @endpush
@endonce
<nav {{ $attributes->class(['app-pagination', 'app-pagination-compact' => $compact]) }} aria-label="{{ $label }}">
    @if($compact && $totalExpression !== null)
        <span class="app-pagination-total" aria-live="polite" x-text="({{ $totalExpression }}) + (({{ $totalExpression }}) === 1 ? ' record' : ' records') + ' · Page ' + ({{ $pageExpression }}) + ' of ' + ({{ $lastPageExpression }})"></span>
    @endif
    <x-page-size :model="$pageSizeModel" :change="$pageSizeAction" :sizes="$pageSizes" />
    <button type="button" class="app-pagination-button" @click="{{ $previousAction }}" :disabled="({{ $pageExpression }}) <= 1 || loading">Previous</button>
    @unless($compact && $totalExpression !== null)
        <span class="app-pagination-status" aria-live="polite" x-text="'Page ' + ({{ $pageExpression }}) + ' of ' + ({{ $lastPageExpression }})"></span>
    @endunless
    <button type="button" class="app-pagination-button" @click="{{ $nextAction }}" :disabled="({{ $pageExpression }}) >= ({{ $lastPageExpression }}) || loading">Next</button>
</nav>
