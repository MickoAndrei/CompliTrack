@extends('layouts.app')
@section('title', 'Audit Workspace')
@section('heading', 'Audit Workspace')
@section('body-class', 'audit-workspace-page')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/audit-workspace.css') }}?v={{ filemtime(public_path('css/audit-workspace.css')) }}">
@endpush
@section('content')
@php
    $editable = (int) auth()->user()->roleId === 2 && in_array($audit->status, ['draft', 'ready', 'returned']);
    $preparing = $editable && $audit->status === 'draft';
    $conducting = $editable && !$preparing;
    $canCreateChecklist = $preparing && empty($audit->sourceScheduleEntryId);
    $items = $audit->items ?? [];
    $groups = collect($audit->checklists ?? []);
    if (collect($items)->contains(fn ($item) => empty($item['checklistId']) || !$groups->contains('id',$item['checklistId']))) $groups->push(['id' => 'legacy', 'documentCode' => 'Unassigned', 'documentTitle' => 'Legacy checklist items', 'auditeeIds' => []]);
    $itemGroups = array_map(fn ($item) => !empty($item['checklistId']) && $groups->contains('id',$item['checklistId']) ? $item['checklistId'] : 'legacy', $items);
    $groupMeta = $groups->mapWithKeys(fn ($g) => [$g['id'] => ['code' => $g['documentCode'], 'title' => $g['documentTitle'], 'auditees' => collect($g['auditeeIds'])->map(fn ($id) => ['id' => $id, 'name' => $people->get($id)?->fullName ?? 'Former or unavailable user'])->values()->all()]])->all();
    $date = fn ($value) => \App\Services\AtlWorkspace::date($value);
    $name = fn ($id) => $people->get((string) $id)?->fullName ?? 'Former or unavailable user';
    $oldEvaluation = fn ($index, $field, $fallback = '') => old('action') === 'evaluate' && (int) old('item') === $index ? old($field, $fallback) : $fallback;
    $eventNames = ['create_checklist' => 'Checklist created', 'add' => 'Checklist item added', 'edit' => 'Checklist item updated', 'remove' => 'Checklist item removed', 'move' => 'Checklist reordered', 'ready' => 'Checklist marked ready', 'evaluate' => 'Evaluation saved', 'evidence' => 'Evidence review recorded', 'interview' => 'Interview recorded', 'submit' => 'Results submitted for review', 'accept' => 'Audit accepted', 'return' => 'Returned for revision', 'assigned' => 'Audit assigned', 'created' => 'Audit created', 'reassigned' => 'Assignment updated'];
    $nextSteps = match ($audit->status) {
        'draft' => ['Prepare checklist', 'Conduct audit', 'Submit audit results', 'Audit Team Leader review', 'Audit completion'],
        'ready', 'returned' => ['Conduct audit', 'Submit audit results', 'Audit Team Leader review', 'Audit completion'],
        'submitted' => ['Awaiting Audit Team Leader review', 'Audit completion'],
        default => [],
    };
@endphp
<div class="audit-workspace" x-data="auditWorkspace({{ count($items) }})" data-groups="{{ json_encode($groupMeta) }}" data-auditees="{{ json_encode($auditees->map(fn ($person) => ['id' => (string) $person->getKey(), 'name' => $person->fullName])->values()) }}" data-item-groups="{{ json_encode($itemGroups) }}" data-results="{{ json_encode(array_map(fn ($i) => $i['result'] ?? '', $items)) }}" data-draft-results="{{ json_encode(array_map(fn ($i, $index) => $oldEvaluation($index, 'result', $i['result'] ?? ''), $items, array_keys($items))) }}" data-resume-group="{{ session('workspaceChecklist', old('checklistId', '')) }}" data-recovery="{{ $errors->has('documentCode') ? 'create_checklist' : ($errors->any() ? old('action', old('workspaceAction', '')) : '') }}" data-old-item="{{ old('item', 0) }}" data-old-question="{{ old('question') }}" data-old-reference="{{ old('reference') }}" data-old-method="{{ old('method', 'digital') }}" data-old-request-item="{{ old('itemId') }}" data-old-request-id="{{ old('requestId') }}" data-old-auditee="{{ old('auditeeId') }}">
    <a href="/audits" class="aw-back"><i data-lucide="arrow-left" aria-hidden="true"></i> My Assigned Audits <span aria-hidden="true">/</span> <strong>Audit Workspace</strong></a>
    @include('auditor.audit-feedback')
    <div class="aw-shell">
        <header class="aw-header">
            <div class="aw-heading">
                <div class="aw-audit-identity"><span class="aw-icon-tile" aria-hidden="true"><i data-lucide="clipboard-list"></i></span><div><p class="aw-eyebrow">Audit Workspace</p><h2>{{ $audit->auditCode }} · {{ $audit->departmentName }}</h2><p class="aw-audit-title">{{ $audit->title }}</p></div></div>
                <span class="aw-badge aw-status">{{ \App\Support\AuditStatus::label($audit->status) }}</span>
            </div>
            <div class="aw-summary-details">
                <div class="aw-meta"><div><i data-lucide="user-round" aria-hidden="true"></i><span>Auditor<strong>{{ $name($audit->auditorId) }}</strong></span></div><div><i data-lucide="calendar-days" aria-hidden="true"></i><span>Scheduled<strong>{{ $audit->schedule ? \Carbon\Carbon::parse($audit->schedule)->format('M j, Y') : 'Not scheduled' }}</strong></span></div><div><i data-lucide="users" aria-hidden="true"></i><span>Reviewer<strong>{{ $name($audit->reviewerId) }}</strong></span></div></div>
                <div class="aw-stats"><div class="aw-stat"><span>Check items</span><strong>{{ $progress['total'] }}</strong></div><div class="aw-stat"><span>Evaluated</span><strong>{{ $progress['evaluated'] }} / {{ $progress['total'] }}</strong></div><div class="aw-stat"><span>Checklist completion</span><strong>{{ $progress['percent'] }}%</strong></div></div>
            </div>
            <progress class="aw-progress" value="{{ $progress['evaluated'] }}" max="{{ max(1, $progress['total']) }}" aria-label="Checklist evaluation completion"></progress>
            <div class="aw-counts"><span class="aw-count-C">{{ $progress['C'] }} Compliant</span><span class="aw-count-N">{{ $progress['N'] }} Non-Conformance</span><span class="aw-count-O">{{ $progress['O'] }} Observation</span><span class="aw-count-pending">{{ $progress['pending'] }} Pending</span><span class="aw-unsaved" x-show="dirty.size" x-cloak role="status">Unsaved changes — kept while switching sections</span></div>
        </header>
        <nav class="aw-tabs" role="tablist" aria-label="Audit workspace sections" @keydown="tabKey($event)">
            @foreach(['overview' => ['Overview', 'layout-dashboard'], 'checklist' => ['Audit Checklist', 'clipboard-check'], 'requests' => ['Evidence Requests', 'file-text'], 'interviews' => ['Auditee Interviews', 'users'], 'review' => ['Review & Submit', 'send']] as $key => [$label, $icon])
            <button type="button" role="tab" id="aw-tab-{{ $key }}" aria-controls="aw-panel-{{ $key }}" :aria-selected="tab === '{{ $key }}'" :tabindex="tab === '{{ $key }}' ? 0 : -1" @click="go('{{ $key }}')"><i data-lucide="{{ $icon }}" aria-hidden="true"></i>{{ $label }}</button>
            @endforeach
        </nav>
        <div class="aw-content">
            <section x-show="tab === 'overview'" x-cloak id="aw-panel-overview" role="tabpanel" aria-labelledby="aw-tab-overview" tabindex="0">
                <div class="aw-section-heading"><div><h3>Audit overview</h3><p>Your assignment, scope, and next steps.</p></div></div>
                <div class="aw-overview-grid">
                    <article class="aw-overview-card"><span class="aw-overview-icon"><i data-lucide="target" aria-hidden="true"></i></span><div><h4>Scope</h4><p class="aw-preserve">{{ $audit->scope ?: 'Not specified' }}</p></div></article>
                    <article class="aw-overview-card"><span class="aw-overview-icon"><i data-lucide="shield-check" aria-hidden="true"></i></span><div><h4>Audit criteria</h4><p class="aw-preserve">{{ $audit->criteria ?: 'Not specified' }}</p></div></article>
                    <article class="aw-overview-card"><span class="aw-overview-icon"><i data-lucide="file-text" aria-hidden="true"></i></span><div><h4>Authorized audit attachments</h4>@forelse($audit->planArchiveIds ?? [] as $id) @if($attachment = $attachments->get((string) $id))<p>@if($attachment['canDownload'])<a href="/api/v1/documents/{{ $attachment['id'] }}/download">{{ $attachment['name'] }}</a>@else{{ $attachment['name'] }} <small>Download restricted</small>@endif</p>@endif @empty<p>No plan attachments.</p>@endforelse</div></article>
                </div>
                <div class="aw-overview-action"><span class="aw-overview-icon"><i data-lucide="info" aria-hidden="true"></i></span><div><h4>{{ $preparing ? 'Prepare checklist' : ($conducting ? 'Conduct audit' : 'Audit review') }}</h4><p>{{ $preparing ? 'Add, edit, remove, and reorder questions. Mark the checklist ready when preparation is complete.' : ($conducting ? 'Review evidence, evaluate N/C/O, and record objective audit remarks.' : 'Results are locked. Submitted audits await the authorized reviewer’s decision.') }}</p><small>Checklist completion measures evaluated items. It is not a compliance percentage.</small></div><button type="button" class="aw-button aw-button-primary" @click="go('{{ $editable ? 'checklist' : 'review' }}')">{{ $editable ? 'Open Audit Checklist' : 'View review & submission' }} <i data-lucide="arrow-right" aria-hidden="true"></i></button></div>
            </section>

            <section x-show="tab === 'checklist'" x-cloak id="aw-panel-checklist" role="tabpanel" aria-labelledby="aw-tab-checklist" tabindex="0">
                <div class="aw-section-heading"><div><h3>Audit Checklist</h3><p>{{ $preparing ? 'Prepare questions and applicable criteria for this audit.' : 'Review evidence and record compliance evaluations.' }}</p></div>@if($canCreateChecklist)<button type="button" class="aw-button aw-button-gold" @click="openModal('group')">＋ Create Checklist</button>@endif</div>
                <div class="aw-phase">@if($preparing)<strong>Draft · Prepare checklist.</strong> Questions can be edited until the checklist is marked ready.@elseif($conducting)<strong>{{ \App\Support\AuditStatus::label($audit->status) }} · Conduct audit.</strong> Prepared questions are retained. Record an evidence review before choosing N/C/O.@else<strong>{{ \App\Support\AuditStatus::label($audit->status) }} · Results locked.</strong> @if($audit->status === 'submitted')Awaiting the authorized ATL's review.@else This workspace is read-only.@endif @endif</div>
<div class="aw-dpm-register aw-data-table"><table><thead><tr><th>Document / DPM</th><th>Auditee(s)</th><th>Progress</th><th>Action</th></tr></thead><tbody>
@forelse($groups as $g)
@php
    $gp = \App\Services\AuditChecklist::progress(collect($items)->filter(fn ($i) => (!empty($i['checklistId']) && $groups->contains('id',$i['checklistId']) ? $i['checklistId'] : 'legacy') === $g['id'])->values()->all());
@endphp
<tr><td><strong>{{ $g['documentCode'] }}</strong><small class="aw-cell-sub">{{ $g['documentTitle'] }}</small></td><td>{{ collect($g['auditeeIds'])->map($name)->implode(', ') ?: 'Not recorded' }}</td><td><div class="aw-register-progress"><strong>{{ $gp['evaluated'] }} / {{ $gp['total'] }}</strong><small>{{ $gp['percent'] }}%</small><progress class="aw-progress" value="{{ $gp['evaluated'] }}" max="{{ max(1, $gp['total']) }}" aria-label="Checklist completion"></progress></div></td><td><button type="button" class="aw-button aw-button-gold" @click="openGroup(@js($g['id']))">Open Checklist</button></td></tr>
@empty<tr><td colspan="4" class="aw-empty-cell">No DPM checklists yet.</td></tr>@endforelse
</tbody></table></div>
<dialog id="workspace-dpm-dialog" class="aw-dpm-dialog" @cancel.prevent="closeGroup()" aria-labelledby="dpm-heading">
<header class="aw-dpm-header"><div><small>{{ $audit->auditCode }} · <span x-text="groups[group]?.code"></span></small><h3 id="dpm-heading" x-text="groups[group]?.title"></h3></div><button type="button" class="aw-button aw-header-close" aria-label="Close DPM checklist" @click="closeGroup()">✕</button></header>
<div class="aw-dpm-context"><div><small>Auditee(s)</small><strong x-text="groups[group]?.auditees.map(p => p.name).join(', ') || 'Not recorded'"></strong></div><div><small>Department / Office</small><strong>{{ $audit->departmentName }}</strong></div><div><small>Reference Document</small><strong x-text="groups[group]?.code"></strong></div><div><small>Auditor</small><strong>{{ $name($audit->auditorId) }}</strong></div></div>
<nav class="aw-subtabs aw-dpm-tabs" aria-label="DPM sections">@foreach(['checklist'=>'Checklist','requests'=>'Evidence Requests','findings'=>'Findings','history'=>'History'] as $k=>$label)<button type="button" :aria-pressed="groupTab === '{{ $k }}'" @click="groupTab = '{{ $k }}'">{{ $label }}</button>@endforeach</nav>
<div class="aw-dpm-body">
<div x-show="groupTab === 'checklist'" class="aw-stack">
@foreach($groups as $g)
<div x-show="group === @js($g['id'])" class="aw-stack">
<div class="aw-dpm-counts">@foreach(['N'=>'Non-Conformance','C'=>'Compliant','O'=>'Observation','pending'=>'Pending'] as $k=>$label)<div class="aw-dpm-metric aw-badge-{{ $k }}"><span>{{ $label }}</span><strong x-text="groupCount(@js($g['id']), @js($k))"></strong></div>@endforeach</div>
<div><div class="aw-row"><strong>Checklist Progress</strong><small x-text="`${groupTotal(group) - groupCount(group,'pending')} / ${groupTotal(group)} evaluated`"></small></div><div class="aw-dpm-progress" role="progressbar" aria-label="Checklist progress" :aria-valuenow="groupTotal(group) - groupCount(group,'pending')" aria-valuemin="0" :aria-valuemax="Math.max(1,groupTotal(group))">@foreach(['N','C','O','pending'] as $k)<span class="aw-progress-{{ $k }}" :style="{width: (groupCount(group,@js($k)) / Math.max(1,groupTotal(group))*100)+'%'}"></span>@endforeach</div></div>
</div>
@endforeach
<div class="aw-section-heading aw-table-toolbar"><div><h4>Check Items</h4><p>Progress reflects selected results; save each evaluation to persist changes.</p></div><div class="aw-actions"><label><span class="sr-only">Search checklist items</span><input type="search" placeholder="Search check items…" x-model="search"></label>@if($preparing)<button x-show="group !== 'legacy'" type="button" class="aw-button aw-button-gold" @click="prepare()">＋ Add Check Item</button>@endif</div></div>
<div class="aw-data-table"><table><thead><tr><th>Check Item</th><th>N/C/O</th><th>Audit Remarks</th><th>Evidence</th><th>Action</th></tr></thead><tbody>
@foreach($items as $index => $item)
<tr data-item-index="{{ $index }}" x-show="itemGroups[{{ $index }}] === group && matches($el.dataset.search)" data-search="{{ ($index + 1).' '.$item['question'].' '.($item['reference'] ?? '').' '.($item['result'] ?? 'Pending') }}" :class="{'aw-selected-row': selected === {{ $index }}}">
<td><strong>{{ $item['question'] }}</strong><small class="aw-cell-sub">{{ !empty($item['auditeeId']) ? $name($item['auditeeId']) : 'Auditee not recorded' }}</small>@if(!empty($item['reference']))<small class="aw-cell-sub">{{ $item['reference'] }}</small>@endif</td>
<td>@if($conducting && !empty($item['evidence']))<select aria-label="Compliance result for item {{ $index + 1 }}" class="aw-nco-select" :data-result="draftResults[{{ $index }}] || 'pending'" :value="draftResults[{{ $index }}] || ''" @change="chooseResult({{ $index }}, $event.target.value)"><option value="" disabled>—</option>@foreach(['N'=>'Non-Conformance','C'=>'Compliant','O'=>'Observation'] as $v=>$l)<option value="{{ $v }}">{{ $v }} · {{ $l }}</option>@endforeach</select><small class="aw-cell-sub" x-show="draftResults[{{ $index }}] !== savedResults[{{ $index }}]">Unsaved</small>@else<span class="aw-badge aw-badge-{{ $item['result'] ?? 'pending' }}">{{ $item['result'] ?? '—' }}</span>@endif</td>
<td><span class="aw-clamp">{{ ($item['remarks'] ?? '') ?: '—' }}</span></td><td><button type="button" class="aw-text-button" @click="openItem({{ $index }}, 'evidence')">{{ count($item['evidence'] ?? []) ? count($item['evidence']).' reviewed' : 'Pending' }}</button></td>
<td>@if($preparing)<div class="aw-actions aw-row-actions"><button type="button" class="aw-button" @click="prepare({{ $index }}, @js($item['question']), @js($item['reference'] ?? ''))" @disabled(collect($audit->evidenceRequests ?? [])->contains('itemId',$item['id'] ?? null))>Edit</button><button type="button" class="aw-button" @click="openItem({{ $index }})" aria-label="Manage check item {{ $index + 1 }}">Manage</button></div>@else<button type="button" class="aw-button {{ $conducting && empty($item['result']) ? 'aw-button-gold' : '' }}" @click="openItem({{ $index }})">{{ $conducting ? ($audit->status === 'returned' ? 'Revise' : (empty($item['result']) ? 'Evaluate' : 'Edit')) : 'View' }}</button>@endif</td></tr>
@endforeach
<tr x-show="!itemGroups.includes(group)"><td colspan="5" class="aw-empty-cell">No check items in this checklist.</td></tr>
<tr x-show="itemGroups.includes(group) && !hasMatches()"><td colspan="5" class="aw-empty-cell">No matching check items.</td></tr>
</tbody></table></div>

</div>
<section x-show="groupTab === 'requests'" class="aw-stack"><div data-dpm-request-slot></div></section>
<section x-show="groupTab === 'findings'" class="aw-stack">
@foreach($groups as $g)
@php
    $groupItems = collect($items)->filter(fn ($i) => (!empty($i['checklistId']) && $groups->contains('id',$i['checklistId']) ? $i['checklistId'] : 'legacy') === $g['id']);
@endphp
<div x-show="group === @js($g['id'])" class="aw-stack">
<div class="aw-dpm-counts aw-two-counts"><div class="aw-dpm-metric aw-badge-N"><span>Non-Conformances</span><strong>{{ $groupItems->where('result','N')->count() }}</strong></div><div class="aw-dpm-metric aw-badge-O"><span>Observations</span><strong>{{ $groupItems->where('result','O')->count() }}</strong></div></div>
@foreach(['N'=>'Non-Conformance Findings','O'=>'Observations'] as $resultCode=>$label)
<h4>{{ $label }}</h4><div class="aw-data-table"><table><thead><tr><th>Check Item / Finding</th><th>Auditee</th><th>Result</th><th>Action</th></tr></thead><tbody>
@forelse($groupItems->where('result',$resultCode) as $i=>$item)<tr><td><strong>{{ $item['question'] }}</strong><small class="aw-cell-sub">{{ ($item['finding'] ?? '') ?: ($item['remarks'] ?? 'Not recorded') }}</small></td><td>{{ !empty($item['auditeeId']) ? $name($item['auditeeId']) : 'Not recorded' }}</td><td><span class="aw-badge aw-badge-{{ $resultCode }}">{{ $resultCode }}</span></td><td><button type="button" class="aw-button" @click="groupTab='checklist'; openItem({{ $i }})">View</button></td></tr>@empty<tr><td colspan="4" class="aw-empty-cell">No {{ strtolower($label) }} recorded.</td></tr>@endforelse
</tbody></table></div>@endforeach
<p class="aw-muted">Findings reflect saved evaluations. CAR status is managed separately in Corrective Monitoring. Per-DPM CAR attribution is not available in the current workspace data.</p></div>@endforeach
</section>
<section x-show="groupTab === 'history'" class="aw-stack"><h4>Checklist History</h4><p class="aw-muted">Recorded checklist activity and evidence responses. Untagged audit-level events remain in Review &amp; Submit.</p>
@foreach($groups as $g)
@php
$events = collect($audit->history ?? [])->filter(fn ($e) => ($e['checklistId'] ?? null) === $g['id'])->map(fn ($e) => ['action'=>$eventNames[$e['action'] ?? ''] ?? ucwords(str_replace('_',' ', $e['action'] ?? 'Update')), 'actor'=>$e['actor'] ?? '', 'at'=>$e['at'] ?? null, 'notes'=>$e['notes'] ?? '', 'itemId'=>$e['itemId'] ?? null, 'previous'=>($e['action'] ?? '') === 'evaluate' ? collect($e['previousItems'] ?? [])->firstWhere('id',$e['itemId'] ?? null) : null])->values();
foreach ($audit->evidenceRequests ?? [] as $entry) {
    $linked = collect($items)->firstWhere('id',$entry['itemId'] ?? null);
    if (!$linked || (!empty($linked['checklistId']) && $groups->contains('id',$linked['checklistId']) ? $linked['checklistId'] : 'legacy') !== $g['id']) continue;
    $events->push(['action'=>'Evidence requested','actor'=>null,'at'=>$entry['createdAt'] ?? null,'notes'=>$entry['description'] ?? '', 'itemId'=>$entry['itemId']]);
    foreach ($entry['responses'] ?? [] as $response) {
        $events->push(['action'=>'Evidence response submitted','actor'=>$response['author'] ?? null,'at'=>$response['at'] ?? null,'notes'=>$response['notes'] ?? '', 'itemId'=>$entry['itemId']]);
        if (!empty($response['review'])) $events->push(['action'=>'Evidence response reviewed','actor'=>$response['review']['author'] ?? null,'at'=>$response['review']['at'] ?? null,'notes'=>$response['review']['feedback'] ?? '', 'itemId'=>$entry['itemId']]);
    }
}
@endphp
<div class="aw-data-table" x-show="group === @js($g['id'])"><table><thead><tr><th>Activity</th><th>Actor</th><th>Date / Time</th><th>Details</th></tr></thead><tbody>@forelse($events->sortByDesc('at') as $event)<tr><td><strong>{{ $event['action'] }}</strong></td><td>{{ !empty($event['actor']) ? $name($event['actor']) : 'Not recorded' }}</td><td>{{ $date($event['at']) }}</td><td><details><summary>View details</summary><p class="aw-preserve">{{ ($event['notes'] ?? '') ?: 'No additional notes recorded.' }}</p>@if(!empty($event['previous']))<p>Previous result: <span class="aw-badge aw-badge-{{ $event['previous']['result'] ?? 'pending' }}">{{ $event['previous']['result'] ?? '—' }}</span></p><p>{{ $event['previous']['remarks'] ?? '' }}</p>@endif</details></td></tr>@empty<tr><td colspan="4" class="aw-empty-cell">No recorded activity for this checklist.</td></tr>@endforelse</tbody></table></div>@endforeach
</section>
</div><footer class="aw-dpm-footer"><small x-show="groupTab === 'checklist'">Evaluations are saved individually. <span x-show="dirty.size">Unsaved changes.</span></small><span class="aw-footer-spacer"></span><button type="button" class="aw-button" @click="closeGroup()">Close</button></footer></dialog>
<dialog id="workspace-item-dialog" class="aw-dialog aw-request-dialog aw-create-dialog aw-item-dialog" aria-labelledby="aw-item-dialog-title" @cancel.prevent.stop="closeItem()" @keydown.escape.prevent.stop="closeItem()">
    <header class="aw-request-header"><div><i data-lucide="clipboard-list" aria-hidden="true"></i><h3 id="aw-item-dialog-title">Checklist Item</h3></div><button type="button" class="aw-request-close" aria-label="Close checklist item" @click="closeItem()"><i data-lucide="x" aria-hidden="true"></i></button></header>
<div class="aw-item-panel aw-request-body">
                        @forelse($items as $index => $item)
                        <article class="aw-detail" id="aw-item-{{ $index }}" x-show="selected === {{ $index }} && itemGroups[{{ $index }}] === group" aria-label="Check item {{ $index + 1 }}">
                            <div class="aw-detail-header">
                                <div class="aw-row"><span class="aw-eyebrow">Selected check item</span><div class="aw-actions"><span class="aw-badge">{{ str_pad($index + 1, 2, '0', STR_PAD_LEFT) }} / {{ str_pad(count($items), 2, '0', STR_PAD_LEFT) }}</span>
                                @if($preparing)
                                <details class="aw-menu"><summary>Item actions</summary><div class="aw-menu-content">
                                    <button type="button" class="aw-button" @click="prepare({{ $index }}, @js($item['question']), @js($item['reference'] ?? ''))" @disabled(collect($audit->evidenceRequests ?? [])->contains('itemId',$item['id'] ?? null))>Edit question</button>
                                    <form method="POST">@csrf<input type="hidden" name="version" value="{{ $audit->version }}"><input type="hidden" name="item" value="{{ $index }}"><button name="action" value="move" class="aw-button" @disabled(!in_array($itemGroups[$index],array_slice($itemGroups,0,$index),true))>Move up</button></form>
                                    <form method="POST" data-confirm="Remove this draft question?">@csrf<input type="hidden" name="version" value="{{ $audit->version }}"><input type="hidden" name="item" value="{{ $index }}"><button name="action" value="remove" class="aw-button" @disabled(collect($audit->evidenceRequests ?? [])->contains('itemId',$item['id'] ?? null))>Remove item</button></form>
                                </div></details>
                                @endif</div></div>
                                <h4>{{ $item['question'] }}</h4><div class="aw-detail-meta"><p class="aw-muted">Auditee: {{ !empty($item['auditeeId']) ? $name($item['auditeeId']) : 'Not recorded' }}</p><p class="aw-muted">Criterion: {{ ($item['reference'] ?? '') ?: 'Not specified' }}</p></div>
                            </div>
                            <div class="aw-subtabs" role="tablist" aria-label="Selected item sections" @keydown="tabKey($event)">
                                @foreach(['evaluation' => 'Evaluation', 'evidence' => 'Evidence Reviewed'] as $key => $label)<button type="button" role="tab" id="aw-{{ $key }}-tab-{{ $index }}" aria-controls="aw-{{ $key }}-{{ $index }}" :aria-selected="panel === '{{ $key }}'" :tabindex="panel === '{{ $key }}' ? 0 : -1" @click="go('checklist', {{ $index }}, '{{ $key }}')">{{ $label }}@if($key === 'evidence') ({{ count($item['evidence'] ?? []) }})@endif</button>@endforeach
                            </div>
                            <div x-show="panel === 'evaluation'" role="tabpanel" id="aw-evaluation-{{ $index }}" aria-labelledby="aw-evaluation-tab-{{ $index }}" tabindex="0">
                                @if($conducting)
                                <form method="POST" class="aw-form" id="aw-evaluation-form-{{ $index }}">@csrf
                                    <input type="hidden" name="version" value="{{ $audit->version }}"><input type="hidden" name="action" value="evaluate"><input type="hidden" name="item" value="{{ $index }}">
                                    <fieldset @disabled(empty($item['evidence']))><legend>Audit Compliance *</legend><div class="aw-choices">@foreach(['C' => 'Compliant', 'N' => 'Non-Conformance', 'O' => 'Observation'] as $value => $label)<label class="aw-choice aw-choice-{{ $value }}"><input type="radio" name="result" value="{{ $value }}" x-model="draftResults[{{ $index }}]" required><span class="aw-result-letter">{{ $value }}</span><span>{{ $label }}</span></label>@endforeach</div></fieldset>
                                    @if(empty($item['evidence']))<p class="aw-phase">Record an evidence review to enable evaluation. <button type="button" class="aw-button" @click="go('checklist', {{ $index }}, 'evidence')">Review evidence →</button></p>@endif
                                    <label>Audit Remarks *<textarea name="remarks" required maxlength="5000" :placeholder="remarkPlaceholder(draftResults[{{ $index }}])">{{ $oldEvaluation($index, 'remarks', $item['remarks'] ?? '') }}</textarea></label>
                                    <label x-show="draftResults[{{ $index }}] === 'N' || draftResults[{{ $index }}] === 'O'"><span x-text="draftResults[{{ $index }}] === 'N' ? 'Non-Conformance Finding *' : 'Observation (optional)'"></span><textarea :placeholder="draftResults[{{ $index }}] === 'N' ? 'Identify the specific requirement that was not fulfilled and the supporting evidence.' : 'Describe the observed condition.'" name="finding" :required="draftResults[{{ $index }}] === 'N'" maxlength="5000">{{ $oldEvaluation($index, 'finding', $item['finding'] ?? '') }}</textarea></label>
                                    <p class="aw-muted">{{ count($item['evidence'] ?? []) }} evidence review(s) linked to this item. Findings do not automatically create a CAR.</p>
                                    <div class="aw-actions"><button type="button" class="aw-button" @click="closeItem()">Back to list</button><button type="submit" class="sr-only" tabindex="-1" @disabled(empty($item['evidence']))>Save Evaluation</button></div>
                                </form>
                                @else
                                <div class="aw-evaluation-summary"><div><h4>Compliance decision</h4><span class="aw-badge aw-badge-{{ $item['result'] ?? '' }}">{{ $item['result'] ?? 'Not yet evaluated' }}</span></div><div><h4>Audit Remarks</h4><p class="aw-preserve aw-muted">{{ ($item['remarks'] ?? '') ?: ($preparing ? 'Mark the checklist ready to begin evaluation.' : 'No remarks recorded.') }}</p></div>@if(!empty($item['finding']))<div><h4>Finding description</h4><p class="aw-preserve">{{ $item['finding'] }}</p></div>@endif<div><h4>Evidence reviewed</h4><p class="aw-muted">{{ count($item['evidence'] ?? []) }} linked evidence review(s)</p></div></div>
                                @endif
                            </div>
                            <div x-show="panel === 'evidence'" role="tabpanel" id="aw-evidence-{{ $index }}" aria-labelledby="aw-evidence-tab-{{ $index }}" tabindex="0" class="aw-stack">
                                <div class="aw-row"><h4>Evidence Reviewed</h4>@if($editable)<button type="button" class="aw-button" @click="openModal('evidence')">＋ Add Evidence Review</button>@endif</div>
                                @forelse($item['evidence'] ?? [] as $evidence)
                                <article class="aw-card"><span class="aw-badge">{{ ucwords(str_replace('-', ' ', $evidence['method'])) }}</span><p>{{ $evidence['reference'] ?? '' }}</p><p class="aw-preserve">{{ $evidence['notes'] }}</p>@if(isset($evidence['signature']))<p>Physical signature: {{ ucwords(str_replace('-', ' ', $evidence['signature'])) }}</p>@endif
                                    @if(!empty($evidence['archiveId']) && ($attachment = $attachments->get((string) $evidence['archiveId'])))<p>@if($attachment['canDownload'])<a href="/api/v1/documents/{{ $attachment['id'] }}/download">{{ $attachment['name'] }}</a>@else{{ $attachment['name'] }} <small>Download restricted</small>@endif</p>@endif
                                    <small>{{ $date($evidence['reviewedAt'] ?? null) }} · {{ $name($evidence['reviewedBy'] ?? '') }}</small>
                                </article>
                                @empty<div class="aw-empty">No evidence reviews recorded. Review a permitted digital reference, physical original, or observed process.</div>@endforelse
                                <p class="aw-muted">Record only permitted facts. No copy or upload of protected QMS documents is required.</p>
                            </div>

                        </article>
                        @empty @endforelse
</div>
    <footer class="aw-request-footer"><button type="button" class="aw-button" @click="closeItem()">Back to checklist</button>@if($conducting)<button type="button" class="aw-button aw-button-gold" x-show="panel === 'evaluation'" :disabled="!canSaveItem()" @click="saveItem()">Save Evaluation</button>@endif</footer>
</dialog>
                @if($preparing && count($items))<footer class="aw-footer"><p class="aw-muted">Prepared questions are retained once the checklist is ready.</p><form method="POST" data-confirm="Freeze these questions for evaluation?">@csrf<input type="hidden" name="version" value="{{ $audit->version }}"><button name="action" value="ready" class="aw-button aw-button-gold">Mark checklist ready →</button></form></footer>@endif
            </section>

            <section x-show="tab === 'requests'" x-cloak id="aw-panel-requests" role="tabpanel" aria-labelledby="aw-tab-requests" tabindex="0"><div data-global-request-slot>@include('auditor.evidence-requests')</div></section>

            <section x-show="tab === 'interviews'" x-cloak id="aw-panel-interviews" role="tabpanel" aria-labelledby="aw-tab-interviews" tabindex="0">
                <div class="aw-section-heading"><div><h3>Auditee Interviews</h3><p>Optional supporting notes. Internal responses remain private.</p></div>@if($editable)<button type="button" class="aw-button" @click="openModal('interview')">＋ Add Interview</button>@endif</div>
                <div class="aw-stack">@forelse($audit->interviews ?? [] as $interview)<details class="aw-card"><summary><strong>{{ $interview['auditeeName'] }} · {{ $interview['process'] }}</strong><br><small>{{ $date($interview['at'] ?? null) }}</small></summary><div class="aw-stack"><div><h4>Questions / topics</h4><p class="aw-preserve">{{ $interview['topics'] }}</p></div><div><h4>Auditee responses</h4><p class="aw-preserve">{{ $interview['responses'] }}</p></div><div><h4>Factual notes</h4><p class="aw-preserve">{{ $interview['notes'] ?? 'None' }}</p></div></div></details>@empty<div class="aw-empty aw-interview-empty"><i data-lucide="users" aria-hidden="true"></i><span>No interviews recorded. Interviews are optional.</span></div>@endforelse</div>
            </section>

            <section x-show="tab === 'review'" x-cloak id="aw-panel-review" role="tabpanel" aria-labelledby="aw-tab-review" tabindex="0">
                <div class="aw-section-heading"><div><h3>Review & Submit</h3><p>Check completeness before submitting results to the authorized ATL.</p></div><span class="aw-badge {{ $readiness['eligible'] && $conducting ? 'aw-badge-C' : '' }}">{{ $readiness['eligible'] && $conducting ? 'Ready to submit' : ($editable ? 'Preparation required' : \App\Support\AuditStatus::label($audit->status)) }}</span></div>
                <div class="aw-grid aw-review-grid">
                    <article class="aw-card aw-stack" data-submission-readiness><h4>Submission readiness</h4><p>Checklist completeness and evidence-request review are checked separately.</p><button type="button" class="aw-button" @click="go('requests')">Outstanding evidence requests / responses: {{ $readiness['pendingRequests'] }} →</button><ul class="aw-checks"><li>Total checklist items <strong class="aw-readiness-value">{{ $progress['total'] }}</strong></li><li>Evaluated items <strong class="aw-readiness-value">{{ $progress['evaluated'] }}</strong></li>@foreach(['decisions' => 'Missing N/C/O decisions', 'remarks' => 'Missing remarks', 'evidence' => 'Missing evidence reviews', 'findings' => 'Nonconformities requiring descriptions'] as $field => $label)<li>{{ $label }} <span class="aw-badge aw-readiness-value {{ $readiness[$field] ? 'aw-badge-N' : 'aw-badge-C' }}">{{ $readiness[$field] }}</span></li>@endforeach</ul>
                        @if(!$progress['total'])<p class="aw-phase">Prepare at least one checklist item.</p>@endif
                        @if($preparing)<p class="aw-phase">Complete checklist preparation and mark it ready before evaluation and submission.</p>@endif
                        @foreach($readiness['outstandingRequests'] as $entry)<button type="button" class="aw-button" data-request-target="evidence-request-{{ $entry['id'] ?? '' }}" @click="const target = $el.dataset.requestTarget; go('requests'); openRequestDetail(target.replace('evidence-request-',''))">{{ $entry['description'] ?? 'Evidence request requiring resolution' }} · {{ \App\Support\EvidenceRequestStatus::label($entry['status'] ?? '', $audit->status) }} →</button>@endforeach
                        @foreach($readiness['incomplete'] as $index => $reasons)<button type="button" class="aw-button" @click="go('checklist', {{ $index }}, '{{ in_array('evidence', $reasons) ? 'evidence' : 'evaluation' }}')">Item {{ $index + 1 }} · {{ implode(', ', $reasons) }} →</button>@endforeach
                        @if($conducting)<form method="POST" data-confirm="Submit these results to the designated reviewer? Editing will be locked.">@csrf<input type="hidden" name="version" value="{{ $audit->version }}"><button name="action" value="submit" class="aw-button aw-button-primary" @disabled(!$readiness['eligible'])>Submit audit results →</button></form><p class="aw-muted">Submission locks editing until the reviewer returns the audit for revision.</p>@endif
                        @if((int) auth()->user()->roleId === 1 && $audit->status === 'submitted')<form method="POST" class="aw-form" data-confirm="Record this review decision?">@csrf<input type="hidden" name="version" value="{{ $audit->version }}"><label>Review notes<textarea name="reviewNotes" required maxlength="5000">{{ old('reviewNotes') }}</textarea></label><div class="aw-actions"><button name="action" value="accept" class="aw-button aw-button-primary">Accept audit</button><button name="action" value="return" class="aw-button">Return for revision</button></div></form>@endif
                    </article>
                    <article class="aw-card aw-history"><h4 id="aw-history-title">Activity & submission history</h4>
                        <div class="aw-history-scroll" tabindex="0" role="region" aria-labelledby="aw-history-title">
                            <div class="aw-timeline">
                                @forelse($audit->history ?? [] as $event)
                                <div class="aw-event" data-state="completed"><span class="aw-event-node" aria-hidden="true"><i data-lucide="check"></i></span><span class="sr-only">Completed: </span><strong>{{ $eventNames[$event['action']] ?? ucwords(str_replace(['_', '-'], ' ', $event['action'])) }}</strong><small>{{ $date($event['at'] ?? null) }} · {{ $name($event['actor'] ?? '') }}</small>@if(!empty($event['notes']))<p class="aw-preserve">{{ $event['notes'] }}</p>@endif</div>
                                @empty<p class="aw-muted">No activity recorded.</p>@endforelse
                                @foreach($nextSteps as $step)
                                <div class="aw-event" data-state="{{ $loop->first ? 'current' : 'future' }}" @if($loop->first) aria-current="step" @endif><span class="aw-event-node" aria-hidden="true"></span><span class="sr-only">{{ $loop->first ? 'Current: ' : 'Upcoming: ' }}</span><strong>{{ $step }}</strong><small>{{ $loop->first ? 'Current stage' : 'Upcoming stage' }}</small></div>
                                @endforeach
                            </div>
                        </div>
                    </article>
                </div>
            </section>
        </div>
    </div>
    @include('auditor.workspace-modals')
</div>
@include('auditee.evidence-preview-modal', ['closeLabel' => 'Back to evidence requests'])
@endsection
