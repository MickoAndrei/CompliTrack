<section class="atl-workspace admin-dashboard" x-data="atlWorkspace" @atl-review-saved.window="load()" :aria-busy="loading">
    <p x-page-notice x-cloak x-show="error" class="atl-error" role="alert" x-text="error"></p>

    <div class="stats-grid" :class="{'atl-stats-loading': loading}">
        @foreach([['activeAudits', 'Active Audits', 'clipboard-list'], ['pendingReviews', 'Pending Audit Reviews', 'clipboard-check'], ['openCars', 'Open CARs', 'triangle-alert'], ['overdueCars', 'Overdue Corrective Actions', 'clock-alert']] as [$key, $label, $icon])
        <article class="stat-card"><div class="admin-stat-info"><span class="admin-stat-label">{{ $label }}</span><strong class="admin-stat-number" x-text="loading ? '—' : (data?.stats.{{ $key }} ?? '—')"></strong></div><span class="stat-icon {{ in_array($key, ['openCars', 'overdueCars']) ? 'danger' : 'blue' }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span></article>
        @endforeach
    </div>
    <style>
        .atl-workspace .atl-card {padding:12px 14px}
        .atl-workspace .atl-card > .atl-section-heading {gap:8px;margin-bottom:8px}
        .atl-visual-grid {display:grid;grid-template-columns:minmax(0,1.35fr) minmax(0,1fr);gap:8px;align-items:stretch;margin-top:8px}
        .atl-chart-stack {display:grid;grid-template-rows:repeat(2,minmax(0,1fr));gap:8px;min-width:0}
        .atl-visual-grid .atl-compliance-card {display:flex;flex-direction:column;justify-content:flex-start;padding:12px 14px}
        .atl-visual-grid .atl-compliance-card .atl-panel-content {display:grid;gap:.65rem;align-content:center;flex:1}
        .atl-visual-grid .atl-compliance-row {padding:0;margin:0;border:0}
        .atl-visual-grid .atl-compliance-row .atl-section-heading {margin:0 0 .25rem;gap:.5rem;align-items:center}
        .atl-visual-grid .atl-compliance-row h3 {font-size:.8rem;line-height:1.3;margin:0}
        .atl-visual-grid .atl-compliance-row strong {font-size:.78rem;white-space:nowrap}
        .atl-visual-grid .atl-compliance-track {height:7px;margin:0}
        .atl-visual-grid .atl-compliance-note {font-size:.72rem;margin:.25rem 0}
        .atl-chart-stack .atl-card {padding:10px 14px}
        .atl-chart-stack .atl-card > .atl-section-heading {margin-bottom:3px}
        .atl-chart-stack .atl-muted {font-size:.72rem;margin:0}
        .atl-chart-stack .atl-visual-chart {gap:.8rem;padding:.5rem 0 0;flex-wrap:nowrap}
        .atl-chart-stack .atl-ring {width:84px;height:84px}
        .atl-chart-stack .atl-ring-center {width:64px;height:64px}
        .atl-chart-stack .atl-ring-center strong {font-size:1.3rem}
        .atl-chart-stack .atl-ring-center small {font-size:.55rem}
        .atl-chart-stack .atl-chart-legend {gap:.35rem;min-width:0}
        .atl-chart-stack .atl-chart-legend div {font-size:.73rem}
        .atl-chart-stack .atl-chart-legend strong {font-size:.82rem}
        .atl-attention-wide {grid-column:1/-1}
        .atl-visual-grid .atl-card {min-width:0;margin:0}
        .atl-visual-chart {display:flex;align-items:center;justify-content:center;gap:1.5rem;flex-wrap:wrap;padding:1rem 0}
        .atl-ring {width:132px;height:132px;flex:none;border-radius:50%;display:grid;place-items:center;background:#e2e8f0}
        .atl-ring-center {width:100px;height:100px;border-radius:50%;display:grid;align-content:center;text-align:center;background:var(--atl-card-bg,#fff);color:#172b4d}
        .atl-ring-center strong {font-size:1.9rem;line-height:1.1}
        .atl-ring-center small {font-size:.7rem;color:#64748b}
        .atl-chart-legend {display:grid;gap:.75rem;min-width:145px;flex:0 1 auto}
        .atl-chart-legend div {display:flex;align-items:center;gap:.5rem;font-size:.875rem}
        .atl-chart-legend strong {margin-left:auto;min-width:2ch;text-align:right;font-variant-numeric:tabular-nums;font-size:1rem}
        .atl-swatch {width:.65rem;height:.65rem;border-radius:3px;flex:none}
        .atl-quick-action {display:flex;align-items:center;gap:.75rem;padding:8px 0;border-bottom:1px solid #e2e8f0}
        .atl-quick-action:last-child {border-bottom:0}
        .atl-quick-action strong {font-size:1.35rem;min-width:2rem}
        .atl-quick-action a {margin-left:auto;white-space:nowrap}
        .atl-loading-slot {display:grid;min-width:0}
        .atl-loading-slot > * {grid-area:1/1;min-width:0}
        .atl-content-hidden {visibility:hidden;pointer-events:none}
        .atl-compliance-slot {flex:1;min-height:190px}
        .atl-chart-slot {min-height:92px}
        .atl-attention-slot {min-height:144px}
        .atl-workspace .atl-assignment-link {margin-top:8px}
        .atl-assignment-link > .atl-section-heading {margin-bottom:0!important}
        .atl-assignment-link .atl-muted {margin-bottom:0}
        .atl-loading-placeholder {align-self:stretch;align-content:center}
        .atl-compliance-placeholder {display:grid;gap:.65rem}
        .atl-compliance-placeholder .atl-skeleton-heading {margin-bottom:.4rem}
        .atl-chart-placeholder {display:flex;align-items:center;justify-content:center;gap:.8rem;padding-top:.5rem}
        .atl-skeleton-ring {width:84px;height:84px;border-radius:50%;flex:none}
        .atl-skeleton-legend {display:grid;gap:.5rem;width:140px}
        .atl-attention-placeholder {display:grid;grid-template-rows:repeat(3,1fr);gap:1px}
        .atl-attention-placeholder > div {display:flex;align-items:center;gap:.75rem;border-bottom:1px solid #e2e8f0}
        .atl-attention-placeholder > div:last-child {border-bottom:0}
        .atl-stats-loading .admin-stat-number {position:relative;color:transparent;min-width:2ch}
        .atl-stats-loading .admin-stat-number::after {content:'';position:absolute;inset:15% 0;background:#e8edf4;border-radius:5px}
        @media(prefers-reduced-motion:reduce){.atl-workspace .atl-skeleton{animation:none}}
        @media(max-width:760px){.atl-visual-grid{grid-template-columns:1fr}.atl-chart-stack{grid-template-rows:auto auto}}
        .atl-workspace {display:grid;gap:8px}
        .atl-workspace > .stats-grid {margin:0;gap:8px}
        .atl-workspace .stats-grid .stat-card {min-height:80px;padding:10px 14px;margin:0}
        .atl-workspace .atl-visual-grid {grid-template-columns:repeat(2,minmax(0,1fr));margin:0;gap:8px}
        .atl-workspace .atl-card {margin:0;min-width:0;padding:12px 14px}
        .atl-workspace .atl-section-heading h2 {font-size:.95rem;margin:0}
        .atl-workspace .atl-muted {font-size:.73rem;margin:0}
        .atl-workspace .atl-ring {width:104px;height:104px}
        .atl-workspace .atl-ring-center {width:78px;height:78px}
        .atl-workspace .atl-ring-center strong {font-size:1.45rem}
        .atl-workspace .atl-ring-center small {font-size:.6rem}
        .atl-workspace .atl-visual-chart {gap:16px;padding:8px 0;flex-wrap:wrap}
        .atl-workspace .atl-chart-legend {flex:1;min-width:125px;gap:6px}
        .atl-workspace .atl-chart-legend div {font-size:.75rem}
        .atl-workspace .atl-chart-legend strong {font-size:.85rem}
        .atl-workspace .atl-compliance-slot {min-height:155px}
        .atl-workspace .atl-compliance-card .atl-panel-content {gap:7px;align-content:start}
        .atl-workspace .atl-attention-slot {min-height:170px}
        .atl-workspace .atl-attention-placeholder {grid-template-rows:repeat(4,1fr)}
        .atl-workspace .atl-quick-action {text-decoration:none;color:inherit;gap:8px;padding:6px 0;min-height:39px}
        .atl-workspace .atl-quick-action:hover {background:#f8fafc}
        .atl-workspace .atl-action-icon {display:grid;place-items:center;width:30px;height:30px;flex:none;border-radius:7px;background:#eff6ff;color:#2563eb}
        .atl-workspace .atl-action-icon svg {width:16px;height:16px}
        .atl-workspace .atl-action-copy {flex:1;min-width:0;display:grid;gap:1px;font-size:.77rem;font-weight:600}
        .atl-workspace .atl-action-copy small {font-size:.68rem;font-weight:400;color:#64748b}
        .atl-workspace .atl-quick-action strong {font-size:1rem;min-width:0}
        .atl-workspace .atl-action-arrow {width:14px;height:14px;color:#64748b;flex:none}
        .atl-workspace .atl-progress-bar {display:flex;height:19px;border-radius:6px;overflow:hidden;background:#e2e8f0}
        .atl-workspace .atl-progress-bar span {min-width:0;display:grid;place-items:center;color:white;font-size:11px;font-weight:700;overflow:hidden}
        .atl-workspace .atl-progress-legend {display:flex;flex-wrap:wrap;gap:6px 14px;margin-top:8px;font-size:.72rem;color:#475569}
        .atl-workspace .atl-progress-legend > span {display:flex;align-items:center;gap:5px}
        .atl-workspace .atl-nco-rate {display:flex;justify-content:space-between;align-items:center;border-top:1px solid #e2e8f0;padding-top:8px;font-size:.75rem;color:#64748b}
        .atl-workspace .atl-nco-rate strong {color:#15803d;font-size:1rem}
        .atl-workspace .atl-card a:focus-visible {outline:2px solid #00205b;outline-offset:2px}
        @media(max-width:900px){.atl-workspace .atl-visual-grid {grid-template-columns:1fr}}
        @media(max-width:640px){.atl-workspace .stats-grid {grid-template-columns:repeat(2,minmax(0,1fr))}.atl-workspace .atl-section-heading {flex-wrap:wrap}}
    </style>
    <section class="atl-card" aria-labelledby="atl-progress-title" :aria-busy="loading">
        <div class="atl-section-heading"><h2 id="atl-progress-title">Audit Assignment Progress</h2><a class="atl-secondary" href="/audits">Manage assignments</a></div>
        <div class="atl-loading-slot">
            <div x-show="loading" aria-hidden="true"><span class="atl-skeleton atl-skeleton-track" style="height:19px"></span><span class="atl-skeleton" style="width:70%;margin-top:8px"></span></div>
            <div x-cloak :class="{'atl-content-hidden': loading || !data}" :aria-hidden="loading || !data">
                <div class="atl-section-heading"><p class="atl-muted" x-text="`${data?.assignmentTotal ?? 0} total assignments`"></p><strong class="atl-muted" x-text="data?.assignmentTotal ? `${completionRate} completed` : 'No assignments yet'"></strong></div>
                <div class="atl-progress-bar" role="img" :aria-label="assignmentSegments.map(s => `${s.label}: ${s.count}`).join(', ')">
                    <template x-for="segment in assignmentSegments.filter(s => s.count > 0)" :key="segment.key"><span :style="`flex:${segment.count} 1 0%;background:${segment.color}`" :title="`${segment.label}: ${segment.count}`" x-text="segment.count"></span></template>
                </div>
                <div class="atl-progress-legend"><template x-for="segment in assignmentSegments" :key="segment.key"><span><i class="atl-swatch" :style="`background:${segment.color}`" aria-hidden="true"></i><span x-text="`${segment.label} (${segment.count})`"></span></span></template></div>
            </div>
        </div>
    </section>
    <div class="atl-visual-grid">
    <section class="atl-card" aria-labelledby="atl-attention-title" :aria-busy="loading">
        <div class="atl-section-heading"><h2 id="atl-attention-title">Requires Attention</h2></div>
        <div class="atl-loading-slot atl-attention-slot">
            <div class="atl-loading-placeholder atl-attention-placeholder" x-show="loading" aria-hidden="true">
                @for($row = 0; $row < 4; $row++)
                <div><span class="atl-skeleton" style="width:30px;height:30px"></span><span class="atl-skeleton" style="width:60%"></span><span class="atl-skeleton" style="width:20px;margin-left:auto"></span></div>
                @endfor
            </div>
            <div x-cloak :class="{'atl-content-hidden': loading || !data}" :aria-hidden="loading || !data">
                @foreach([
                    ['Pending audit reviews','Submitted audit results','clipboard-check','#2563eb','#eff6ff','data?.stats.pendingReviews ?? 0','/audits?view=reviews&status=submitted'],
                    ['Returned audits','Awaiting auditor revision','undo-2','#b45309','#fffbeb','data?.assignmentStatusCounts?.returned ?? 0','/audits?status=returned'],
                    ['Overdue CARs','Past target closure date','triangle-alert','#dc2626','#fef2f2','data?.stats.overdueCars ?? 0','/admin/compliance-records?monitor=1&overdue=1'],
                    ['Other open CARs','Corrective actions in progress','clipboard-list','#254775','#eff6ff','Math.max(0,(data?.stats.openCars ?? 0)-(data?.stats.overdueCars ?? 0))','/admin/compliance-records?monitor=1']
                ] as [$label,$description,$icon,$color,$background,$count,$href])
                <a class="atl-quick-action" href="{{ $href }}"><span class="atl-action-icon" style="color:{{ $color }};background:{{ $background }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span><span class="atl-action-copy">{{ $label }}<small>{{ $description }}</small></span><strong style="color:{{ $color }}" x-text="{{ $count }}"></strong><i class="atl-action-arrow" data-lucide="chevron-right" aria-hidden="true"></i></a>
                @endforeach
            </div>
        </div>
    </section>
    <section class="atl-card" aria-labelledby="atl-nco-title" :aria-busy="loading">
        <div class="atl-section-heading"><h2 id="atl-nco-title">N/C/O Overview</h2></div>
        <p class="atl-muted">Combined checklist results · Accepted audits</p>
        <div class="atl-loading-slot atl-chart-slot">
            <div class="atl-loading-placeholder atl-chart-placeholder" x-show="loading" aria-hidden="true"><span class="atl-skeleton atl-skeleton-ring"></span><div class="atl-skeleton-legend"><span class="atl-skeleton"></span><span class="atl-skeleton"></span><span class="atl-skeleton"></span></div></div>
            <div x-cloak :class="{'atl-content-hidden': loading || !data}" :aria-hidden="loading || !data">
                <div class="atl-visual-chart">
                    <div class="atl-ring" aria-hidden="true" :style="`background:${ncoGradient}`"><div class="atl-ring-center"><strong x-text="data?.ncoOverview?.total ?? 0"></strong><small>Assessments</small></div></div>
                    <div class="atl-chart-legend"><template x-for="segment in ncoSegments" :key="segment.key"><div><span class="atl-swatch" :style="`background:${segment.color}`"></span><span x-text="`${segment.label} (${segment.key})`"></span><strong x-text="segment.count"></strong></div></template></div>
                </div>
                <div class="atl-nco-rate"><span>Compliance · C ÷ (C + N)</span><strong x-text="data?.ncoOverview?.percentage == null ? 'Not yet assessed' : `${data.ncoOverview.percentage}%`"></strong></div>
            </div>
        </div>
    </section>
    <section class="atl-card atl-compliance-card" aria-labelledby="atl-compliance-title" :aria-busy="loading"><div class="atl-section-heading atl-panel-header"><div><h2 id="atl-compliance-title">Department Compliance</h2><p class="atl-muted atl-compliance-note">Accepted audits · C ÷ (C + N)</p></div><a class="atl-secondary" href="/admin/reports">Reports</a></div>

        <div class="atl-loading-slot atl-compliance-slot">
        <div class="atl-loading-placeholder atl-compliance-placeholder" x-show="loading" aria-hidden="true">
            @for($row = 0; $row < 5; $row++)
            <div><div class="atl-skeleton-heading"><span class="atl-skeleton atl-skeleton-name"></span><span class="atl-skeleton" style="width:3rem"></span></div><span class="atl-skeleton atl-skeleton-track"></span></div>
            @endfor
        </div>
        <div class="atl-panel-content" :class="{'atl-content-hidden': loading}" :aria-hidden="loading" x-cloak>
        <template x-for="department in data?.departmentCompliance || []" :key="department.id"><article class="atl-compliance-row"><div class="atl-section-heading"><h3 x-text="department.name"></h3><strong x-text="department.percentage === null ? 'Not Yet Assessed' : `${department.percentage}%`"></strong></div><div class="atl-compliance-track" :class="{'is-unassessed': department.percentage === null}" role="img" :title="`${department.completedAudits} accepted audits · C ${department.counts.C} · N ${department.counts.N} · O ${department.counts.O}`" :aria-label="department.percentage === null ? 'Not Yet Assessed' : `${department.percentage}% compliance`"><span :style="`width:${department.percentage ?? 0}%`"></span></div></article></template>
        <p x-cloak x-show="!loading && !error && !data?.departmentCompliance.length" class="atl-empty">No verified CET departments are available in your scope.</p>
        </div>
        </div>
        <p class="atl-muted atl-compliance-note">CAR closure does not change the original evaluation.</p>
    </section>

        <section class="atl-card" aria-labelledby="atl-team-title" :aria-busy="loading">
            <div class="atl-section-heading"><h2 id="atl-team-title">Audit Team Overview</h2></div>
            <p class="atl-muted">Active accounts within CET</p>
            <div class="atl-loading-slot atl-chart-slot">
            <div class="atl-loading-placeholder atl-chart-placeholder" x-show="loading" aria-hidden="true">
                <span class="atl-skeleton atl-skeleton-ring"></span>
                <div class="atl-skeleton-legend"><span class="atl-skeleton"></span><span class="atl-skeleton"></span><span class="atl-skeleton"></span></div>
            </div>
            <div class="atl-visual-chart" :class="{'atl-content-hidden': loading || !data}" :aria-hidden="loading || !data" x-cloak x-data="{ get auditors() { return Number(data?.people.auditors ?? 0) }, get auditees() { return Number(data?.people.auditees ?? 0) }, get total() { return this.auditors+this.auditees } }">
                <div class="atl-ring" aria-hidden="true" :style="total ? `background:conic-gradient(#00205b 0% ${auditors/total*100}%, #ffc72c ${auditors/total*100}% 100%)` : ''">
                    <div class="atl-ring-center"><strong x-text="total"></strong><small>Active accounts</small></div>
                </div>
                <div class="atl-chart-legend">
                    <div><span class="atl-swatch" style="background:#00205b"></span>Total Auditors<strong x-text="auditors"></strong></div>
                    <div><span class="atl-swatch" style="background:#ffc72c"></span>Total Auditees<strong x-text="auditees"></strong></div>
                </div>
            </div>
            </div>

        </section>
    </div>
</section>