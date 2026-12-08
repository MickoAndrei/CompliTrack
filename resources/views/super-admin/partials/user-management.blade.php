<div class="um-page" :aria-busy="loading" x-data="{
    filterObserver: null,
    init() {
        const page = this.$el;
        const filters = page.querySelector('.um-filters');
        this.filterObserver = new ResizeObserver(() => {
            page.style.setProperty('--um-filter-height', `${filters.getBoundingClientRect().height}px`);
        });
        this.filterObserver.observe(filters);
    },
    destroy() { this.filterObserver?.disconnect(); }
}">
    <div class="um-summary">
        @foreach ([['total', 'Total Users', 'users', 'purple'], ['active', 'Active Users', 'user-round-check', 'green'], ['auditors', 'Auditors', 'clipboard-check', 'blue'], ['auditees', 'Auditees', 'building-2', 'slate']] as [$key, $label, $icon, $color])
        <article class="metric-stat-card" data-summary="{{ $key }}"><div class="metric-info"><span class="metric-label">{{ $label }}</span><strong class="metric-number color-dark" x-text="summary?.{{ $key }} ?? '—'"></strong></div><div class="metric-icon-box {{ $color }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></div></article>
        @endforeach
    </div>
    <p x-page-notice="successPopupType" class="um-notice" role="status" x-show="successPopupVisible" x-cloak x-text="successPopupMessage"></p>
    <div class="um-filters ct-filter-toolbar" :class="{'um-filters-joined': !initialLoading && (!error || telemetryHasData) && rows.length}">
        <label class="um-search ct-filter-search"><span class="sr-only">Search users</span><i data-lucide="search" aria-hidden="true"></i><input type="search" x-model="search" @input.debounce.350ms="load(1)" maxlength="255" placeholder="Name, email or user code"></label>
        <x-filter-popover>
        <label>Primary role<select x-model="filters.roleId" @change="load(1)"><option value="">All roles</option>@foreach ([0 => 'Super Admin', 1 => 'Admin', 2 => 'Auditor', 3 => 'Auditee'] as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
        <label>Department / office<select x-model="filters.departmentId" @change="load(1)"><option value="">All departments / offices</option><template x-for="unit in options.departments" :key="unit._id"><option :value="unit._id" x-text="unit.name"></option></template></select></label>
        <label>Position<select x-model="filters.responsibility" @change="load(1)"><option value="">All positions</option><template x-for="responsibility in options.responsibilities" :key="responsibility"><option :value="responsibility" x-text="responsibilityName(responsibility)"></option></template></select></label>
        <label>Account status<select x-model="filters.status" @change="load(1)"><option value="">All statuses</option><option value="active">Active</option><option value="inactive">Inactive</option></select></label>
        <button class="um-secondary" type="button" @click="clearUserFilters()">Clear filters</button>
        </x-filter-popover>
        <button class="um-primary user-create-trigger" type="button" @click="startUserCreate()" :disabled="loading || !summary"><i data-lucide="user-round-plus" aria-hidden="true"></i>Create User</button>
    </div>
    <div class="um-loading" x-show="initialLoading"><span class="sr-only" role="status">Loading users...</span><x-dashboard-skeleton type="table" :columns="7" /></div>
    <div x-page-notice class="um-error" role="alert" x-show="error" x-cloak><p x-text="error"></p><button class="um-secondary" type="button" @click="load()">Retry</button></div>
    <div class="um-empty" x-show="!initialLoading && (!error || telemetryHasData) && rows.length === 0" x-cloak>
        <i data-lucide="search-x" aria-hidden="true"></i>
        <p>No users match these filters. Try a different search or clear the filters.</p>
    </div>
    <div class="um-table-wrap" x-show="!initialLoading && (!error || telemetryHasData) && rows.length" x-cloak>
        <table class="um-table"><thead><tr><th>Full Name</th><th>Email</th><th>Primary Role</th><th>Position</th><th>Assigned Cluster / College /<br>Department / Office</th><th>Account Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
            <tbody><template x-for="row in rows" :key="row._id"><tr>
                <td data-label="Full Name"><strong x-text="row.fullName"></strong><small x-text="row.userCode || 'No user code recorded'"></small></td>
                <td data-label="Email"><span class="um-email" :title="row.email" x-text="row.email"></span></td>
                <td data-label="Primary Role"><span class="um-role" :class="roleClass(row.roleId)" x-text="roleName(row.roleId)"></span><small x-show="row.isAuditTeamLeader">Audit Team Leader</small></td>
                <td data-label="Position" :title="assignmentNames(row)" x-text="responsibilityName(row.archiveResponsibility)"></td>
                <td data-label="Assigned Organization" x-text="assignmentNames(row)"></td>
                <td data-label="Account Status"><span class="um-status" :class="{'is-inactive': !row.isActive}" x-text="row.isActive ? 'Active' : 'Inactive'"></span></td>
                <td data-label="Actions"><button class="um-menu-trigger" type="button" @click="toggleUserMenu(row, $el)" aria-haspopup="menu" :aria-expanded="menuTarget?._id === row._id" :aria-label="`Actions for ${row.fullName}`"><span aria-hidden="true">&#8942;</span></button></td>
            </tr></template></tbody>
        </table>
    </div>
    @include('components.partials.attention-pagination', ['label' => 'User pages'])
</div>
<div class="um-menu" x-ref="userMenu" popover="auto" role="menu" aria-label="User actions" @keydown="menuKey($event)" @toggle="if ($event.newState === 'closed') menuTarget = null">
    <button role="menuitem" type="button" @click="viewUser(menuTarget)">View User Details</button><button role="menuitem" type="button" @click="startUserEdit(menuTarget)">Edit user</button><button role="menuitem" type="button" @click="requestUserAction('reset', menuTarget)">Send activation or password reset link</button>
    <button role="menuitem" type="button" x-show="menuTarget?.isActive" :disabled="!menuTarget?.canDeactivate || menuTarget?._id === @js((string) auth()->id())" @click="requestUserAction('deactivate', menuTarget)" class="um-danger">Deactivate account</button>
    <button role="menuitem" type="button" x-show="menuTarget && !menuTarget.isActive" @click="requestUserAction('reactivate', menuTarget)">Activate User</button>
</div>
<dialog class="um-dialog" x-ref="userEditor" @focusin="keepUserFieldVisible($event)" aria-labelledby="um-editor-title" @cancel="if (saving) $event.preventDefault()">
    <form @submit.prevent="reviewingUser ? saveUser() : reviewUser()">
        <header><div><span class="um-eyebrow">USER ACCOUNT</span><h2 id="um-editor-title" x-text="userForm._id ? 'Edit User' : 'Create User'"></h2></div><button class="um-close" type="button" :disabled="saving" @click="$refs.userEditor.close()" aria-label="Close user editor"><i data-lucide="x" aria-hidden="true"></i></button></header>
        <div class="um-dialog-body">
            <p class="um-required-note" x-show="!reviewingUser"><span class="um-required" aria-hidden="true">*</span> Required field</p>
            <div x-page-notice class="um-error" role="alert" tabindex="-1" x-show="formError" x-cloak><p x-text="formError"></p><ul><template x-for="(errors, field) in fieldErrors" :key="field"><li x-text="errors.join(' ')"></li></template></ul></div>
            <fieldset :disabled="saving || reviewingUser || creationOutcomeUnknown" x-show="!reviewingUser"><legend>Account Information</legend><div class="um-fields"><label><span>Full name&nbsp;<span class="um-required" aria-hidden="true">*</span></span><input x-model="userForm.fullName" required maxlength="255" autocomplete="name" :aria-invalid="!!fieldErrors.fullName"><span class="um-field-error" x-show="fieldErrors.fullName" x-text="fieldErrors.fullName?.join(' ')"></span></label><label><span>Email address&nbsp;<span class="um-required" aria-hidden="true">*</span></span><input x-model="userForm.email" @input="emailChanged()" @blur="checkEmail()" type="email" required maxlength="255" autocomplete="email" aria-describedby="um-email-status" :aria-invalid="!!fieldErrors.email || emailCheckText === 'Invalid email format' || emailCheckText === 'Email already registered'"><span id="um-email-status" role="status" aria-live="polite" x-text="emailCheckText"></span><span class="um-field-error" x-show="fieldErrors.email" x-text="fieldErrors.email?.join(' ')"></span></label></div><p x-show="originalUser?.userCode" x-text="`User code: ${originalUser?.userCode || ''}`"></p></fieldset>
            <fieldset :disabled="saving || reviewingUser || creationOutcomeUnknown" x-show="!reviewingUser"><legend>Organizational Affiliation</legend><div class="um-fields">
                <label>Position<select x-model="userForm.archiveResponsibility" @change="changeResponsibility()" aria-describedby="um-responsibility-hint"><option value="">Not assigned</option><template x-for="responsibility in options.responsibilities" :key="responsibility"><option :value="responsibility" x-text="responsibilityName(responsibility)"></option></template></select><span id="um-responsibility-hint" class="um-field-hint">Select a position to show its relevant organizational fields.</span></label>
                <div x-show="clusterPosition()">
                    <label><span>IQA Cluster <span class="um-required" aria-hidden="true">*</span></span>
                        <select x-model="userForm.archiveCluster" @change="changeCluster()" :required="clusterPosition()"
                            :disabled="userOptionsLoading || !options.clusters?.length" :aria-invalid="!!fieldErrors.archiveCluster" aria-describedby="um-cluster-status">
                            <option value="" x-text="userOptionsLoading ? 'Loading clusters…' : options.clusters?.length ? 'Choose a cluster' : 'No active IQA clusters'">Choose a cluster</option>
                            <template x-for="cluster in options.clusters || []" :key="cluster.id"><option :value="cluster.id" x-text="cluster.name"></option></template>
                        </select>
                        <span class="um-field-error" x-show="fieldErrors.archiveCluster" x-text="fieldErrors.archiveCluster?.join(' ')"></span>
                    </label>
                    <div id="um-cluster-status" class="um-field-hint" x-show="!userOptionsLoading && (!options.clusters?.length || (originalUser?.archiveCluster && !selectedCluster()))">
                        <p x-show="!options.clusters?.length">Register an IQA cluster and link its campuses before assigning this account.</p>
                        <p x-show="options.clusters?.length && originalUser?.archiveCluster && !selectedCluster()">The saved cluster is unavailable. Select an active cluster.</p>
                    </div>
                </div>
                <div x-show="collegeResponsibility() && !clusterPosition()"><x-user-organization-search label="College" placeholder="Search colleges..." model="userForm.archiveCollegeIds[0]" items="options.colleges" required="collegeResponsibility() && !clusterPosition()" error="archiveCollegeIds" /></div>
                <div x-show="!collegeResponsibility() && userForm.archiveResponsibility === 'department_head'"><x-user-organization-search label="Department / office" placeholder="Search departments or offices..." model="userForm.archiveUnitIds[0]" items="headUnits()" required="userForm.archiveResponsibility === 'department_head' && (!originalUser || originalUser.archiveResponsibility !== userForm.archiveResponsibility || originalUser.archiveUnitIds?.length)" error="archiveUnitIds" after="if (!originalUser?.isAuditTeamLeader && Number(userForm.roleId) !== 2) userForm.departmentId = userForm.archiveUnitIds[0]" /></div>
                <div x-show="Number(userForm.roleId) === 2 || (!collegeResponsibility() && userForm.archiveResponsibility !== 'department_head')"><x-user-organization-search label="Campus" placeholder="Search campuses..." model="orgCampusFilter" items="options.campuses || []" after="orgCollegeFilter = ''; if (!originalUser?.isAuditTeamLeader) userForm.departmentId = ''" /></div>
                <div x-show="Number(userForm.roleId) === 2 || (!collegeResponsibility() && userForm.archiveResponsibility !== 'department_head')"><x-user-organization-search label="College (if applicable)" placeholder="Search colleges..." model="orgCollegeFilter" items="options.colleges.filter(college => !orgCampusFilter || college.campusId === orgCampusFilter)" after="if (!originalUser?.isAuditTeamLeader) userForm.departmentId = ''" /></div>
                <div x-show="Number(userForm.roleId) === 2 || (!collegeResponsibility() && userForm.archiveResponsibility !== 'department_head')"><x-user-organization-search label="Home department / office" placeholder="Search departments or offices..." model="userForm.departmentId" items="filteredUnits(availableUnits())" empty-message="No matching departments or offices. Check the selected campus and college." required="!userForm._id && (Number(userForm.roleId) === 2 || (!collegeResponsibility() && Number(userForm.roleId) !== 0 && userForm.archiveResponsibility !== 'department_head' && !(Number(userForm.roleId) === 1 && userForm.administrativeScopes.length)))" disabled="!!originalUser?.isAuditTeamLeader" error="departmentId" /></div>
            </div><p x-show="collegeResponsibility() && !clusterPosition()">College-level positions apply to the selected college, not an individual department.</p><p x-show="Number(userForm.roleId) === 2">Auditors receive access only to explicitly assigned audits and permitted evidence.</p></fieldset>
            <fieldset :disabled="saving || reviewingUser || creationOutcomeUnknown" x-show="!reviewingUser"><legend>Account Access</legend><div class="um-fields">
                <label><span>Primary account role&nbsp;<span class="um-required" aria-hidden="true">*</span></span><select x-model.number="userForm.roleId" @change="changePrimaryRole()" :disabled="!!originalUser && (Number(originalUser.roleId) === 0 || !!originalUser.isAuditTeamLeader)" aria-describedby="um-role-hint" required>@foreach ([0 => 'Super Admin', 1 => 'Admin', 2 => 'Auditor', 3 => 'Auditee'] as $id => $name)<option :value="{{ $id }}">{{ $name }}</option>@endforeach</select><span id="um-role-hint" class="um-field-hint" x-show="originalUser && (Number(originalUser.roleId) === 0 || originalUser.isAuditTeamLeader)"><i data-lucide="lock-keyhole" aria-hidden="true"></i><span x-text="Number(originalUser?.roleId) === 0 ? 'Locked: Super Admin accounts cannot be demoted.' : 'Locked to preserve the Audit Team Leader role and audit assignments.'"></span></span></label>
                <div class="um-account-field" x-show="userForm._id"><span>Account status</span><p x-text="userForm.isActive ? 'Active' : 'Inactive'"></p><span class="um-field-hint">Use the account action menu to change status.</span></div>
            </div>
            </fieldset><fieldset x-show="!reviewingUser && Number(userForm.roleId) === 1 @unless(config('organization.institutionalGovernanceEnabled')) &amp;&amp; !clusterPosition() @endunless" :disabled="saving || reviewingUser || creationOutcomeUnknown || Number(userForm.roleId) !== 1"><legend>Administrative access</legend>@if(config('organization.institutionalGovernanceEnabled'))<p>Recorded details are unverified. Authorized personnel must independently verify designation evidence and scope.</p><div class="um-fields"><label><span class="um-label-row"><span>Designation Reference</span><button type="button" class="um-info" @click="$refs.designationHelp.hidden = !$refs.designationHelp.hidden" aria-label="About designation reference">&#9432;</button></span><input type="search" placeholder="Verified references unavailable" disabled><span class="um-field-hint" x-show="userForm.designationReference" x-text="`Legacy reference (unverified): ${userForm.designationReference}`"></span><span class="um-field-hint">Designation selection is unavailable until the institution establishes how authorization evidence is verified.</span><span x-ref="designationHelp" hidden>Enter the official document or authorization reference establishing the designation. Recording a reference does not verify authority.</span><span class="um-field-error" x-show="fieldErrors.designationReference" x-text="fieldErrors.designationReference?.join(' ')"></span></label><label><span class="um-label-row"><span>Issuing Authority</span><button type="button" class="um-info" @click="$refs.issuerHelp.hidden = !$refs.issuerHelp.hidden" aria-label="About issuing authority">&#9432;</button></span><input type="search" placeholder="Verified issuers unavailable" disabled><span class="um-field-hint" x-show="userForm.issuingAuthority" x-text="`Legacy issuer (unverified): ${userForm.issuingAuthority}`"></span><span class="um-field-hint">An office is not automatically an authorized issuer.</span><span x-ref="issuerHelp" hidden>Enter the official or office responsible for issuing the designation. The information is not automatically verified.</span><span class="um-field-error" x-show="fieldErrors.issuingAuthority" x-text="fieldErrors.issuingAuthority?.join(' ')"></span></label></div>
            <div class="um-fields"><label>Effective date (if recorded)<input type="date" x-model="userForm.designationEffectiveDate"><span class="um-field-error" x-show="fieldErrors.designationEffectiveDate" x-text="fieldErrors.designationEffectiveDate?.join(' ')"></span></label><label>Expiration date (if recorded)<input type="date" x-model="userForm.designationExpirationDate" :min="userForm.designationEffectiveDate || null"><span class="um-field-error" x-show="fieldErrors.designationExpirationDate" x-text="fieldErrors.designationExpirationDate?.join(' ')"></span></label></div>
            @endif
            <div class="um-audit-assignment" x-show="!clusterPosition()" x-cloak @click.outside="scopeOpen = false">
                <h3>Authorized administrative scope</h3>
                <p>Select the organizations this administrator manages. Audit-plan approval remains a separate permission.</p>
                <label for="um-scope-search">Search registered departments and offices</label>
                <input id="um-scope-search" x-ref="scopeSearch" type="search" x-model="scopeSearch"
                    @focus="scopeOpen = true" @click="scopeOpen = true" @input="scopeIndex = 0; scopeOpen = true"
                    @keydown.arrow-down.prevent="if (!scopeOpen) { scopeOpen = true; scopeIndex = 0 } else scopeIndex = Math.min(scopeIndex + 1, Math.max(0, scopeResults().length - 1))"
                    @keydown.arrow-up.prevent="scopeOpen = true; scopeIndex = Math.max(0, scopeIndex - 1)"
                    @keydown.enter.prevent="if (scopeOpen && !userOptionsLoading) addScope(scopeResults()[scopeIndex])"
                    @keydown.escape="if (scopeOpen) { $event.preventDefault(); $event.stopPropagation(); scopeOpen = false }"
                    @keydown.tab="scopeOpen = false"
                    role="combobox" aria-autocomplete="list" aria-controls="um-scope-results" :aria-expanded="scopeOpen"
                    :aria-activedescendant="scopeOpen && !userOptionsLoading && scopeResults()[scopeIndex] ? 'um-scope-option-' + scopeIndex : null"
                    autocomplete="off" placeholder="Search departments or offices">
                <p role="status" x-show="userOptionsLoading">Loading organizations...</p>
                <div id="um-scope-results" role="listbox" x-show="scopeOpen && !userOptionsLoading">
                    <template x-for="(unit, index) in scopeResults()" :key="unit._id"><button type="button" role="option" tabindex="-1" :id="'um-scope-option-' + index" :aria-selected="index === scopeIndex" @mousedown.prevent @click="addScope(unit)" x-text="unit.name"></button></template>
                    <p x-show="!scopeResults().length">No matching available units.</p>
                </div>
                <p x-text="`${userForm.administrativeScopes.length} selected`"></p>
                <div class="um-selected-units"><template x-for="(scope, index) in userForm.administrativeScopes" :key="scope.level + ':' + scope.organizationId"><span class="um-selected-unit"><span x-text="scopeLabel(scope)"></span><button type="button" @click="removeScope(index)" :aria-label="'Remove ' + scopeLabel(scope)">&times;</button></span></template></div>
                <span class="um-field-hint" x-show="fieldErrors.administrativeScopes" x-text="fieldErrors.administrativeScopes?.join(' ')"></span>
            </div>
            </fieldset>
            <div x-show="!reviewingUser && Number(userForm.roleId) === 1">
                <p class="um-account-note" x-show="!userForm._id">An account activation link valid for 24 hours will be emailed to the user.</p>
                <p class="um-account-note" x-show="userForm._id">Passwords are managed through the existing password reset flow. Positions do not change the primary role.</p>
                <p class="um-account-note" x-show="originalUser?.isAuditTeamLeader">This Admin is an Audit Team Leader. Its role and audit assignments are protected.</p>
            </div>
            <section x-show="reviewingUser" x-cloak x-ref="userReview" tabindex="-1"><h3>Review account</h3><dl class="um-detail-grid"><div><dt>Full name</dt><dd x-text="userForm.fullName"></dd></div><div><dt>Email</dt><dd x-text="userForm.email"></dd></div><div><dt>Account role</dt><dd x-text="roleName(userForm.roleId)"></dd></div><div><dt>Account status</dt><dd x-text="userForm.isActive ? 'Active' : 'Inactive'"></dd></div><div x-show="clusterPosition()"><dt>IQA Cluster</dt><dd x-text="selectedCluster()?.name"></dd></div><div><dt>Home department / office</dt><dd x-text="options.departments.find(unit => unit._id === userForm.departmentId)?.name || 'Not selected'"></dd></div><div x-show="Number(userForm.roleId) === 1 && !clusterPosition()"><dt>Administrative scopes</dt><dd x-text="`${userForm.administrativeScopes.length} selected`"></dd></div></dl><p x-show="Number(userForm.roleId) === 1">Plan preparation currently depends on an active Admin account and resolved administrative scope. Administrative scope does not grant plan approval.</p></section>
        </div><footer><button class="um-secondary" type="button" :disabled="saving" @click="reviewingUser ? reviewingUser = false : $refs.userEditor.close()" x-text="reviewingUser ? 'Back to edit' : 'Cancel'"></button><button class="um-primary user-create-submit" type="submit" :disabled="saving || (!creationOutcomeUnknown && clusterPosition() && (userOptionsLoading || !selectedCluster()))" x-text="saving ? 'Saving...' : creationOutcomeUnknown ? 'Check creation result' : (reviewingUser ? (userForm._id ? 'Save changes' : 'Create User') : 'Review account')"></button></footer>
    </form>
</dialog>
<dialog class="um-dialog" x-ref="userDetails" aria-labelledby="um-details-title" @close="detailRequest++" @cancel="if (designationSaving || (designationForm &amp;&amp; !window.confirm('Discard unrecorded designation metadata?'))) $event.preventDefault()">
    <header><div><span class="um-eyebrow">ACCOUNT OVERVIEW</span><h2 id="um-details-title">User Details</h2></div><button class="um-close" type="button" :disabled="designationSaving" @click="if (!designationForm || window.confirm('Discard unrecorded designation metadata?')) $refs.userDetails.close()" aria-label="Close user details"><i data-lucide="x" aria-hidden="true"></i></button></header>
    <div class="um-dialog-body" :aria-busy="detailLoading"><x-dashboard-skeleton type="activity" x-show="detailLoading" /><p x-page-notice class="um-error" role="alert" x-show="detailError" x-cloak x-text="detailError"></p>
        <template x-if="details"><div class="um-details-content">
            <section><h3>Account Information</h3><dl class="um-detail-grid">@foreach (['fullName' => 'Full name', 'email' => 'Email', 'userCode' => 'User code'] as $key => $label)<div><dt>{{ $label }}</dt><dd x-text="details.{{ $key }} || 'Not recorded'"></dd></div>@endforeach<div><dt>Primary role</dt><dd x-text="details.scope.primaryRole"></dd></div><div><dt>Account status</dt><dd x-text="details.isActive ? 'Active' : 'Inactive'"></dd></div><div><dt>Created</dt><dd x-text="userDate(details.createdAt || details.created_at)"></dd></div><div><dt>Last login</dt><dd x-text="userDate(details.lastLoginAt)"></dd></div><div><dt>Last updated</dt><dd x-text="userDate(details.updatedAt || details.updated_at)"></dd></div></dl></section>
            <section x-show="Number(details.roleId) === 1"><h3>Audit plan preparation prerequisites</h3><p x-text="details.auditPlanPreparation?.currentPolicyAllows ? 'The current access policy allows preparation.' : 'The current access policy does not allow preparation.'"></p><ul><li x-text="details.auditPlanPreparation?.activeAccount ? 'Account active' : 'Account inactive'"></li><li x-text="`${details.auditPlanPreparation?.resolvedUnitCount ?? 0} active units in resolved administrative scope`"></li><li x-text="details.auditPlanPreparation?.scopeStatus"></li>@if(config('organization.institutionalGovernanceEnabled'))<li>Verified institutional designation: verification is not implemented.</li>@endif<li>Eligible working plan document: not checked here.</li></ul><p>Preparation access does not grant approval or publication authority.</p></section>
            <section>
                <h3>Positions</h3>
                <dl class="um-detail-grid">
                    <div><dt>Position</dt><dd x-text="responsibilityName(details.archiveResponsibility)"></dd></div>
                    <div><dt x-text="details.archiveResponsibility === 'cluster_administrator' ? 'Cluster' : ['college_dean', 'college_secretary'].includes(details.archiveResponsibility) ? 'College' : 'Department/Office'"></dt><dd x-text="assignmentNames(details)"></dd></div>
                    <div x-show="details.officeName"><dt>Office</dt><dd x-text="details.officeName"></dd></div>
                </dl>
            </section>
            @if(config('organization.institutionalGovernanceEnabled'))
            @include('super-admin.partials.iqa-designations')
            @endif
            <section><h3>Configured Administrative Scope</h3><p x-show="Number(details.roleId) === 1 && details.archiveResponsibility === 'cluster_administrator'">Administrative access follows the campuses assigned to this IQA cluster.</p><p x-show="!details.scope.active">This account is inactive and cannot sign in.</p><p x-show="Number(details.roleId) !== 1 || details.archiveResponsibility !== 'cluster_administrator'" x-text="details.administrativeScopes == null ? 'Legacy scope; check organizational assignment.' : (details.administrativeScopes.length ? details.administrativeScopes.map(scope => scopeLabel(scope)).join(', ') : 'No administrative scope configured.')"></p></section>
            <section><h3>Available Account Activity</h3><p x-show="!details.activity.length">No account activity has been recorded.</p><ol class="um-activity" tabindex="0" aria-label="Available account activity"><template x-for="(entry, index) in details.activity" :key="index"><li><strong x-text="entry.action"></strong><span x-text="entry.actor"></span><time x-text="userDate(entry.at)"></time></li></template></ol><p class="um-account-note">Shows up to 20 authorized technical account and authentication events.</p></section>
        </div></template>
    </div><footer><button class="um-secondary" type="button" :disabled="designationSaving" @click="if (!designationForm || window.confirm('Discard unrecorded designation metadata?')) $refs.userDetails.close()">Close</button></footer>
</dialog>
<dialog class="um-dialog um-confirm" :class="{'um-password-reset': action === 'reset', 'um-deactivate': action === 'deactivate'}" x-ref="userAction" aria-labelledby="um-action-title" @cancel="if (saving) $event.preventDefault()">
    <header><h2 id="um-action-title" x-text="action === 'reset' ? 'Send account link?' : action === 'deactivate' ? 'Deactivate account?' : 'Activate account?'"></h2></header><div class="um-dialog-body"><p x-text="actionTarget ? `${actionTarget.fullName} · ${actionTarget.email}` : ''"></p><p x-show="action === 'deactivate'">This user will lose access. Their records and relationships will be retained.</p><p x-show="action === 'reset'">Send an activation link for an account awaiting activation, or a password reset link for an existing account.</p><p x-page-notice class="um-error" role="alert" x-show="actionError" x-text="actionError"></p></div><footer><button class="um-secondary" type="button" :disabled="saving" @click="$refs.userAction.close()">Cancel</button><button class="um-primary" type="button" :disabled="saving" @click="confirmUserAction()" x-text="saving ? 'Working...' : (action === 'deactivate' ? 'Deactivate' : 'Confirm')"></button></footer>
</dialog>
