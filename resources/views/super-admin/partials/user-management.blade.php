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
    <div class="um-filters">
        <label class="um-search">Search users<input type="search" x-model="search" @input.debounce.350ms="load(1)" maxlength="255" placeholder="Name, email or user code"></label>
        <label>Primary role<select x-model="filters.roleId" @change="load(1)"><option value="">All roles</option>@foreach ([0 => 'Super Admin', 1 => 'Admin', 2 => 'Auditor', 3 => 'Auditee'] as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
        <label>Department / office<select x-model="filters.departmentId" @change="load(1)"><option value="">All departments / offices</option><template x-for="unit in options.departments" :key="unit._id"><option :value="unit._id" x-text="unit.name"></option></template></select></label>
        <label>Position<select x-model="filters.responsibility" @change="load(1)"><option value="">All positions</option><template x-for="responsibility in options.responsibilities" :key="responsibility"><option :value="responsibility" x-text="responsibilityName(responsibility)"></option></template></select></label>
        <label>Account status<select x-model="filters.status" @change="load(1)"><option value="">All statuses</option><option value="active">Active</option><option value="inactive">Inactive</option></select></label>
        <div class="directory-filter-actions"><button class="um-primary user-create-trigger" type="button" @click="startUserCreate(); if (!window.__complitrackUserStatusVite) userForm.isActive = false;" :disabled="loading || !summary"><i data-lucide="user-round-plus" aria-hidden="true"></i>Create User</button><button class="um-secondary" type="button" @click="clearUserFilters()">Clear filters</button></div>
    </div>
    <div class="um-loading" x-show="loading"><span class="sr-only" role="status">Loading users...</span><x-dashboard-skeleton type="table" :columns="7" /></div>
    <div x-page-notice class="um-error" role="alert" x-show="error" x-cloak><p x-text="error"></p><button class="um-secondary" type="button" @click="load()">Retry</button></div>
    <div class="um-empty" x-show="!loading && !error && rows.length === 0" x-cloak>
        <i data-lucide="search-x" aria-hidden="true"></i>
        <p>No users match these filters. Try a different search or clear the filters.</p>
    </div>
    <div class="um-table-wrap" x-show="!loading && !error && rows.length" x-cloak>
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
    <button role="menuitem" type="button" @click="viewUser(menuTarget)">View Account Details</button><button role="menuitem" type="button" @click="startUserEdit(menuTarget)">Edit User Information</button><button role="menuitem" type="button" @click="requestUserAction('reset', menuTarget)">Send password reset link</button>
    <button role="menuitem" type="button" x-show="menuTarget?.isActive" :disabled="!menuTarget?.canDeactivate || menuTarget?._id === @js((string) auth()->id())" @click="requestUserAction('deactivate', menuTarget)" class="um-danger">Deactivate Account</button>
    <button role="menuitem" type="button" x-show="menuTarget && !menuTarget.isActive" @click="requestUserAction('reactivate', menuTarget)">Activate Account</button>
</div>
<dialog class="um-dialog" x-ref="userEditor" aria-labelledby="um-editor-title" @cancel="if (saving) $event.preventDefault()">
    <form @submit.prevent="saveUser()">
        <header><div><span class="um-eyebrow">USER ACCOUNT</span><h2 id="um-editor-title" x-text="userForm._id ? 'Edit User' : 'Create User'"></h2></div><button class="um-close" type="button" :disabled="saving" @click="$refs.userEditor.close()" aria-label="Close user editor"><i data-lucide="x" aria-hidden="true"></i></button></header>
        <div class="um-dialog-body">
            <div x-page-notice class="um-error" role="alert" tabindex="-1" x-show="formError" x-cloak><p x-text="formError"></p><ul><template x-for="(errors, field) in fieldErrors" :key="field"><li x-text="errors.join(' ')"></li></template></ul></div>
            <fieldset :disabled="saving"><legend>Account Information</legend><div class="um-fields"><label>Full name<input x-model="userForm.fullName" required maxlength="255" autocomplete="name" :aria-invalid="!!fieldErrors.fullName"></label><label>Email address<input x-model="userForm.email" type="email" required maxlength="255" autocomplete="email" :aria-invalid="!!fieldErrors.email"></label></div><p x-show="originalUser?.userCode" x-text="`User code: ${originalUser?.userCode || ''}`"></p></fieldset>
            <fieldset :disabled="saving"><legend>Organizational Assignment</legend><div class="um-fields">
                <label>Position<select x-model="userForm.archiveResponsibility" @change="changeResponsibility()" aria-describedby="um-responsibility-hint"><option value="">Not assigned</option><template x-for="responsibility in options.responsibilities" :key="responsibility"><option :value="responsibility" x-text="responsibilityName(responsibility)"></option></template></select><span id="um-responsibility-hint" class="um-field-hint">Select a position to show its cluster, college or department dropdown.</span></label>
                <label x-show="clusterPosition()">Cluster<select x-model="userForm.archiveCluster" @change="changeCluster()" :required="clusterPosition()" :aria-invalid="!!fieldErrors.archiveCluster"><option value="">Choose a cluster</option><template x-for="cluster in options.clusters || []" :key="cluster.id"><option :value="cluster.id" x-text="cluster.name"></option></template></select></label>
                <label x-show="collegeResponsibility() && !clusterPosition()">College<select x-model="userForm.archiveCollegeIds[0]" :required="collegeResponsibility() && !clusterPosition()" aria-describedby="um-college-hint"><option value="">Choose a college</option><template x-for="college in options.colleges" :key="college._id"><option :value="college._id" x-text="college.name"></option></template></select><span id="um-college-hint" class="um-field-hint" x-show="!userOptionsLoading && !options.colleges.length">No active CET college is available. Add or activate one before assigning this position.</span></label>
                <label x-show="!collegeResponsibility() && ['department_head'].includes(userForm.archiveResponsibility)">Department/Office<select x-model="userForm.archiveUnitIds[0]" @change="if (!originalUser?.isAuditTeamLeader && Number(userForm.roleId) !== 2) userForm.departmentId = userForm.archiveUnitIds[0]" aria-describedby="um-cet-hint" :required="['department_head'].includes(userForm.archiveResponsibility) && (!originalUser || originalUser.archiveResponsibility !== userForm.archiveResponsibility || originalUser.archiveUnitIds?.length)"><option value="">Choose a department/office</option><template x-for="unit in headUnits()" :key="unit._id"><option :value="unit._id" x-text="unit.name"></option></template></select><span id="um-cet-hint" class="um-field-hint" x-show="!userOptionsLoading && !headUnits().length">No active, verified CET departments are available for this position.</span></label>
                <label x-show="!userForm._id && (Number(userForm.roleId) === 2 || (!collegeResponsibility() && !['department_head'].includes(userForm.archiveResponsibility)))">Home department / office<select x-model="userForm.departmentId" :disabled="!!originalUser?.isAuditTeamLeader" aria-describedby="um-department-hint" :required="!userForm._id && (Number(userForm.roleId) === 2 || (!collegeResponsibility() && Number(userForm.roleId) !== 0 && !['department_head'].includes(userForm.archiveResponsibility)))"><option value="">Choose a department / office</option><template x-for="unit in availableUnits()" :key="unit._id"><option :value="unit._id" x-text="unit.name + (!unit.verified ? ' (legacy assignment)' : '')"></option></template></select><span id="um-department-hint" class="um-field-hint"><span x-show="originalUser?.isAuditTeamLeader"><i data-lucide="lock-keyhole" aria-hidden="true"></i>Locked to preserve this Audit Team Leader's department.</span><span x-show="!originalUser?.isAuditTeamLeader && !userOptionsLoading && !availableUnits().length">No active, verified departments or offices are available.</span></span></label>
            </div><p x-show="clusterPosition()">Select the group this Cluster Administrator belongs to.</p><p x-show="collegeResponsibility() && !clusterPosition()">College-level positions apply to the selected college, not an individual department.</p><p x-show="Number(userForm.roleId) === 2">Auditors receive access only to explicitly assigned audits and permitted evidence.</p></fieldset>
            <fieldset :disabled="saving"><legend>Security and Permissions</legend><div class="um-fields">
                <label>Primary account role<select x-model.number="userForm.roleId" @change="changePrimaryRole()" :disabled="!!originalUser && (Number(originalUser.roleId) === 0 || !!originalUser.isAuditTeamLeader)" aria-describedby="um-role-hint" required>@foreach ([0 => 'Super Admin', 1 => 'Admin', 2 => 'Auditor', 3 => 'Auditee'] as $id => $name)<option :value="{{ $id }}">{{ $name }}</option>@endforeach</select><span id="um-role-hint" class="um-field-hint" x-show="originalUser && (Number(originalUser.roleId) === 0 || originalUser.isAuditTeamLeader)"><i data-lucide="lock-keyhole" aria-hidden="true"></i><span x-text="Number(originalUser?.roleId) === 0 ? 'Locked: Super Admin accounts cannot be demoted.' : 'Locked to preserve the Audit Team Leader role and audit assignments.'"></span></span></label>
            </div>
            <div class="um-status-section" role="radiogroup" aria-labelledby="um-account-status-heading">
                <div class="um-status-heading">
                    <span id="um-account-status-heading">Account Status</span>
                    <span class="um-status-selected-pill" :class="userForm.isActive ? 'is-active' : 'is-inactive'" x-text="userForm.isActive ? 'Selected: Active' : 'Selected: Inactive'"></span>
                </div>
                <div class="um-status-cards">
                    <label class="um-status-card" :class="{ 'is-selected is-active': Boolean(userForm.isActive), 'is-disabled': (originalUser && (!originalUser.canDeactivate || originalUser._id === @js((string) auth()->id()))) || Number(userForm.roleId) === 0 }">
                        <input type="radio" name="userAccountStatus" value="true"
                            :checked="Boolean(userForm.isActive)"
                            @change="userForm.isActive = true"
                            :disabled="(originalUser && (!originalUser.canDeactivate || originalUser._id === @js((string) auth()->id()))) || Number(userForm.roleId) === 0">
                        <span class="um-status-card-icon is-active" aria-hidden="true"><i data-lucide="user-check"></i></span>
                        <span class="um-status-card-copy">
                            <strong>Active</strong>
                            <small>Allow the user to access the system after completing account setup.</small>
                        </span>
                    </label>
                    <label class="um-status-card" :class="{ 'is-selected is-inactive': !userForm.isActive, 'is-disabled': (originalUser && (!originalUser.canDeactivate || originalUser._id === @js((string) auth()->id()))) || Number(userForm.roleId) === 0 }">
                        <input type="radio" name="userAccountStatus" value="false"
                            :checked="!userForm.isActive"
                            @change="userForm.isActive = false"
                            :disabled="(originalUser && (!originalUser.canDeactivate || originalUser._id === @js((string) auth()->id()))) || Number(userForm.roleId) === 0">
                        <span class="um-status-card-icon is-inactive" aria-hidden="true"><i data-lucide="user"></i></span>
                        <span class="um-status-card-copy">
                            <strong>Inactive</strong>
                            <small>Create the account but restrict system access until an authorized administrator activates it.</small>
                        </span>
                    </label>
                </div>
                <span class="um-field-hint" x-show="Number(userForm.roleId) === 0"><i data-lucide="lock-keyhole" aria-hidden="true"></i>Super Admin accounts remain active and cannot be set to Inactive.</span>
            </div><div class="um-audit-assignment" x-show="Number(userForm.roleId) === 2"><p>Choose where this auditor is eligible for assignments. Access is granted through explicitly assigned audits.</p><label>Eligible audit departments/offices<select data-auditor-unit-picker @change="if ($event.target.value && !userForm.assignedDepartmentIds.includes($event.target.value)) userForm.assignedDepartmentIds.push($event.target.value); $event.target.value = ''" aria-describedby="um-audit-units-hint"><option value="">Select a department/office</option><template x-for="unit in options.departments.filter(unit => unit.auditEligible ?? unit.authorizedCet)" :key="unit._id"><option :value="unit._id" :disabled="userForm.assignedDepartmentIds.includes(unit._id)" x-text="unit.name"></option></template></select><span class="um-field-hint" id="um-audit-units-hint">Select departments/offices one at a time. Remove a selection using its remove button.</span></label><div class="um-selected-units"><template x-for="id in userForm.assignedDepartmentIds" :key="id"><span class="um-selected-unit"><span x-text="options.departments.find(unit => unit._id === id)?.name || id"></span><button type="button" @click="userForm.assignedDepartmentIds = userForm.assignedDepartmentIds.filter(value => value !== id)" :aria-label="'Remove ' + (options.departments.find(unit => unit._id === id)?.name || id)">&times;</button></span></template></div></div>
            <p class="um-account-note" x-show="!userForm._id">A secure account setup link will be emailed. No existing credentials are changed.</p><p class="um-account-note" x-show="userForm._id">Passwords are managed through the existing password reset flow. Positions do not change the primary role.</p><p class="um-account-note" x-show="originalUser?.isAuditTeamLeader">This Admin is an Audit Team Leader. Its role and audit assignments are protected.</p></fieldset>
        </div><footer><button class="um-secondary" type="button" :disabled="saving" @click="$refs.userEditor.close()">Cancel</button><button class="um-primary user-create-submit" type="submit" :disabled="saving" x-text="saving ? 'Saving...' : (userForm._id ? 'Save changes' : 'Create User')"></button></footer>
    </form>
</dialog>
<dialog class="um-dialog" x-ref="userDetails" aria-labelledby="um-details-title" @close="detailRequest++">
    <header><div><span class="um-eyebrow">ACCOUNT OVERVIEW</span><h2 id="um-details-title">User Details</h2></div><button class="um-close" type="button" @click="$refs.userDetails.close()" aria-label="Close user details"><i data-lucide="x" aria-hidden="true"></i></button></header>
    <div class="um-dialog-body" :aria-busy="detailLoading"><x-dashboard-skeleton type="activity" x-show="detailLoading" /><p x-page-notice class="um-error" role="alert" x-show="detailError" x-cloak x-text="detailError"></p>
        <template x-if="details"><div class="um-details-content">
            <section><h3>Account Information</h3><dl class="um-detail-grid">@foreach (['fullName' => 'Full name', 'email' => 'Email', 'userCode' => 'User code'] as $key => $label)<div><dt>{{ $label }}</dt><dd x-text="details.{{ $key }} || 'Not recorded'"></dd></div>@endforeach<div><dt>Primary role</dt><dd x-text="details.scope.primaryRole"></dd></div><div><dt>Account status</dt><dd x-text="details.isActive ? 'Active' : 'Inactive'"></dd></div><div><dt>Created</dt><dd x-text="userDate(details.createdAt || details.created_at)"></dd></div><div><dt>Last login</dt><dd x-text="userDate(details.lastLoginAt)"></dd></div><div><dt>Last updated</dt><dd x-text="userDate(details.updatedAt || details.updated_at)"></dd></div></dl></section>
            <section>
                <h3>Positions</h3>
                <dl class="um-detail-grid">
                    <div><dt>Position</dt><dd x-text="responsibilityName(details.archiveResponsibility)"></dd></div>
                    <div><dt x-text="details.archiveResponsibility === 'cluster_administrator' ? 'Cluster' : ['college_dean', 'college_secretary'].includes(details.archiveResponsibility) ? 'College' : 'Department/Office'"></dt><dd x-text="assignmentNames(details)"></dd></div>
                    <div x-show="details.officeName"><dt>Office</dt><dd x-text="details.officeName"></dd></div>
                </dl>
            </section>
            <section><h3>Actual Access Scope</h3><p x-show="!details.scope.active">This account is inactive and cannot sign in.</p><dl class="um-detail-grid"><div><dt>Archive units in scope</dt><dd x-text="details.scope.archiveUnits.join(', ') || 'None'"></dd></div><div><dt>Accessible archive records</dt><dd x-text="details.scope.accessibleArchiveCount"></dd></div><div><dt>Assigned audits</dt><dd x-text="details.scope.assignedAudits.map(audit => audit.reference || audit.id).join(', ') || 'None'"></dd></div><div><dt>Audits assigned for ATL review</dt><dd x-text="details.scope.reviewAuditCount"></dd></div></dl><p class="um-account-note">Document visibility and explicit evidence sharing are checked on every request. Role definitions do not override these rules.</p></section>
            <section><h3>Available Account Activity</h3><p x-show="!details.activity.length">No account activity has been recorded.</p><ol class="um-activity" tabindex="0" aria-label="Available account activity"><template x-for="(entry, index) in details.activity" :key="index"><li><strong x-text="entry.action"></strong><span x-text="entry.actor"></span><time x-text="userDate(entry.at)"></time></li></template></ol><p class="um-account-note">Shows up to 20 recorded account actions and actions performed by this user.</p></section>
        </div></template>
    </div><footer><button class="um-secondary" type="button" @click="$refs.userDetails.close()">Close</button></footer>
</dialog>
<dialog class="um-dialog um-confirm" :class="{'um-password-reset': action === 'reset', 'um-deactivate': action === 'deactivate'}" x-ref="userAction" x-init="if (typeof actionReason === 'undefined') actionReason = ''" aria-labelledby="um-action-title" @cancel="if (saving) $event.preventDefault()">
    <header><h2 id="um-action-title" x-text="action === 'reset' ? 'Send password reset link?' : action === 'deactivate' ? 'Deactivate account?' : 'Activate account?'"></h2></header><div class="um-dialog-body"><p x-text="actionTarget ? `${actionTarget.fullName} · ${actionTarget.email}` : ''"></p><p x-show="action === 'deactivate'">Are you sure you want to deactivate this account? The user will no longer be able to access CompliTrack. Existing audit records and historical activities will be preserved.</p><p x-show="action === 'reactivate'">Activate this account so the user can sign in and access their assigned CompliTrack dashboard.</p><p x-show="action === 'reset'">Send a secure, time-limited link to the account email. The current password stays valid until the user completes the reset.</p><label class="um-action-reason" x-show="action === 'deactivate'">Reason for deactivation (optional)<textarea x-model="actionReason" maxlength="500" placeholder="Record why this account is being deactivated"></textarea></label><p x-page-notice class="um-error" role="alert" x-show="actionError" x-text="actionError"></p></div><footer><button class="um-secondary" type="button" :disabled="saving" @click="$refs.userAction.close()">Cancel</button><button class="um-primary" type="button" :disabled="saving" @click="confirmUserAction()" x-text="saving ? 'Working...' : (action === 'deactivate' ? 'Deactivate Account' : action === 'reactivate' ? 'Activate Account' : 'Confirm')"></button></footer>
</dialog>
