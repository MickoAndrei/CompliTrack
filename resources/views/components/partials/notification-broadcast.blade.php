<dialog x-ref="broadcastDialog" class="broadcast-dialog" :class="{'broadcast-is-open': broadcastModalOpen}"
    @cancel.prevent="closeBroadcast()" @click="if ($event.target === $el) closeBroadcast()" aria-labelledby="broadcast-heading">
    <form class="attention-broadcast" @submit.prevent="confirmBroadcast('send')">
        <header class="broadcast-header">
            <div class="broadcast-brand"><i data-lucide="megaphone" aria-hidden="true"></i><div>
                <span class="broadcast-eyebrow">ANNOUNCEMENT</span>
                <h2 id="broadcast-heading">Broadcast Notification (4W &amp; 1H)</h2>
            </div></div>
            <button type="button" class="broadcast-close" @click="closeBroadcast()" :disabled="saving" aria-label="Close broadcast"><i data-lucide="x"></i></button>
        </header>
        <div class="broadcast-body" :inert="saving">
            <p>Send an announcement using the 4W and 1H framework to provide clear, complete, and actionable information.</p>
            <div class="broadcast-grid">
                <label class="broadcast-wide">Announcement Title *<input autofocus required maxlength="160" x-model="broadcastForm.title" placeholder="Enter announcement title"></label>
                <label>Department *
                    <select required x-model="broadcastForm.departmentId">
                        <option value="">Choose a department</option>
                        <template x-if="broadcastOptions.allDepartments"><option value="all">All Departments</option></template>
                        <template x-for="d in broadcastOptions.departments" :key="d.id"><option :value="d.id" x-text="d.name"></option></template>
                    </select>
                </label>
                <label><span>Priority <span class="broadcast-dot" :data-priority="broadcastForm.priority"></span></span>
                    <select x-model="broadcastForm.priority"><option>Low</option><option>Medium</option><option>High</option></select>
                </label>
            </div>
            <section class="broadcast-framework"><h3>4W &amp; 1H Details</h3>
            @foreach([
                'who' => ['users', 'Target Recipients', 'The people or target audience involved.'],
                'what' => ['clipboard-list', 'Announcement Details', 'The main event, task, issue, or goal.'],
                'when' => ['calendar-days', 'Schedule and Deadline', 'The timeline, schedule, date, or deadline.'],
                'where' => ['map-pin', 'Location or Platform', 'The physical location or context.'],
                'how' => ['settings', 'Instructions and Procedures', 'The method, process, tools, or steps used.'],
            ] as $key => [$icon, $label, $hint])
                <section class="broadcast-field" aria-labelledby="broadcast-{{ $key }}">
                    <div class="broadcast-field-heading"><i data-lucide="{{ $icon }}" aria-hidden="true"></i>
                        <div><h4 id="broadcast-{{ $key }}">{{ strtoupper($key) }} &mdash; {{ $label }}</h4><p>{{ $hint }}</p></div>
                    </div>
                    @switch($key)
                        @case('who')
                            <input type="text" required maxlength="2000" aria-labelledby="broadcast-who" aria-describedby="broadcast-who-help"
                                x-model="broadcastForm.who" placeholder="Enter a recipient group or full name">
                            <small id="broadcast-who-help">Type All, Auditors, Auditees, or a full name. Separate multiple names with semicolons. For people with the same name, use their user IDs.</small>
                            <small role="status" x-text="broadcastLoading ? 'Loading recipients…' : eligibleRecipients().length + ' eligible recipient(s)'"></small>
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
                <p>Department: <span x-text="broadcastDepartment() || '—'"></span></p>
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
<dialog x-ref="broadcastConfirmation" class="attention-dialog broadcast-confirmation" aria-labelledby="broadcast-confirm-title" aria-describedby="broadcast-confirm-description">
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
