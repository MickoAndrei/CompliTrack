<dialog x-ref="broadcastDialog" class="broadcast-dialog" :class="{'broadcast-is-open': broadcastModalOpen}"
    @cancel.prevent="closeBroadcast()" @click="if ($event.target === $el) closeBroadcast()" aria-labelledby="broadcast-heading">
    <form class="attention-broadcast" @submit.prevent="confirmBroadcast('send')">
        <header class="broadcast-header">
            <div class="broadcast-brand"><i data-lucide="megaphone" aria-hidden="true"></i><div>
                <span class="broadcast-eyebrow">ANNOUNCEMENT</span>
                <h2 id="broadcast-heading">Broadcast Notification</h2>
            </div></div>
            <button type="button" class="broadcast-close" @click="closeBroadcast()" :disabled="saving" aria-label="Close broadcast"><i data-lucide="x"></i></button>
        </header>
        <div class="broadcast-body" :inert="saving">
            <p>Share an announcement with the selected recipients, including any schedule, location, and actions they need to know.</p>
            <div class="broadcast-grid">
                <label class="broadcast-wide">Announcement Title *<input autofocus required maxlength="160" x-model="broadcastForm.title" placeholder="Enter announcement title"></label>
                <label for="broadcast-department">Department/Office *
                    <select id="broadcast-department" required x-model="broadcastForm.departmentId" @change="changeBroadcastDepartment()"
                        :disabled="!canChooseBroadcastDepartment()" aria-describedby="broadcast-department-status">
                        <option value="">Choose a department/office</option>
                        <template x-if="broadcastOptions.allDepartments"><option value="all">All Departments/Offices</option></template>
                        <template x-for="d in broadcastOptions.departments" :key="d.id"><option :value="d.id" x-text="d.name"></option></template>
                    </select>
                </label>
                <label><span>Priority <span class="broadcast-dot" :data-priority="broadcastForm.priority"></span></span>
                    <select x-model="broadcastForm.priority"><option>Low</option><option>Medium</option><option>High</option></select>
                </label>
                <div class="broadcast-wide broadcast-department-notice" x-show="!canChooseBroadcastDepartment()">
                    <p id="broadcast-department-status" role="status" x-text="broadcastDepartmentStatus()"></p>
                    <button type="button" class="attention-button" x-show="!broadcastLoading" @click="refreshBroadcastOptions()">Refresh list</button>
                </div>
            </div>
            <section class="broadcast-framework"><h3>Announcement Information</h3>
            @foreach([
                'who' => ['users', 'Target Recipients', null],
                'what' => ['clipboard-list', 'Announcement Details', 'The main event, task, issue, or goal.'],
                'when' => ['calendar-days', 'Schedule and Deadline', 'The timeline, schedule, date, or deadline.'],
                'where' => ['map-pin', 'Location or Platform', 'The physical location or context.'],
                'how' => ['settings', 'Instructions and Procedures', 'The method, process, tools, or steps used.'],
            ] as $key => [$icon, $label, $hint])
                <section class="broadcast-field" aria-labelledby="broadcast-{{ $key }}">
                    <div class="broadcast-field-heading"><i data-lucide="{{ $icon }}" aria-hidden="true"></i>
                        <div><h4 id="broadcast-{{ $key }}">{{ $label }}</h4>@if($hint)<p>{{ $hint }}</p>@endif</div>
                    </div>
                    @switch($key)
                        @case('who')
                            <button type="button" class="attention-button broadcast-recipient-trigger" aria-haspopup="dialog"
                                aria-labelledby="broadcast-who broadcast-recipient-summary" aria-describedby="broadcast-recipient-status"
                                @click="openRecipientPicker()" :disabled="!canChooseBroadcastDepartment() || !broadcastDepartment()">
                                <span id="broadcast-recipient-summary" x-text="recipientSummary()"></span>
                                <i data-lucide="search" aria-hidden="true"></i>
                            </button>
                            <small id="broadcast-recipient-status" role="status" x-show="canChooseBroadcastDepartment()"
                                x-text="!broadcastDepartment() ? 'Choose a department/office to search its recipients.' : recipientCountLabel(eligibleRecipients().length)"></small>
                            @break
                        @case('what')
                            <textarea aria-labelledby="broadcast-what" rows="3" required maxlength="2000" x-model="broadcastForm.what" placeholder="Describe the event, task, or announcement."></textarea>
                            @break
                        @case('when')
                            <label class="broadcast-check"><input type="checkbox" x-model="broadcastForm.noSchedule">No specific schedule</label>
                            <fieldset class="broadcast-grid" x-show="!broadcastForm.noSchedule" :disabled="broadcastForm.noSchedule">
                                @foreach(['startDate' => 'Start date', 'startTime' => 'Start time', 'endDate' => 'End date (optional)', 'endTime' => 'End time (optional)'] as $field => $caption)
                                    <label>{{ $caption }}<input type="{{ str_ends_with($field, 'Date') ? 'date' : 'time' }}" x-model="broadcastForm.{{ $field }}" @if(str_starts_with($field, 'start')) required @endif @if($field === 'endDate') :min="broadcastForm.startDate" @endif></label>
                                @endforeach
                            </fieldset>
                            <small class="attention-error" x-show="scheduleError()" x-text="scheduleError()"></small>
                            @break
                        @case('where')
                            <select aria-labelledby="broadcast-where" x-model="broadcastForm.locationType">
                                @foreach(['Physical Location', 'Online Meeting', 'Hybrid', 'CompliTrack Portal', 'Not Applicable'] as $type)<option>{{ $type }}</option>@endforeach
                            </select>
                            <label x-show="broadcastForm.locationType !== 'Not Applicable'">Location details
                                <input x-model="broadcastForm.location" maxlength="500" placeholder="Room, building, meeting link, or platform">
                            </label>
                            @break
                        @case('how')
                            <textarea aria-labelledby="broadcast-how" rows="3" required maxlength="2000" x-model="broadcastForm.how" placeholder="Enter instructions or required actions."></textarea>
                    @endswitch
                </section>
            @endforeach
            </section>
            <section class="broadcast-preview">
                <h3>Message Preview (Auto-generated)</h3>
                <h4 x-text="broadcastForm.title.trim() || 'Announcement title'"></h4>
                <p>Department/Office: <span x-text="broadcastDepartment() || '—'"></span></p>
                <p>Priority: <span class="broadcast-dot" :data-priority="broadcastForm.priority"></span> <span x-text="broadcastForm.priority"></span></p>
                @include('components.partials.broadcast-details', ['expression' => 'previewDetails()'])
            </section>
        </div>
        <div class="broadcast-alert" x-show="broadcastError" role="alert"><span x-text="broadcastError"></span>
            <button type="button" @click="broadcastError = ''; refreshBroadcastOptions()">Refresh recipients</button>
        </div>
        <footer class="attention-actions">
            <button type="button" class="attention-button" @click="closeBroadcast()" :disabled="saving">Cancel</button>
            <button type="submit" class="attention-button is-primary" :disabled="!canSendBroadcast()">
                <span x-show="!saving"><i data-lucide="send" aria-hidden="true"></i></span><span class="broadcast-spinner" x-show="saving"></span>
                <span x-text="saving ? 'Sending…' : 'Send Broadcast'"></span>
            </button>
        </footer>
    </form>
</dialog>
<dialog x-ref="broadcastRecipients" class="attention-dialog broadcast-recipient-dialog" aria-labelledby="broadcast-recipient-heading"
    @click="if ($event.target === $el) $el.close()">
    <header><h2 id="broadcast-recipient-heading">Target Recipients</h2></header>
    <div class="attention-dialog-body broadcast-recipient-body"
        @focusout="if (!$el.contains($event.relatedTarget)) recipientResultsOpen = false"
        @keydown.escape="if (recipientResultsOpen) { $event.preventDefault(); $event.stopPropagation(); $refs.recipientSearch.focus(); recipientResultsOpen = false }">
        <label>Recipient group
            <select x-model="recipientDraft.audience" @change="recipientDraft.recipientIds = []">
                <template x-if="broadcastForm.departmentId === 'all' && broadcastOptions.allUserIds?.length">
                    <option value="everyone">All Users</option>
                </template>
                <option value="all">All Auditors and Auditees</option>
                <option value="auditors">All Auditors</option>
                <option value="auditees">All Auditees</option>
                <option x-show="broadcastForm.departmentId === 'all' && broadcastOptions.atlAdmins?.length" value="atl">All ATL Admins</option>
                <option value="specific">Select individuals</option>
            </select>
        </label>
        <p x-show="recipientDraft.audience === 'everyone'">All active accounts across all roles, except your own.</p>
        <label>Search people
            <input type="search" x-ref="recipientSearch" autofocus maxlength="200" placeholder="Search by name"
                x-model="recipientSearch" aria-controls="broadcast-recipient-results"
                @focus="recipientResultsOpen = true" @click="recipientResultsOpen = true" @input="recipientResultsOpen = true"
                @keydown.arrow-down.prevent="recipientResultsOpen = true; $nextTick(() => $refs.recipientResults.querySelector('input')?.focus())">
        </label>
        <div id="broadcast-recipient-results" class="broadcast-recipient-results" x-ref="recipientResults" x-show="recipientResultsOpen" x-cloak>
            <ul aria-label="Eligible people">
                <template x-for="user in recipientResults()" :key="user.id">
                    <li><label>
                        <input type="checkbox" :checked="recipientDraft.recipientIds.includes(user.id)"
                            @change="toggleDraftRecipient(user.id, $event.target.checked)">
                        <span><strong x-text="user.name || user.id"></strong><small x-text="user.caption"></small></span>
                    </label></li>
                </template>
            </ul>
            <p role="status" x-show="!recipientResults().length"
                x-text="recipientSearch.trim() ? 'No matching recipients.' : 'No eligible recipients in this department/office.'"></p>
        </div>
    </div>
    <footer>
        <p aria-live="polite" x-text="recipientCountLabel(eligibleRecipients(recipientDraft).length)"></p>
        <button type="button" class="attention-button" @click="$refs.broadcastRecipients.close()">Cancel</button>
        <button type="button" class="attention-button is-primary" @click="applyRecipients()"
            :disabled="!eligibleRecipients(recipientDraft).length">Apply</button>
    </footer>
</dialog>
<dialog x-ref="broadcastConfirmation" class="attention-dialog attention-confirmation broadcast-confirmation" aria-labelledby="broadcast-confirm-title" aria-describedby="broadcast-confirm-description">
    <header><h2 id="broadcast-confirm-title" x-text="broadcastAction === 'send' ? 'Send broadcast?' : 'Discard announcement?'"></h2></header>
    <div class="attention-dialog-body">
        <p id="broadcast-confirm-description" x-text="broadcastAction === 'send' ? 'Are you sure you want to send this broadcast notification to the selected recipients?' : 'Your unsaved announcement will be discarded.'"></p>
        <p x-show="broadcastAction === 'send'" class="broadcast-confirm-audience">
            <strong x-text="broadcastDepartment()"></strong> &middot;
            <span x-text="eligibleRecipients().length + (eligibleRecipients().length === 1 ? ' eligible recipient' : ' eligible recipients')"></span>
        </p>
    </div>
    <footer>
        <button type="button" autofocus class="attention-button" @click="$refs.broadcastConfirmation.close()" x-text="broadcastAction === 'send' ? 'Cancel' : 'Keep editing'"></button>
        <button type="button" class="attention-button is-primary" @click="$refs.broadcastConfirmation.close(); broadcastAction === 'send' ? sendBroadcast() : dismissBroadcast()" x-text="broadcastAction === 'send' ? 'Send Broadcast' : 'Discard'"></button>
    </footer>
</dialog>
