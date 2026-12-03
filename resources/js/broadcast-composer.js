const emptyForm = () => ({
    departmentId: '', title: '', priority: 'Medium', who: 'All Auditors and Auditees',
    what: '', noSchedule: true, startDate: '', startTime: '', endDate: '', endTime: '',
    locationType: 'Not Applicable', location: '', how: '',
});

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
        broadcastAction: 'send',
        broadcastError: '', broadcastKey: '', broadcastLoading: false, optionsVersion: 0,
        async refreshBroadcastOptions() {
            const version = ++this.optionsVersion;
            this.broadcastLoading = true;
            try {
                const { data } = await axios.get('/api/v1/notifications/broadcast-options');
                if (version === this.optionsVersion) this.broadcastOptions = data;
            } catch {
                if (version === this.optionsVersion) this.broadcastError = 'Unable to load eligible recipients. Please retry.';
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
            if (id === 'all' && this.broadcastOptions.allDepartments) return 'All Departments';
            return this.broadcastOptions.departments.find(d => d.id === id)?.name || '';
        },
        departmentUsers() {
            const id = this.broadcastForm.departmentId;
            return this.broadcastOptions.users.filter(user => id === 'all' || user.departmentId === id);
        },
        audienceType() {
            const entry = this.broadcastForm.who.trim().toLowerCase();
            if (['all', 'all auditors and auditees', 'auditors and auditees'].includes(entry)) return 'all';
            if (/^(all )?auditors?( only)?$/.test(entry)) return 'auditors';
            if (/^(all )?auditees?( only)?$/.test(entry)) return 'auditees';
            return 'specific';
        },
        eligibleRecipients() {
            const users = this.departmentUsers();
            const audience = this.audienceType();
            if (audience === 'all') return users;
            if (audience !== 'specific') return users.filter(user => user.role === (audience === 'auditors' ? 2 : 3));

            const recipients = new Map();
            for (const entry of this.broadcastForm.who.split(';')) {
                const name = entry.trim().toLowerCase();
                const matches = users.filter(user => user.name?.toLowerCase() === name || user.id === name);
                if (!name || matches.length !== 1) return [];
                recipients.set(matches[0].id, matches[0]);
            }
            return [...recipients.values()];
        },
        scheduleError() {
            const f = this.broadcastForm;
            if (f.noSchedule || !f.startDate || !f.startTime) return '';
            return (f.endDate || f.startDate) + (f.endTime || '23:59') < f.startDate + f.startTime
                ? 'The end must be on or after the start.' : '';
        },
        canSendBroadcast() {
            const f = this.broadcastForm;
            return !this.saving && !this.broadcastLoading && this.broadcastDepartment() && f.title.trim()
                && f.what.trim() && f.how.trim() && this.eligibleRecipients().length > 0
                && (f.noSchedule || (f.startDate && f.startTime && !this.scheduleError()));
        },
        previewDetails() {
            const f = this.broadcastForm;
            let when = f.noSchedule ? 'No specific schedule' : displayDate(f.startDate, f.startTime);
            if (!f.noSchedule && (f.endDate || f.endTime)) when += ' – ' + displayDate(f.endDate || f.startDate, f.endTime);
            return { who: [f.who.trim(), this.broadcastDepartment()].filter(Boolean).join(' · '),
                what: f.what.trim(), when, where: [f.locationType, f.locationType !== 'Not Applicable' && f.location.trim()].filter(Boolean).join(' · '),
                how: f.how.trim() };
        },
        async sendBroadcast() {
            if (!this.canSendBroadcast()) return;
            const recipientIds = this.eligibleRecipients().map(user => user.id);
            this.saving = true;
            this.broadcastError = '';
            try {
                const { data } = await axios.post('/api/v1/notifications/broadcast', {
                    ...this.broadcastForm, audience: this.audienceType(), submissionId: this.broadcastKey, recipientIds,
                });
                this.dismissBroadcast();
                this.message = data.message;
                await this.load(1);
            } catch (error) {
                this.broadcastError = error.response?.data?.message || 'Unable to send the broadcast. Please retry.';
                if (error.response?.data?.errors?.recipientIds) await this.refreshBroadcastOptions();
            } finally {
                this.saving = false;
            }
        },
    };
}
