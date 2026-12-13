@if(!empty($oversight))
@php($records = collect($oversight['records']))
<section class="workflow-card oversight-card" aria-labelledby="qms-oversight-title"
    x-data="{ search: '', status: '', count: {{ $records->count() }}, more: false,
        matches(row) { const term = this.search.trim().toLocaleLowerCase(); return (!term || (row.dataset.reference + ' ' + row.dataset.department).toLocaleLowerCase().includes(term)) && (!this.status || row.dataset.status === this.status); },
        update() { this.count = Array.from(this.$refs.rows.querySelectorAll('tr[data-reference]')).filter(row => this.matches(row)).length; this.$refs.scroll.scrollTop = 0; this.$nextTick(() => this.checkScroll()); },
        checkScroll() { const el = this.$refs.scroll; this.more = el.scrollHeight - el.scrollTop - el.clientHeight > 2; } }"
    x-init="$nextTick(() => checkScroll())" @resize.window="checkScroll()">
    <div class="dashboard-section-heading oversight-heading">
        <div class="oversight-title"><i data-lucide="building-2" aria-hidden="true"></i><div><h2 id="qms-oversight-title">{{ $oversight['responsibility'] }}</h2><p>Authorized Oversight</p></div></div>
        <span class="oversight-readonly">Read-only access</span>
    </div>
    <div class="oversight-metrics">
        <div><i data-lucide="building-2" aria-hidden="true"></i><strong>{{ $oversight['units'] }}</strong><span>Authorized departments or offices</span></div>
        <div><i data-lucide="clipboard-list" aria-hidden="true"></i><strong>{{ $oversight['audits'] }}</strong><span>Department audits</span></div>
        <div><i data-lucide="triangle-alert" aria-hidden="true"></i><strong>{{ $oversight['openCars'] }}</strong><span>Outstanding corrective actions</span></div>
    </div>
    <p class="workflow-muted oversight-description"><i data-lucide="info" aria-hidden="true"></i> Read-only organizational summaries. Evidence responses and audit review actions remain with their assigned accounts.</p>
    <div class="oversight-section-head"><div><h3>Department Audits</h3><p>Monitor and access authorized departmental audit records.</p></div><a href="/auditee/documents">Browse archives <span aria-hidden="true">↗</span></a></div>
    <div class="oversight-controls">
        <label class="oversight-search"><span class="sr-only">Search audit reference or department</span><i data-lucide="search" aria-hidden="true"></i><input type="search" placeholder="Search audit reference or department..." x-model="search" @input="update()"><button type="button" x-cloak x-show="search" @click="search=''; update()" aria-label="Clear search">×</button></label>
        <label><span class="sr-only">Filter audits by status</span><select x-model="status" @change="update()"><option value="">All statuses</option>@foreach($records->unique(fn ($record) => $record['statusValue'] ?? $record['status']) as $record)<option value="{{ $record['statusValue'] ?? $record['status'] }}">{{ $record['status'] }}</option>@endforeach</select></label>
    </div>
    <div class="oversight-scroll" x-ref="scroll" @scroll.passive="checkScroll()" tabindex="0" role="region" aria-label="Authorized audit records" aria-describedby="oversight-count">
        <table class="oversight-table">
            <thead><tr><th scope="col">Audit reference</th><th scope="col">Department or office</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead>
            <tbody x-ref="rows">
                @foreach($records as $record)
                <tr data-reference="{{ $record['reference'] }}" data-department="{{ $record['department'] }}" data-status="{{ $record['statusValue'] ?? $record['status'] }}" x-show="matches($el)">
                    <td>{{ $record['reference'] }}</td><td>{{ $record['department'] }}</td><td><span class="oversight-status">{{ $record['status'] }}</span></td><td><a href="/auditee/documents" aria-label="Browse archives for {{ $record['reference'] }}">View archives <span aria-hidden="true">↗</span></a></td>
                </tr>
                @endforeach
            </tbody>
        </table>
        <p class="oversight-empty" x-cloak x-show="count === 0">{{ $records->isEmpty() ? 'No audits have been assigned within your authorized scope.' : 'No audit records match your search and status filter.' }}</p>
        @if($records->isEmpty())<noscript><p class="oversight-empty">No audits have been assigned within your authorized scope.</p></noscript>@endif
    </div>
    <footer class="oversight-footer" id="oversight-count"><span><span x-text="count">{{ $records->count() }}</span> of {{ $oversight['audits'] }} authorized audits · Read-only organizational access</span><span x-cloak x-show="more">Scroll to view more ↓</span></footer>
</section>
@endif
