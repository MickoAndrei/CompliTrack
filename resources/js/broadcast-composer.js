const emptyForm = () => ({
    departmentId: '', title: '', priority: 'Medium', audience: 'all', recipientIds: [],
    what: '', noSchedule: true, startDate: '', startTime: '', endDate: '', endTime: '',
    locationType: 'Not Applicable', location: '', how: '',
});

const audienceLabels = {
    atl: 'All ATL Admins',
    everyone: 'All Users',
    all: 'All Auditors and Auditees',
    auditors: 'All Auditors',
    auditees: 'All Auditees',
};

function displayDate(date, time) {
    if (!date) return '';
    const value = new Date(date + 'T' + (time || '00:00'));
    const day = value.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' });
    return time ? day + ', ' + value.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' }) : day;
}

function submissionId() {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
    return [hex.slice(0,8), hex.slice(8,12), hex.slice(12,16), hex.slice(16,20), hex.slice(20)].join('-');
}

export function broadcastComposer() {
    return {
        broadcastForm: emptyForm(), broadcastOptions: { departments: [], users: [] },
        recipientDraft: { audience: 'all', recipientIds: [] },
        recipientSearch: '', recipientResultsOpen: false,
        broadcastAction: 'send',
        broadcastError: '', broadcastOptionsError: '', broadcastKey: '', broadcastLoading: false, optionsVersion: 0,
        canChooseBroadcastDepartment() {
            return !this.broadcastLoading && !this.broadcastOptionsError && this.broadcastOptions.departments.length > 0;
        },
        broadcastDepartmentStatus() {
            if (this.broadcastLoading) return 'Loading departments and offices…';
            if (this.broadcastOptionsError) return this.broadcastOptionsError;
            if (this.canChooseBroadcastDepartment()) return '';
            switch (this.broadcastOptions.departmentUnavailableReason) {
                case 'cluster_assignment_required':
                    return 'Your account needs an active registered IQA cluster assignment. Ask a Super Admin to check your cluster and its campus coverage.';
                case 'no_active_departments':
                    return 'No active departments or offices are available for broadcasts.';
                default:
                    return 'Your account has no eligible departments or offices for broadcasts. Ask a Super Admin to check your coverage.';
            }
        },
        async refreshBroadcastOptions() {
            const version = ++this.optionsVersion;
            this.broadcastOptionsError = '';
            this.broadcastLoading = true;
            try {
                const { data } = await axios.get('/api/v1/notifications/broadcast-options');
                if (version !== this.optionsVersion) return;
                if (!Array.isArray(data?.departments) || !Array.isArray(data?.users)) {
                    throw new Error('Invalid broadcast options response.');
                }
                this.broadcastOptions = data;
                if (!this.broadcastDepartment()) {
                    this.broadcastForm.departmentId = '';
                    this.changeBroadcastDepartment();
                }
            } catch {
                if (version === this.optionsVersion) this.broadcastOptionsError = 'Could not load departments and offices. Refresh the list to try again.';
            } finally {
                if (version === this.optionsVersion) this.broadcastLoading = false;
            }
        },
        startBroadcast() {
            this.broadcastForm = emptyForm();
            this.broadcastKey = submissionId();
            this.broadcastError = '';
            this.message = null;
            this.broadcastOptions = { departments: [], users: [] };
            this.broadcastModalOpen = true;
            this.$refs.broadcastDialog.showModal();
            this.refreshBroadcastOptions();
        },
        closeBroadcast() {
            if (this.saving) return;
            if (JSON.stringify(this.broadcastForm) !== JSON.stringify(emptyForm())) {
                this.confirmBroadcast('discard');
                return;
            }
            this.dismissBroadcast();
        },
        dismissBroadcast() {
            this.$refs.broadcastDialog.close();
            this.broadcastModalOpen = false;
        },
        confirmBroadcast(action) {
            if (action === 'send' && !this.canSendBroadcast()) return;
            this.broadcastAction = action;
            this.$refs.broadcastConfirmation.showModal();
        },
        broadcastDepartment() {
            const id = this.broadcastForm.departmentId;
            if (id === 'all' && this.broadcastOptions.allDepartments) return 'All Departments/Offices';
            return this.broadcastOptions.departments.find(d => d.id === id)?.name || '';
        },
        departmentUsers() {
            const id = this.broadcastForm.departmentId;
            if (id === 'all') return [...this.broadcastOptions.users, ...(this.broadcastOptions.atlAdmins ?? [])];
            return this.broadcastOptions.users.filter(user => user.departmentId === id);
        },
        changeBroadcastDepartment() {
            if (['atl', 'everyone'].includes(this.broadcastForm.audience)) this.broadcastForm.audience = 'all';
            this.broadcastForm.recipientIds = [];
        },
        eligibleRecipients(selection = this.broadcastForm) {
            const users = this.departmentUsers();
            const { audience, recipientIds } = selection;
            if (audience === 'everyone') {
                return this.broadcastForm.departmentId === 'all'
                    ? (this.broadcastOptions.allUserIds ?? []).map(id => ({ id })) : [];
            }
            if (audience === 'atl') return users.filter(user => user.role === 1);
            if (audience === 'all') return users.filter(user => user.role !== 1);
            if (audience === 'specific') {
                const selected = new Set(recipientIds);
                return users.filter(user => selected.has(user.id));
            }
            return users.filter(user => user.role === (audience === 'auditors' ? 2 : 3));
        },
        openRecipientPicker() {
            if (!this.canChooseBroadcastDepartment() || !this.broadcastDepartment() || this.saving) return;
            const { audience } = this.broadcastForm;
            this.recipientDraft = {
                audience,
                recipientIds: audience === 'specific' ? this.eligibleRecipients().map(user => user.id) : [],
            };
            this.recipientSearch = '';
            this.recipientResultsOpen = true;
            this.$refs.broadcastRecipients.showModal();
        },
        recipientResults() {
            const users = this.departmentUsers();
            const query = this.recipientSearch.trim().toLowerCase();
            const departments = new Map(this.broadcastOptions.departments.map(({ id, name }) => [id, name]));
            const nameCounts = new Map();
            for (const user of users) {
                const name = user.name?.toLowerCase() || '';
                nameCounts.set(name, (nameCounts.get(name) ?? 0) + 1);
            }
            return users.map(user => {
                const role = user.role === 1 ? 'ATL Admin' : user.role === 2 ? 'Auditor' : 'Auditee';
                const department = departments.get(user.departmentId);
                const duplicate = nameCounts.get(user.name?.toLowerCase() || '') > 1;
                return {
                    ...user,
                    caption: [role, department, duplicate && user.id].filter(Boolean).join(' · '),
                };
            }).filter(user => [user.name, user.caption, user.id].some(value => value?.toLowerCase().includes(query)));
        },
        toggleDraftRecipient(id, checked) {
            this.recipientDraft.audience = 'specific';
            this.recipientDraft.recipientIds = checked
                ? [...this.recipientDraft.recipientIds, id]
                : this.recipientDraft.recipientIds.filter(recipientId => recipientId !== id);
            this.recipientSearch = '';
            this.$refs.recipientSearch.focus({preventScroll: true});
            this.recipientResultsOpen = false;
        },
        applyRecipients() {
            if (!this.eligibleRecipients(this.recipientDraft).length) return;
            this.broadcastForm.audience = this.recipientDraft.audience;
            this.broadcastForm.recipientIds = [...this.recipientDraft.recipientIds];
            this.$refs.broadcastRecipients.close();
        },
        recipientCountLabel(count) {
            return count === 1 ? '1 recipient' : `${count} recipients`;
        },
        recipientSummary() {
            const group = audienceLabels[this.broadcastForm.audience];
            if (group) return group;
            const count = this.eligibleRecipients().length;
            return count ? this.recipientCountLabel(count) : 'Select recipients';
        },
        recipientDescription(users = this.eligibleRecipients()) {
            const group = audienceLabels[this.broadcastForm.audience];
            if (group) return group;
            const names = users.map(user => user.name || user.id).join('; ');
            return names && names.length <= 2000 ? names : this.recipientCountLabel(users.length);
        },
        scheduleError() {
            const f = this.broadcastForm;
            if (f.noSchedule || !f.startDate || !f.startTime) return '';
            return (f.endDate || f.startDate) + (f.endTime || '23:59') < f.startDate + f.startTime
                ? 'The end must be on or after the start.' : '';
        },
        canSendBroadcast() {
            const f = this.broadcastForm;
            const count = this.eligibleRecipients().length;
            return !this.saving && this.canChooseBroadcastDepartment() && this.broadcastDepartment() && f.title.trim()
                && f.what.trim() && f.how.trim() && count > 0 && (f.audience !== 'specific' || count === f.recipientIds.length)
                && (f.noSchedule || (f.startDate && f.startTime && !this.scheduleError()));
        },
        previewDetails() {
            const f = this.broadcastForm;
            let when = f.noSchedule ? 'No specific schedule' : displayDate(f.startDate, f.startTime);
            if (!f.noSchedule && (f.endDate || f.endTime)) when += ' – ' + displayDate(f.endDate || f.startDate, f.endTime);
            return { who: [this.recipientDescription(), this.broadcastDepartment()].filter(Boolean).join(' · '),
                what: f.what.trim(), when, where: [f.locationType, f.locationType !== 'Not Applicable' && f.location.trim()].filter(Boolean).join(' · '),
                how: f.how.trim() };
        },
        async sendBroadcast() {
            if (!this.canSendBroadcast()) return;
            const recipients = this.eligibleRecipients();
            this.saving = true;
            this.broadcastError = '';
            try {
                const { data } = await axios.post('/api/v1/notifications/broadcast', {
                    ...this.broadcastForm, who: this.recipientDescription(recipients), submissionId: this.broadcastKey,
                    recipientIds: recipients.map(user => user.id),
                });
                this.dismissBroadcast();
                this.message = data.message;
                if (this.showSentBroadcasts) {
                    this.search = '';
                    await this.setNotificationStatus('sent');
                } else {
                    await this.load(1);
                }
            } catch (error) {
                this.broadcastError = error.response?.data?.message || 'Unable to send the broadcast. Please retry.';
                if (error.response?.data?.errors?.recipientIds) await this.refreshBroadcastOptions();
            } finally {
                this.saving = false;
            }
        },
    };
}
