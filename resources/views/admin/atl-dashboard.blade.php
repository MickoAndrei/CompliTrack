<section class="atl-workspace admin-dashboard" x-data="atlWorkspace" @atl-review-saved.window="load()" :aria-busy="loading">
    <p x-page-notice x-cloak x-show="error" class="atl-error" role="alert" x-text="error"></p>

    <div class="stats-grid" :class="{'atl-stats-loading': initialLoading}">
        @foreach([['activeAudits', 'Active Audits', 'clipboard-list'], ['pendingReviews', 'Pending Audit Reviews', 'clipboard-check'], ['openCars', 'Open CARs', 'triangle-alert'], ['overdueCars', 'Overdue Corrective Actions', 'clock-alert']] as [$key, $label, $icon])
        <article class="stat-card"><div class="admin-stat-info"><span class="admin-stat-label">{{ $label }}</span><strong class="admin-stat-number" x-text="initialLoading ? '—' : (data?.stats.{{ $key }} ?? '—')"></strong></div><span class="stat-icon {{ in_array($key, ['openCars', 'overdueCars']) ? 'danger' : 'blue' }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span></article>
        @endforeach
    </div>
    <style>
        .atl-workspace.admin-dashboard {--atl-card-gap:12px;--atl-card-padding:16px;gap:var(--atl-card-gap)}
        .atl-workspace .stats-grid,
        .atl-visual-grid,
        .atl-chart-stack {gap:var(--atl-card-gap)}
        .atl-workspace .stats-grid > .stat-card,
        .atl-workspace .atl-card {padding:var(--atl-card-padding)}
        .atl-workspace .atl-card {display:flex;flex-direction:column;gap:var(--atl-card-gap);margin:0}
        .atl-workspace .atl-card > .atl-section-heading {align-items:flex-start;flex-wrap:wrap;gap:8px 12px;margin:0}
        .atl-card > .atl-section-heading > div {flex:1;overflow-wrap:anywhere}
        .atl-card > .atl-section-heading h2 {margin:0}
        .atl-card > .atl-section-heading .atl-muted {margin:4px 0 0}
        .atl-visual-grid {display:grid;grid-template-columns:minmax(0,1.35fr) minmax(0,1fr)}
        .atl-chart-stack {display:grid;grid-template-rows:repeat(2,minmax(0,1fr));min-width:0}
        .atl-compliance-card .atl-panel-content {display:grid;gap:12px;align-content:start}
        .atl-compliance-card .atl-empty,
        .atl-compliance-card > .atl-compliance-note {margin:0;padding:0}
        .atl-visual-grid .atl-compliance-row {padding:0;margin:0;border:0}
        .atl-visual-grid .atl-compliance-row .atl-section-heading {margin:0 0 .25rem;gap:.5rem;align-items:center}
        .atl-visual-grid .atl-compliance-row h3 {font-size:.8rem;line-height:1.3;margin:0}
        .atl-visual-grid .atl-compliance-row strong {font-size:.78rem;white-space:nowrap}
        .atl-visual-grid .atl-compliance-track {height:7px;margin:0}
        .atl-attention-wide {grid-column:1/-1}
        .atl-visual-chart,.atl-chart-placeholder {display:flex;align-items:center;justify-content:center;gap:12px;flex-wrap:wrap}
        .atl-ring {width:84px;height:84px;flex:none;border-radius:50%;display:grid;place-items:center;background:#e2e8f0}
        .atl-ring-center {width:64px;height:64px;border-radius:50%;display:grid;align-content:center;text-align:center;background:var(--atl-card-bg,#fff);color:#172b4d}
        .atl-ring-center strong {font-size:1.3rem;line-height:1.1}
        .atl-ring-center small {font-size:.55rem;color:#64748b}
        .atl-chart-legend,.atl-skeleton-legend {display:grid;flex:0 1 8rem;min-width:0;gap:4px}
        .atl-chart-legend div {display:flex;align-items:center;gap:8px;font-size:.73rem}
        .atl-chart-legend strong {margin-left:auto;min-width:2ch;text-align:right;font-variant-numeric:tabular-nums;font-size:.82rem}
        .atl-swatch {width:.65rem;height:.65rem;border-radius:3px;flex:none}
        .atl-quick-action {display:flex;align-items:center;gap:.75rem;padding:8px 0;border-bottom:1px solid #e2e8f0}
        .atl-quick-action:first-child {padding-top:0}
        .atl-quick-action:last-child {padding-bottom:0;border-bottom:0}
        .atl-quick-action strong {font-size:1.35rem;min-width:2rem}
        .atl-quick-action a {margin-left:auto;white-space:nowrap}
        .atl-loading-slot {display:grid;min-width:0}
        .atl-loading-slot > * {grid-area:1/1;min-width:0}
        .atl-content-hidden {visibility:hidden;pointer-events:none}
        .atl-compliance-slot,.atl-chart-slot {flex:1}
        .atl-chart-slot {min-height:84px}
        .atl-attention-slot {min-height:144px}
        .atl-compliance-placeholder {display:grid;gap:12px;align-content:start}
        .atl-compliance-placeholder .atl-skeleton-heading {margin-bottom:4px}
        .atl-skeleton-ring {width:84px;height:84px;border-radius:50%;flex:none}
        .atl-attention-placeholder {display:grid;grid-template-rows:repeat(3,1fr);gap:1px}
        .atl-attention-placeholder > div {display:flex;align-items:center;gap:.75rem;border-bottom:1px solid #e2e8f0}
        .atl-attention-placeholder > div:last-child {border-bottom:0}
        .atl-stats-loading .admin-stat-number {position:relative;color:transparent;min-width:2ch}
        .atl-stats-loading .admin-stat-number::after {content:'';position:absolute;inset:15% 0;background:#e8edf4;border-radius:5px}
        @media(prefers-reduced-motion:reduce){.atl-workspace .atl-skeleton{animation:none}}
        @media(max-width:760px){.atl-visual-grid{grid-template-columns:1fr}.atl-chart-stack{grid-template-rows:auto auto}}
    </style>
    <div class="atl-visual-grid">
    <section class="atl-card atl-compliance-card" aria-labelledby="atl-compliance-title" :aria-busy="loading"><div class="atl-section-heading atl-panel-header"><div><h2 id="atl-compliance-title">Organizational Compliance</h2><p class="atl-muted atl-compliance-note">Accepted audits · C ÷ (C + N)</p></div><a class="atl-secondary" href="/admin/reports">Reports</a></div>

        <div class="atl-loading-slot atl-compliance-slot">
        <div class="atl-loading-placeholder atl-compliance-placeholder" x-show="initialLoading" aria-hidden="true">
            @for($row = 0; $row < 5; $row++)
            <div><div class="atl-skeleton-heading"><span class="atl-skeleton atl-skeleton-name"></span><span class="atl-skeleton" style="width:3rem"></span></div><span class="atl-skeleton atl-skeleton-track"></span></div>
            @endfor
        </div>
        <div class="atl-panel-content" :class="{'atl-content-hidden': initialLoading}" :aria-hidden="initialLoading" x-cloak>
        <template x-for="department in data?.departmentCompliance || []" :key="department.id"><article class="atl-compliance-row"><div class="atl-section-heading"><h3 x-text="department.name"></h3><strong x-text="department.percentage === null ? 'Not Yet Assessed' : `${department.percentage}%`"></strong></div><div class="atl-compliance-track" :class="{'is-unassessed': department.percentage === null}" role="img" :title="`${department.completedAudits} accepted audits · C ${department.counts.C} · N ${department.counts.N} · O ${department.counts.O}`" :aria-label="department.percentage === null ? 'Not Yet Assessed' : `${department.percentage}% compliance`"><span :style="`width:${department.percentage ?? 0}%`"></span></div></article></template>
        <p x-cloak x-show="!initialLoading && !error && !data?.departmentCompliance.length" class="atl-empty">No departments or offices are available in your scope.</p>
        </div>
        </div>
        <p class="atl-muted atl-compliance-note">CAR closure does not change the original evaluation.</p>
    </section>

        <div class="atl-chart-stack">
        <section class="atl-card" aria-labelledby="atl-status-title" :aria-busy="loading">
            <div class="atl-section-heading"><div><h2 id="atl-status-title">Audit Status</h2><p class="atl-muted">All audit assignments within your scope</p></div><a class="atl-secondary" href="/audit-plans">Audit Plans</a></div>
            <div class="atl-loading-slot atl-chart-slot">
            <div class="atl-loading-placeholder atl-chart-placeholder" x-show="initialLoading" aria-hidden="true">
                <span class="atl-skeleton atl-skeleton-ring"></span>
                <div class="atl-skeleton-legend"><span class="atl-skeleton"></span><span class="atl-skeleton"></span><span class="atl-skeleton"></span></div>
            </div>
            <div class="atl-visual-chart" :class="{'atl-content-hidden': initialLoading || !data}" :aria-hidden="initialLoading || !data" x-cloak x-data="{ get total() { return Number(data?.assignmentTotal ?? 0) }, get active() { return Number(data?.stats.activeAudits ?? 0) }, get pending() { return Number(data?.stats.pendingReviews ?? 0) } }">
                <div class="atl-ring" aria-hidden="true" :style="total ? `background:conic-gradient(#d6ad48 0% ${pending/total*100}%, var(--atl-chart-blue, #254775) ${pending/total*100}% ${active/total*100}%, #94a3b8 ${active/total*100}% 100%)` : ''">
                    <div class="atl-ring-center"><strong x-text="total"></strong><small>Assignments</small></div>
                </div>
                <div class="atl-chart-legend">
                    <div><span class="atl-swatch" style="background:#d6ad48"></span>Pending review<strong x-text="pending"></strong></div>
                    <div><span class="atl-swatch" style="background:var(--atl-chart-blue, #254775)"></span>Other active<strong x-text="Math.max(0,active-pending)"></strong></div>
                    <div><span class="atl-swatch" style="background:#94a3b8"></span>Other statuses<strong x-text="Math.max(0,total-active)"></strong></div>
                </div>
            </div>
            </div>

        </section>
        <section class="atl-card" aria-labelledby="atl-team-title" :aria-busy="loading">
            <div class="atl-section-heading"><div><h2 id="atl-team-title">Audit Team Overview</h2><p class="atl-muted">Active accounts within CET</p></div></div>
            <div class="atl-loading-slot atl-chart-slot">
            <div class="atl-loading-placeholder atl-chart-placeholder" x-show="initialLoading" aria-hidden="true">
                <span class="atl-skeleton atl-skeleton-ring"></span>
                <div class="atl-skeleton-legend"><span class="atl-skeleton"></span><span class="atl-skeleton"></span><span class="atl-skeleton"></span></div>
            </div>
            <div class="atl-visual-chart" :class="{'atl-content-hidden': initialLoading || !data}" :aria-hidden="initialLoading || !data" x-cloak x-data="{ get auditors() { return Number(data?.people.auditors ?? 0) }, get auditees() { return Number(data?.people.auditees ?? 0) }, get total() { return this.auditors+this.auditees } }">
                <div class="atl-ring" aria-hidden="true" :style="total ? `background:conic-gradient(var(--atl-chart-blue, #254775) 0% ${auditors/total*100}%, #d6ad48 ${auditors/total*100}% 100%)` : ''">
                    <div class="atl-ring-center"><strong x-text="total"></strong><small>Active accounts</small></div>
                </div>
                <div class="atl-chart-legend">
                    <div><span class="atl-swatch" style="background:var(--atl-chart-blue, #254775)"></span>Total Auditors<strong x-text="auditors"></strong></div>
                    <div><span class="atl-swatch" style="background:#d6ad48"></span>Total Auditees<strong x-text="auditees"></strong></div>
                </div>
            </div>
            </div>

        </section>
        </div>
        <section class="atl-card atl-attention-wide" aria-labelledby="atl-attention-title" :aria-busy="loading">
            <div class="atl-section-heading"><h2 id="atl-attention-title">Requires Attention</h2></div>
            <div class="atl-loading-slot atl-attention-slot">
            <div class="atl-loading-placeholder atl-attention-placeholder" x-show="initialLoading" aria-hidden="true">
                @for($row = 0; $row < 3; $row++)
                <div><span class="atl-skeleton" style="width:2rem;height:1.35rem"></span><span class="atl-skeleton" style="width:10rem"></span><span class="atl-skeleton" style="width:3rem;margin-left:auto"></span></div>
                @endfor
            </div>
            <div :class="{'atl-content-hidden': initialLoading || !data}" :aria-hidden="initialLoading || !data" x-cloak>
                <div class="atl-quick-action"><strong style="color:var(--atl-attention-amber, #b6852f)" x-text="data?.stats.pendingReviews ?? 0"></strong><span>Pending audit reviews</span><a class="atl-secondary" href="/audits?view=reviews">View</a></div>
                <div class="atl-quick-action"><strong style="color:var(--atl-attention-red, #b84e4b)" x-text="data?.stats.overdueCars ?? 0"></strong><span>Overdue CARs</span><a class="atl-secondary" href="/admin/compliance-records?monitor=1&overdue=1">View</a></div>
                <div class="atl-quick-action"><strong style="color:var(--atl-attention-blue, #254775)" x-text="Math.max(0,(data?.stats.openCars ?? 0)-(data?.stats.overdueCars ?? 0))"></strong><span>Other open CARs</span><a class="atl-secondary" href="/admin/compliance-records?monitor=1">View</a></div>
            </div>
            </div>

        </section>
    </div>
    <section class="atl-card atl-assignment-link" aria-labelledby="atl-progress-title">
        <div class="atl-section-heading"><div><h2 id="atl-progress-title">Audit Assignment Progress</h2><p class="atl-muted">View checklist completion, individual assignments and returned submissions in the audit workspace.</p></div><a class="attention-button" href="/audit-plans">View plan assignments</a></div>
    </section>
</section>
