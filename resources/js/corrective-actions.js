import { portalDate } from './portal-date';
document.addEventListener('alpine:init', () => {
    window.Alpine.data('correctiveActions', () => ({
        rows: [], summary: null, departments: [], meta: { total: 0, lastPage: 1 }, page: 1, perPage: 10,
        search: '', departmentId: '', status: '', sort: 'newest', loading: true, error: '', notice: '',
        detail: null, detailLoading: false, detailError: '', remarks: '', verificationResult: 'pass', verificationMethod: 'documentary', additionalAction: '', saving: false,
        listRequest: 0, detailRequest: 0, disposed: false,
        init() {
            this.load(1);
            const carId = new URLSearchParams(window.location.search).get('car');
            if (carId && /^[a-f0-9]{24}$/.test(carId)) this.openDetails({ _id: carId });
        },
        destroy() { this.disposed = true; this.listRequest++; this.detailRequest++; },
        message(error) { return Object.values(error.response?.data?.errors || {}).flat().join(' ') || error.response?.data?.message || 'The request could not be completed. Please retry.'; },
        async load(page = this.page) {
            const request = ++this.listRequest;
            this.loading = true; this.error = '';
            try {
                const { data } = await window.axios.get('/api/v1/compliance-checks', { params: {
                    correctiveActions: 1, page, perPage: this.perPage, search: this.search, departmentId: this.departmentId, status: this.status, sort: this.sort,
                } });
                if (this.disposed || request !== this.listRequest) return;
                this.rows = data.data; this.summary = data.summary; this.departments = data.departments;
                this.meta = data.meta; this.page = data.meta.currentPage;
            } catch (error) { if (!this.disposed && request === this.listRequest) this.error = this.message(error); }
            finally {
                if (!this.disposed && request === this.listRequest) { this.loading = false; this.$nextTick(() => window.renderIcons?.()); }
            }
        },
        clearFilters() { this.search = ''; this.departmentId = ''; this.status = ''; this.sort = 'newest'; return this.load(1); },
        async openDetails(row) {
            this.detail = null; this.remarks = ''; this.verificationResult = 'pass'; this.verificationMethod = 'documentary'; this.additionalAction = ''; this.detailError = ''; this.detailLoading = true;
            const request = ++this.detailRequest;
            if (!this.$refs.details.open) this.$refs.details.showModal();
            try {
                const { data } = await window.axios.get(`/api/v1/compliance-checks/${row._id}`, { params: { correctiveActions: 1 } });
                if (!this.disposed && request === this.detailRequest) this.detail = data.data;
            } catch (error) { if (!this.disposed && request === this.detailRequest) this.detailError = this.message(error); }
            finally { if (!this.disposed && request === this.detailRequest) this.detailLoading = false; }
        },
        closeDetails() { this.detailRequest++; this.detail = null; this.detailLoading = false; this.detailError = ''; this.remarks = ''; },
        async submitTransition() {
            if (this.saving || (!this.detail?.allowedTransitions?.length && !this.detail?.canVerify)) return;
            const id = this.detail._id, next = this.detail.allowedTransitions[0];
            if ((this.detail.canVerify || next !== 'in_progress') && !this.remarks.trim()) { this.detailError = 'Record verification or action notes before continuing.'; return; }
            if (this.detail.canVerify && this.verificationResult === 'fail' && !this.additionalAction.trim()) { this.detailError = 'Describe the further action required after a failed verification.'; return; }
            this.saving = true; this.detailError = '';
            try {
                if (this.detail.canVerify) {
                    const { data } = await window.axios.post(`/api/v1/compliance-checks/${id}/verification`, { version: this.detail.recordVersion,
                        result: this.verificationResult, method: this.verificationMethod, remarks: this.remarks.trim(), additionalAction: this.additionalAction.trim() || null });
                    this.notice = data.message;
                } else {
                    await window.axios.patch(`/api/v1/compliance-checks/${id}/status`, { correctiveStatus: next, remarks: this.remarks.trim() || null });
                    this.notice = 'Legacy corrective action updated. History and notifications have been retained.';
                }
                await this.openDetails({ _id: id });
                await this.load(this.page);
            } catch (error) { this.detailError = this.message(error); }
            finally { this.saving = false; }
        },
        actionLabel(status) { return ({ in_progress: 'Start corrective action', open: 'Reopen CAR with notes' })[status] || 'Record action'; },
        label(value) { return value ? String(value).replaceAll('-', ' ').replaceAll('_', ' ') : 'Not recorded'; },
        date(value) { return portalDate(value, {precise:true}); },
    }));
});
