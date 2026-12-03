@extends('layouts.app')
@section('title', 'Organization Registry')
@section('heading', 'Organization Registry')
@section('subtitle', 'Manage registered organizational relationships and status.')
@section('content')
<section class="app-view-panel active space-y-6" x-data="organizationRegistry()" x-init="load()">
    <p>Register approved organizational units here. New colleges and administrative offices start disabled. Enabling a scope configures availability; it does not establish deployment or validation.</p>
    <p role="status" x-text="message"></p>
    <form @submit.prevent="create()" class="grid gap-3 md:grid-cols-2">
        <label>Level<select x-model="form.level" @change="resetParent()" required><option value="campus">Campus</option><option value="college">College / Administrative Office</option><option value="unit">Department / Organizational Unit</option></select></label>
        <label>Name <span aria-hidden="true">*</span><input x-model="form.name" required maxlength="255"></label>
        <label>Code <span aria-hidden="true">*</span><input x-model="form.code" required maxlength="50"></label>
        <label x-show="form.level === 'unit'">Parent level<select x-model="form.parentLevel" @change="resetParent(); if (form.parentLevel === 'campus') form.kind = 'office'"><option value="college">College / administrative office</option><option value="campus">Campus (office only)</option></select></label>
        <div x-show="form.level !== 'campus'" @click.outside="parentOpen = false"><label>Parent <span aria-hidden="true">*</span><input type="search" x-model="parentSearch" placeholder="Search registered organizations" autocomplete="off" :required="form.level !== 'campus'" role="combobox" :aria-expanded="parentOpen" @focus="searchParents()" @input="form.parentId = ''; parentOpen = true" @input.debounce.300ms="searchParents()" @keydown.arrow-down.prevent="parentIndex = Math.min(parentIndex + 1, Math.max(0, parentResults.length - 1))" @keydown.arrow-up.prevent="parentIndex = Math.max(0, parentIndex - 1)" @keydown.enter.prevent="chooseParent(parentResults[parentIndex])" @keydown.escape="parentOpen = false"></label><p x-show="parentLoading" role="status">Searching...</p><div x-show="parentOpen && !parentLoading" role="listbox" x-cloak><template x-for="(row, i) in parentResults" :key="row.id"><button type="button" role="option" :aria-selected="i === parentIndex" @click="chooseParent(row)" x-text="row.name"></button></template><p x-show="!parentResults.length">No matching organizations.</p></div><p x-show="parentSearch && !form.parentId">Choose a result before saving.</p></div>
        <label x-show="form.level !== 'campus'">Type<select x-model="form.kind"><option value="">Default for level</option><template x-for="kind in form.level === 'college' ? ['college', 'administrative_office'] : ['academic_department', 'college_office', 'office', 'organizational_unit']" :key="kind"><option :value="kind" x-text="kind.replaceAll('_', ' ')"></option></template></select></label>
        <button type="submit" :disabled="busy">Register organization</button>
    </form>
    <div class="grid gap-3 md:grid-cols-2"><label>Search organizations<input type="search" x-model.debounce.300ms="search" placeholder="Search by name or parent"></label><label>Status<select x-model="statusFilter"><option value="">All statuses</option><option value="active">Active</option><option value="inactive">Inactive</option></select></label></div>
    <p x-show="!filteredRows().length" x-cloak>No organizations match the current filters.</p>
    <div class="overflow-x-auto"><table class="w-full"><thead><tr><th>Level</th><th>Name</th><th>Parent</th><th>Status</th><th>Actions</th></tr></thead><tbody>
        <template x-for="row in filteredRows()" :key="row.level + key(row)"><tr><td x-text="row.level"></td><td><input :aria-label="'Name of ' + row.label" x-model="row.label" maxlength="255"></td><td x-text="row.parentLabel"></td><td x-text="row.isActive ? (row.level === 'college' ? (row.pilotEnabled ? 'Enabled scope' : 'Disabled scope') : 'Active') : 'Inactive'"></td><td>
            <button type="button" @click="selectedDetail = row; $refs.organizationDetails.showModal()">View details</button> <button type="button" @click="update(row, {name: row.label})" :disabled="busy">Save name</button>
            <button type="button" @click="update(row, {isActive: !row.isActive})" :disabled="busy" x-text="row.isActive ? 'Deactivate' : 'Reactivate'"></button>
            <button type="button" x-show="row.level === 'college'" @click="update(row, {pilotEnabled: !row.pilotEnabled})" :disabled="busy" x-text="row.pilotEnabled ? 'Disable scope' : 'Enable scope'"></button>
        </td></tr></template>
    </tbody></table></div>
    <dialog x-ref="organizationDetails" aria-labelledby="organization-detail-title"><h2 id="organization-detail-title">Organization details</h2><p x-text="selectedDetail?.label"></p><p x-text="'Level: ' + (selectedDetail?.level || '')"></p><p x-text="'Parent: ' + (selectedDetail?.parentLabel || 'Not recorded')"></p><p x-text="'Status: ' + (selectedDetail?.isActive ? 'Active' : 'Inactive')"></p><button type="button" @click="$refs.organizationDetails.close()">Close</button></dialog>
    <form @submit.prevent="saveScopes()" class="grid gap-3">
        <h2>Administrative scope</h2><p>Choose the exact university, campus, college, or unit scope for an Admin. Audit reviewer assignments and employment membership remain separate.</p>
        <label>Admin account<select x-model="selectedUser" @change="selectUser()" required><option value="">Select Admin</option><template x-for="user in users" :key="key(user)"><option :value="key(user)" x-text="user.fullName"></option></template></select></label>
        <p>Create accounts in <a href="/super-admin/users">User Management</a>.</p>
        <label>Granted scopes<select multiple x-model="selectedScopes" size="8"><option :value="'university:' + (data.university?.key || 'ustp')">University: USTP</option><template x-for="row in rows().filter(row => row.isActive)" :key="row.level + key(row)"><option :value="row.level + ':' + key(row)" x-text="row.level + ': ' + row.label + ' (' + row.parentLabel + ')'"></option></template></select></label>
        <button type="submit" :disabled="busy || !selectedUser">Save administrative scope</button>
    </form>
</section>
@endsection
@push('scripts')
<script src="{{ asset('js/organization-registry.js') }}?v={{ filemtime(public_path('js/organization-registry.js')) }}"></script>
@endpush
