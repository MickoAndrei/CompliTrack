@extends('layouts.app')
@section('title', 'Organization Registry')
@section('body-class', 'organization-registry-page')
@section('heading', 'Organization Registry')
@section('subtitle', 'IQA clusters, campuses, colleges, departments and System offices.')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/user-management.css') }}?v={{ filemtime(public_path('css/user-management.css')) }}">
<link rel="stylesheet" href="{{ asset('css/organization-registry.css') }}?v={{ filemtime(public_path('css/organization-registry.css')) }}">
<link rel="stylesheet" href="{{ asset('css/audit-plans.css') }}?v={{ filemtime(public_path('css/audit-plans.css')) }}">
@endpush
@section('content')
@php($readOnly = (int) auth()->user()->roleId === 1)
<section class="or-registry" x-data="organizationRegistry({ readOnly: @js($readOnly) })" x-init="load()" :aria-busy="loading">
    <div class="or-summary" aria-label="Filtered organization totals">
        @foreach (['total' => 'Organizations', 'active' => 'Active', 'inactive' => 'Inactive'] as $key => $label)
        <article class="metric-stat-card"><div class="or-metric-info"><span>{{ $label }}</span><strong x-text="loading || loadError ? '—' : summary().{{ $key }}"></strong></div><div class="or-metric-icon or-metric-{{ $key }}" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">@switch($key) @case('total')<path d="M3 21h18M5 21V5l7-2 7 2v16M9 8h.01M15 8h.01M9 12h.01M15 12h.01M9 16h.01M15 16h.01"/>@break @case('active')<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>@break @default<circle cx="12" cy="12" r="9"/><path d="M9 12h6"/>@endswitch</svg></div></article>
        @endforeach
    </div>
    <p x-page-notice="'warning'" class="or-notice" role="status" x-show="message" x-cloak x-text="message"></p>
    <p x-page-notice="'error'" class="or-error" role="alert" x-show="error" x-cloak x-text="error"></p>
    <div x-page-notice="'error'" class="or-error" role="alert" x-show="loadError" x-cloak><span x-text="loadError"></span> <button type="button" @click="load()" :disabled="loading">Retry registry</button></div>
    <article class="or-panel">
        <div class="or-toolbar">
            <label class="or-search"><span class="sr-only">Search organizations</span><i data-lucide="search" aria-hidden="true"></i><input type="search" x-model.debounce.300ms="search" placeholder="Search by name, code or parent"></label>
            <details class="or-filter-menu" @click.outside="$el.open = false" @keydown.escape.stop="$el.open = false; $el.querySelector('summary').focus()">
            <summary aria-label="Filters and sorting"><svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M7 12h10M10 17h4"/></svg><span>Filters &amp; sort</span></summary>
            <div class="or-filters">
            <label>Level<select x-model="levelFilter"><option value="">All levels</option><option value="cluster">IQA Clusters</option><option value="campus">Campuses</option><option value="college">Colleges / administrative offices</option><option value="unit">Departments / Office units</option></select></label>
            <label>Campus<select x-model="campusFilter"><option value="">All campuses</option><template x-for="campus in data.campuses" :key="key(campus)"><option :value="key(campus)" x-text="campus.campusName"></option></template></select></label>
            <label>IQA Cluster<select x-model="clusterFilter"><option value="">All clusters</option><option value="unresolved">Not recorded / unresolved</option><template x-for="cluster in data.clusters || []" :key="key(cluster)"><option :value="key(cluster)" x-text="cluster.name"></option></template></select></label>
            <label>Status<select x-model="statusFilter"><option value="">All statuses</option><option value="active">Active</option><option value="inactive">Inactive</option></select></label>
            <label>Sort by<select x-model="sortBy" @change="page = 1"><option value="code">Code</option><option value="label">Name</option><option value="level">Level / type</option><option value="parentLabel">Parent</option><option value="campusLabel">Campus</option><option value="clusterLabel">IQA Cluster</option></select></label>
            <label>Order<select x-model="sortDirection" @change="page = 1"><option value="asc">Ascending</option><option value="desc">Descending</option></select></label>
            <button type="button" @click="resetFilters()">Reset filters</button>
            </div>
            </details>
            @unless($readOnly)
            <button class="or-register-button" type="button" @click="openCreate()" :disabled="loading || busy || !!loadError"><svg aria-hidden="true" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h12M5 21V5l7-2 7 2v7M9 8h.01M15 8h.01M9 12h.01M15 12h.01M9 16h.01M15 16h.01M19 15v6M16 18h6"/></svg><span>Register organization</span></button>
            @endunless
        </div>
        <p role="status" x-show="loading">Loading registered organizations…</p>
        <p class="or-empty" x-show="!loading && !loadError && !filteredRows().length" x-cloak>No organizations match the current filters.</p>
        <div class="or-table-wrap" x-show="!loading && !loadError && filteredRows().length" x-cloak>
            <table class="or-table" data-no-sort><caption class="sr-only">Registered organizations and department management</caption><thead><tr>
                @foreach (['code' => 'Code', 'label' => 'Name', 'level' => 'Level / type', 'parentLabel' => 'Parent', 'campusLabel' => 'Campus', 'clusterLabel' => 'IQA Cluster'] as $key => $label)
                <th scope="col" :aria-sort="sortState('{{ $key }}')"><button type="button" @click="sort('{{ $key }}')">{{ $label }} <span aria-hidden="true" x-text="sortBy === '{{ $key }}' ? (sortDirection === 'asc' ? '↑' : '↓') : '↕'"></span></button></th>
                @endforeach
                <th scope="col">Status</th><th scope="col"><span class="sr-only">Actions</span></th>
            </tr></thead><tbody><template x-for="row in pageRows()" :key="row.level + key(row)"><tr>
                <td data-label="Code" x-text="row.code || 'Not recorded'"></td><td data-label="Name"><strong x-text="row.label"></strong></td>
                <td data-label="Level / type"><span x-text="levelName(row.level)"></span><small x-text="typeName(row)"></small></td>
                <td data-label="Parent" x-text="row.parentLabel || 'Not recorded'"></td><td data-label="Campus" x-text="row.campusLabel"></td>
                <td data-label="IQA Cluster" x-text="row.clusterLabel"></td><td data-label="Status"><span class="or-status" :class="{'is-active': row.isActive && !(data.governanceEnforced && row.level === 'college' && row.pilotEnabled === false), 'is-inactive': !row.isActive, 'is-scope-disabled': row.isActive && data.governanceEnforced && row.level === 'college' && row.pilotEnabled === false}" x-text="statusLabel(row)"></span></td>
                <td data-label="Actions"><button class="um-menu-trigger or-menu-trigger" type="button" @click="toggleMenu(row, $el)" :disabled="busy" aria-haspopup="menu" :aria-expanded="!!menuTarget && menuTarget.level === row.level && key(menuTarget) === key(row)" :aria-label="'Actions for ' + row.label"><span aria-hidden="true">&#8942;</span></button></td>
            </tr></template></tbody></table>
        </div>
        @include('components.partials.attention-pagination', [
            'label' => 'Organization pages', 'totalExpression' => 'filteredRows().length',
            'pageExpression' => 'Math.min(page, pageCount())', 'lastPageExpression' => 'pageCount()',
            'previousAction' => 'page--', 'nextAction' => 'page++', 'pageSizeAction' => 'page = 1',
            'visibilityExpression' => '!loading && !loadError && filteredRows().length > 0',
        ])
    </article>
    <div class="um-menu or-menu" x-ref="organizationMenu" popover="auto" role="menu" aria-label="Organization actions" @keydown="menuKey($event)" @toggle="if ($event.newState === 'closed') { menuTarget = null; menuTrigger = null; }">
        <button type="button" role="menuitem" @click="menuAction('details')">View organization details</button>
        @unless($readOnly)
        <button type="button" role="menuitem" @click="menuAction('edit')">Edit organization</button>
        <button type="button" role="menuitem" @click="menuAction('status')" :class="{'um-danger': menuTarget?.isActive}" x-text="menuTarget?.isActive ? 'Archive organization' : 'Restore organization'"></button>
        <button type="button" role="menuitem" x-show="data.governanceEnforced && menuTarget?.level === 'college'" @click="menuAction('scope')" x-text="menuTarget?.pilotEnabled ? 'Disable scope' : 'Enable scope'"></button>
        @endunless
    </div>
    @unless($readOnly)
    <details class="or-panel or-scope"><summary>Administrative scope</summary><form @submit.prevent="saveScopes()">
        <p>Choose the university, campus, college or unit scope for an Admin without an IQA cluster assignment.</p>
        <label>Admin account<select x-model="selectedUser" @change="selectUser()" required :disabled="loading || !!loadError"><option value="">Select Admin</option><template x-for="user in users" :key="key(user)"><option :value="key(user)" x-text="user.fullName"></option></template></select></label>
        <p>Create accounts in <a href="/super-admin/users">User Management</a>.</p>
        <label>Granted scopes<select multiple x-model="selectedScopes" size="8" :disabled="loading || !selectedUser || !!loadError"><option :value="'university:' + (data.university?.key || 'ustp')">University: USTP</option><template x-for="row in rows().filter(row => row.isActive && row.level !== 'cluster')" :key="row.level + key(row)"><option :value="row.level + ':' + key(row)" x-text="levelName(row.level) + ': ' + row.label + ' (' + row.parentLabel + ')'"></option></template></select></label>
        <button class="or-primary" type="submit" :disabled="busy || loading || !selectedUser || !!loadError">Save administrative scope</button>
    </form></details>

    <dialog class="um-dialog or-dialog" x-ref="organizationEditor" aria-labelledby="or-create-title" @cancel="if (busy) $event.preventDefault()" @close="parentOpen = false" @resize.window="positionParentResults()">
        <form @submit.prevent="create()"><header><div><span class="um-eyebrow">ORGANIZATION REGISTRY</span><h2 id="or-create-title">Register organization</h2></div><button class="um-close" type="button" @click="$refs.organizationEditor.close()" :disabled="busy" aria-label="Close registration">×</button></header>
        <div class="um-dialog-body" @scroll.passive="positionParentResults()"><p x-text="form.level === 'cluster' ? 'Register the IQA cluster, then edit its campuses to link them to it.' : form.level === 'campus' ? 'Enter the campus details and select its type.' : form.level === 'college' ? 'Choose the campus this college belongs to.' : 'Choose the college or Satellite Campus this department or office belongs to.'"></p>@if(config('organization.institutionalGovernanceEnabled'))<p x-show="form.level === 'college'">New college scopes start disabled.</p>@endif<p x-page-notice="'error'" class="or-error" role="alert" x-show="error" x-cloak x-text="error"></p><div class="or-form-grid">
            <label><span class="or-field-label">Level <span class="or-required" aria-hidden="true">*</span></span><select x-model="form.level" @change="resetParent(); resetMembership(); form.parentLevel = 'college'; form.kind = form.level === 'college' ? 'administrative_office' : form.level === 'unit' ? 'academic_department' : ''" required :disabled="busy"><option value="cluster">IQA Cluster</option><option value="campus">Campus</option><option value="college">College / administrative office</option><option value="unit">Department / Office unit</option></select></label>
            <label><span class="or-field-label">Name <span class="or-required" aria-hidden="true">*</span></span><input x-model="form.name" required maxlength="255" :disabled="busy"></label>
            <label><span class="or-field-label">Code <span class="or-required" aria-hidden="true">*</span></span><input x-model="form.code" required maxlength="50" :disabled="busy"></label>
            @if(config('organization.institutionalGovernanceEnabled'))
            <label x-show="form.level === 'cluster'"><span class="or-field-label">Institutional source reference <span class="or-required" aria-hidden="true">*</span></span><input x-model="form.sourceReference" maxlength="1000" :required="form.level === 'cluster'" :disabled="busy || form.level !== 'cluster'"></label>
            @endif
            <label x-show="form.level === 'campus'"><span class="or-field-label">Campus type <span class="or-required" aria-hidden="true">*</span></span><select x-model="form.campusType" :required="form.level === 'campus'" :disabled="busy"><option value="">Select campus type</option><option value="main">Main Campus</option><option value="major">Major Campus</option><option value="satellite">Satellite Campus</option></select></label>
            <label x-show="form.level === 'unit'"><span class="or-field-label">Parent level <span class="or-required" aria-hidden="true">*</span></span><select x-model="form.parentLevel" @change="resetParent(); form.kind = 'academic_department'" :required="form.level === 'unit'" :disabled="busy"><option value="college">College / administrative office</option><option value="campus">Satellite Campus</option></select></label>
            <div class="or-parent-search" x-show="['college', 'unit'].includes(form.level)" @click.outside="parentOpen = false">
                <div class="or-parent-control">
                    <label><span class="or-field-label">Parent <span class="or-required" aria-hidden="true">*</span></span>
                        <input type="search" x-model="parentSearch" :placeholder="form.level === 'college' ? 'Select a Main or Major Campus' : (form.parentLevel === 'campus' ? 'Select a Satellite Campus' : 'Select a college')"
                            autocomplete="off" :required="['college', 'unit'].includes(form.level)" :disabled="busy || !['college', 'unit'].includes(form.level)"
                            role="combobox" aria-autocomplete="list" aria-controls="or-parent-results" :aria-activedescendant="parentOpen && !parentLoading && parentResults.length ? 'or-parent-' + parentIndex : null" :aria-expanded="parentOpen"
                            @focus="searchParents()" @click="if (!parentOpen) searchParents()" @input="form.parentId = ''; parentOpen = true"
                            @input.debounce.300ms="if (parentOpen && !form.parentId) searchParents()"
                            @keydown.arrow-down.prevent="if (!parentOpen) searchParents(); else parentIndex = Math.min(parentIndex + 1, Math.max(0, parentResults.length - 1))"
                            @keydown.arrow-up.prevent="parentIndex = Math.max(0, parentIndex - 1)"
                            @keydown.enter.prevent="if (parentOpen && !parentLoading) chooseParent(parentResults[parentIndex])" @keydown.escape.stop="parentOpen = false"
                            @keydown.tab="parentOpen = false">
                    </label>
                    <div id="or-parent-results" x-ref="parentResults" class="or-parent-results" popover="manual" x-effect="syncParentPanel(parentOpen && !parentLoading)" role="listbox" aria-label="Registered parent organizations"><template x-for="(row, i) in parentResults" :key="row.id"><button type="button" role="option" :id="'or-parent-' + i" :aria-selected="i === parentIndex" @click="chooseParent(row)" x-text="row.name"></button></template><p x-show="!parentResults.length">No matching organizations.</p></div>
                </div>
                <p x-show="parentLoading" role="status">Searching…</p><p x-show="parentSearch && !form.parentId">Choose a result before saving.</p>
            </div>
            <label x-show="!['campus','cluster'].includes(form.level)"><span class="or-field-label">Type <span class="or-required" aria-hidden="true">*</span></span><select x-model="form.kind" :required="!['campus','cluster'].includes(form.level)" :disabled="busy"><template x-for="kind in form.level === 'college' ? [{value: 'administrative_office', label: 'Administrator Office'}, {value: 'department_office', label: 'Department Office'}] : [{value: 'academic_department', label: 'Department'}, {value: form.parentLevel === 'campus' ? 'office' : 'college_office', label: 'Office'}]" :key="kind.value"><option :value="kind.value" x-text="kind.label"></option></template></select></label>
            <div class="or-membership" x-show="form.level === 'campus'">
                @include('super-admin.partials.iqa-membership-fields', ['editing' => false])
            </div>
        </div></div><footer><button type="button" @click="$refs.organizationEditor.close()" :disabled="busy">Cancel</button><button class="or-primary" type="submit" :disabled="busy" x-text="busy ? 'Saving…' : 'Register organization'"></button></footer></form>
    </dialog>
    <dialog class="um-dialog or-dialog" x-ref="organizationRename" aria-labelledby="or-rename-title" @cancel="if (busy) $event.preventDefault()"><form @submit.prevent="saveName()"><header><h2 id="or-rename-title">Edit organization</h2><button class="um-close" type="button" @click="$refs.organizationRename.close()" :disabled="busy" aria-label="Close editing">×</button></header><div class="um-dialog-body"><p>Code and parent relationships are preserved.</p><p><strong x-text="selectedDetail?.code"></strong> · <span x-text="selectedDetail?.parentLabel"></span></p><p x-page-notice="'error'" class="or-error" role="alert" x-show="error" x-cloak x-text="error"></p><label><span class="or-field-label">Name <span class="or-required" aria-hidden="true">*</span></span><input x-model="editName" required maxlength="255" :disabled="busy"></label><div x-show="selectedDetail?.level === 'cluster'"><label>Description<textarea x-model="editDescription" maxlength="3000"></textarea></label>@if(config('organization.institutionalGovernanceEnabled'))<label>Institutional source reference<input x-model="editSource" :required="selectedDetail?.level === 'cluster'" maxlength="1000"></label>@endif</div>
        <div x-show="selectedDetail?.level === 'campus'"><label>Campus type<select x-model="editCampusType" :disabled="busy"><option value="">Not recorded</option><option value="main">Main Campus</option><option value="major">Major Campus</option><option value="satellite">Satellite Campus</option></select></label>
            @include('super-admin.partials.iqa-membership-fields', ['editing' => true])
        </div></div><footer><button type="button" @click="$refs.organizationRename.close()" :disabled="busy">Cancel</button><button class="or-primary" type="submit" :disabled="busy" x-text="busy ? 'Saving...' : membershipNeedsConfirmation ? 'Confirm change and save' : 'Save changes'"></button></footer></form></dialog>
    @endunless
    <dialog class="um-dialog or-dialog" x-ref="organizationDetails" aria-labelledby="organization-detail-title"><header><h2 id="organization-detail-title">Organization details</h2><button class="um-close" type="button" @click="$refs.organizationDetails.close()" aria-label="Close details">×</button></header><div class="um-dialog-body"><dl class="um-detail-grid">
        <div><dt>Name</dt><dd x-text="selectedDetail?.label"></dd></div><div><dt>Code</dt><dd x-text="selectedDetail?.code || 'Not recorded'"></dd></div><div><dt>Level</dt><dd x-text="levelName(selectedDetail?.level)"></dd></div><div x-show="selectedDetail?.level === 'campus'"><dt>Campus type</dt><dd x-text="typeName(selectedDetail || {}) || 'Not recorded'"></dd></div><div><dt>Parent</dt><dd x-text="selectedDetail?.parentLabel || 'Not recorded'"></dd></div><div><dt>Campus</dt><dd x-text="selectedDetail?.campusLabel"></dd></div><div><dt>Status</dt><dd x-text="selectedDetail ? statusLabel(selectedDetail) : ''"></dd></div>
        <div><dt>IQA Cluster</dt><dd x-text="selectedDetail?.clusterLabel"></dd></div><div x-show="data.governanceEnforced && selectedDetail?.sourceReference"><dt>Institutional source</dt><dd x-text="selectedDetail?.sourceReference"></dd></div><div x-show="selectedDetail?.description"><dt>Description</dt><dd x-text="selectedDetail?.description"></dd></div><div x-show="data.governanceEnforced && selectedDetail?.level === 'cluster'"><dt>Source verification</dt><dd x-text="selectedDetail?.verificationStatus || 'Not recorded'"></dd></div>
    </dl><section x-show="selectedDetail?.iqaCluster?.history?.length"><h3>Membership history</h3><p>Previous cluster assignments and saved audit history are preserved.</p><ol class="or-membership-history"><template x-for="entry in selectedDetail?.iqaCluster?.history || []" :key="entry.id"><li><strong x-text="entry.clusterName || 'Unresolved membership'"></strong><span x-show="data.governanceEnforced" x-text="entry.verificationStatus"></span><span x-show="data.governanceEnforced" x-text="'Institutional effective date: ' + (entry.effectiveDate || 'Not recorded') + '; expiration: ' + (entry.expirationDate || 'Not recorded')"></span><span x-text="'Recorded: ' + (entry.recordedAt || 'Not recorded')"></span><span x-show="data.governanceEnforced" x-text="'Source: ' + (entry.sourceReference || 'Not recorded')"></span><span x-show="data.governanceEnforced && entry.justification" x-text="entry.justification"></span><span x-show="data.governanceEnforced && entry.verifiedAt" x-text="'Verified: ' + entry.verifiedAt"></span></li></template></ol></section></div><footer><button type="button" @click="$refs.organizationDetails.close()">Close</button></footer></dialog>
</section>
@endsection
@push('scripts')
<script src="{{ asset('js/organization-registry.js') }}?v={{ hash_file('sha256', public_path('js/organization-registry.js')) }}"></script>
@endpush
