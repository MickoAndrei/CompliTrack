@php
    $totalExpression = $totalExpression ?? 'meta.total';
    $pageExpression = $pageExpression ?? 'page';
    $lastPageExpression = $lastPageExpression ?? 'meta.lastPage || 1';
    $previousAction = $previousAction ?? 'load(page - 1)';
    $nextAction = $nextAction ?? 'load(page + 1)';
    $pageSizeAction = $pageSizeAction ?? 'load(1)';
    $visibilityExpression = $visibilityExpression ?? '!loading && !error && meta.total > 0';
@endphp
<nav class="attention-pagination" aria-label="{{ $label }}" x-cloak x-show="{{ $visibilityExpression }}">
    <span role="status" x-text="({{ $totalExpression }}) + (({{ $totalExpression }}) === 1 ? ' record' : ' records') + ' · Page ' + ({{ $pageExpression }}) + ' of ' + ({{ $lastPageExpression }})"></span><div><x-page-size :change="$pageSizeAction" /><button type="button" class="attention-button" @click="{{ $previousAction }}" :disabled="loading || ({{ $pageExpression }}) <= 1">Previous</button><button type="button" class="attention-button" @click="{{ $nextAction }}" :disabled="loading || ({{ $pageExpression }}) >= ({{ $lastPageExpression }})">Next</button></div>
</nav>
