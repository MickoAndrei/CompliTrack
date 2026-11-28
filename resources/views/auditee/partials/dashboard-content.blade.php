@php
    $pendingRequests = $requests->whereIn('status', ['requested', 'needs_information']);
    $openCars = $checks->where('result', 'non_compliant')
        ->whereIn('correctiveStatus', \App\Support\CarStatus::storedValues(['open', 'in_progress', 'awaiting_verification', 'returned_for_revision']));
    $closedCars = $checks->where('result', 'non_compliant')->where('correctiveStatus', 'closed');
    $compliantCount = $checks->where('result', 'compliant')->count() + $published->where('result', 'C')->count();
    $nonCompliantCount = $checks->where('result', 'non_compliant')->count() + $published->where('result', 'N')->count();
    $applicableTotal = $compliantCount + $nonCompliantCount;
    $compliancePercent = $applicableTotal > 0 ? round(100 * $compliantCount / $applicableTotal, 1) : null;
@endphp

<section class="auditee-dashboard workflow-page">
    @if(!empty($cycleReadOnly))
        <div class="dashboard-action" role="note">
            <div>
                <strong>Read-only historical cycle</strong>
                <p class="workflow-muted">This audit cycle is closed or archived. Records remain visible for reference only.</p>
            </div>
            <span class="oversight-readonly">Read-only</span>
        </div>
    @endif

    <div class="auditor-summary-grid">
        <article class="auditee-metric-card metric-stat-card">
            <div class="metric-info">
                <span class="metric-label">Pending Evidence Requests</span>
                <strong class="metric-number color-dark">{{ $pendingRequests->count() }}</strong>
            </div>
            <div class="metric-icon-box blue"><i data-lucide="clipboard-check" aria-hidden="true"></i></div>
        </article>
        <article class="auditee-metric-card metric-stat-card">
            <div class="metric-info">
                <span class="metric-label">Shared Audit Results</span>
                <strong class="metric-number color-dark">{{ $published->count() }}</strong>
            </div>
            <div class="metric-icon-box green"><i data-lucide="file-check-2" aria-hidden="true"></i></div>
        </article>
        <article class="auditee-metric-card metric-stat-card">
            <div class="metric-info">
                <span class="metric-label">Open CARs</span>
                <strong class="metric-number color-dark">{{ $openCars->count() }}</strong>
            </div>
            <div class="metric-icon-box danger"><i data-lucide="triangle-alert" aria-hidden="true"></i></div>
        </article>
        <article class="auditee-metric-card metric-stat-card">
            <div class="metric-info">
                <span class="metric-label">Compliance Rate</span>
                <strong class="metric-number color-dark">{{ $compliancePercent === null ? '—' : $compliancePercent.'%' }}</strong>
            </div>
            <div class="metric-icon-box green"><i data-lucide="percent" aria-hidden="true"></i></div>
        </article>
    </div>

    <div class="workflow-grid">
        <section class="workflow-card dashboard-evidence-card" aria-labelledby="auditee-requests-heading">
            <div class="dashboard-section-heading">
                <h2 id="auditee-requests-heading">Evidence Requests</h2>
                <a href="/auditee/evidence-requests">View all</a>
            </div>
            @forelse($requests->take(4) as $entry)
                <div class="dashboard-record">
                    <div class="dashboard-section-heading">
                        <strong>{{ $entry['auditCode'] ?? 'Audit' }} — {{ $entry['title'] ?? ($entry['referenceStandard'] ?? 'Evidence Request') }}</strong>
                        <span class="dashboard-badge">{{ ucwords(str_replace('_', ' ', $entry['status'] ?? 'requested')) }}</span>
                    </div>
                    <p>{{ \Illuminate\Support\Str::limit($entry['description'] ?? '', 120) }}</p>
                    <a href="/auditee/evidence-requests#request-{{ $entry['id'] ?? '' }}">Open request</a>
                </div>
            @empty
                <div class="dashboard-empty">
                    <i data-lucide="inbox" aria-hidden="true"></i>
                    <div>
                        <p>No evidence requests found for the selected audit cycle.</p>
                    </div>
                </div>
            @endforelse
        </section>

        <section class="workflow-card" aria-labelledby="auditee-findings-heading">
            <div class="dashboard-section-heading">
                <h2 id="auditee-findings-heading">Findings &amp; Corrective Actions</h2>
                <a href="/auditee/my-findings">My audit results</a>
            </div>
            @forelse($checks->take(4) as $check)
                <div class="dashboard-record">
                    <div class="dashboard-section-heading">
                        <a data-result-modal-open href="/auditee/finding-details/{{ $check->getKey() }}">{{ $check->checkCode }}</a>
                        <span class="dashboard-badge">{{ $check->result === 'compliant' ? 'Compliant' : ucwords(str_replace('_', ' ', $check->correctiveStatus ?? 'open')) }}</span>
                    </div>
                    <p>{{ $check->referenceStandard ?? 'Compliance Check' }} · {{ $check->dueDate ? 'Due '.$check->dueDate->format('M j, Y') : 'No target date' }}</p>
                </div>
            @empty
                @forelse($published->take(4) as $entry)
                    <div class="dashboard-record">
                        <div class="dashboard-section-heading">
                            <strong>{{ $entry['auditCode'] }}</strong>
                            <span class="dashboard-badge">{{ $entry['result'] }}</span>
                        </div>
                        <p>{{ \Illuminate\Support\Str::limit($entry['summary'] ?? '', 120) }}</p>
                    </div>
                @empty
                    <div class="dashboard-empty">
                        <i data-lucide="circle-check" aria-hidden="true"></i>
                        <div>
                            <p>No findings or corrective actions in the selected audit cycle.</p>
                        </div>
                    </div>
                @endforelse
            @endforelse
        </section>
    </div>

    <div class="dashboard-info-grid">
        <section class="workflow-card dashboard-activity" aria-labelledby="auditee-notifications-heading">
            <div class="dashboard-section-heading">
                <h2 id="auditee-notifications-heading">Recent Notifications</h2>
                <a href="/auditee/notifications">View all</a>
            </div>
            <div class="dashboard-activity-scroll" tabindex="0">
                @forelse($notifications as $notification)
                    <div class="dashboard-record">
                        <strong>{{ $notification->title ?? 'Notification' }}</strong>
                        <p>{{ $notification->message ?? '' }}</p>
                        <time>{{ $notification->createdAt?->format('M j, Y g:i A') ?? '' }}</time>
                    </div>
                @empty
                    <p class="workflow-muted">No notifications recorded for this audit cycle.</p>
                @endforelse
            </div>
        </section>

        <section class="workflow-card" aria-labelledby="auditee-summary-heading">
            <div class="dashboard-section-heading">
                <h2 id="auditee-summary-heading">CAR Closure Summary</h2>
                <a href="/auditee/my-findings?actionable=1">Actionable CARs</a>
            </div>
            <div class="dashboard-record">
                <p><strong>Open / In Progress CARs:</strong> {{ $openCars->count() }}</p>
                <p><strong>Closed CARs:</strong> {{ $closedCars->count() }}</p>
                <p><strong>Shared Accepted Results:</strong> {{ $published->count() }}</p>
            </div>
            @if(empty($cycleReadOnly))
                <a href="/auditee/evidence-requests" class="dashboard-action-link">Respond to Evidence Requests</a>
            @endif
        </section>

        @if(!empty($oversight))
            <section class="workflow-card" aria-labelledby="auditee-oversight-heading">
                <div class="dashboard-section-heading oversight-heading">
                    <h2 id="auditee-oversight-heading"><i data-lucide="building-2" aria-hidden="true"></i>{{ $oversight['responsibility'] }} Oversight</h2>
                    <span class="oversight-readonly">Read-only</span>
                </div>
                <div class="oversight-metrics">
                    <div><strong>{{ $oversight['units'] ?? 0 }}</strong><span>Units</span></div>
                    <div><strong>{{ $oversight['audits'] ?? 0 }}</strong><span>Audits</span></div>
                    <div><strong>{{ $oversight['openCars'] ?? 0 }}</strong><span>Open CARs</span></div>
                </div>
                @if(!empty($oversight['records']) && count($oversight['records']))
                    <div class="oversight-scroll" tabindex="0">
                        <table class="oversight-table">
                            <thead><tr><th>Audit</th><th>Unit</th><th>Status</th></tr></thead>
                            <tbody>
                                @foreach($oversight['records'] as $record)
                                    <tr>
                                        <td>{{ $record['reference'] }}</td>
                                        <td>{{ $record['department'] }}</td>
                                        <td><span class="oversight-status">{{ $record['status'] }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="oversight-empty">No unit audit records for this cycle.</p>
                @endif
            </section>
        @else
            <section class="workflow-card" aria-labelledby="auditee-docs-heading">
                <div class="dashboard-section-heading">
                    <h2 id="auditee-docs-heading">QMS Documents</h2>
                    <a href="/auditee/documents">Open repository</a>
                </div>
                <p class="oversight-description">Access authorized quality management documents and upload permitted evidence files.</p>
                <a href="/auditee/documents" class="dashboard-action-link">Browse QMS Documents</a>
            </section>
        @endif
    </div>
</section>
