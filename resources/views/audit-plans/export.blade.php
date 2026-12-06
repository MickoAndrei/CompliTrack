<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Audit Plan Preparation Draft</title>
    <style>
        :root { color-scheme: light; font-family: Arial, sans-serif; color: #172033; }
        body { margin: 0; background: #eef2f7; }
        main { max-width: 920px; margin: 24px auto; padding: 36px; background: white; box-shadow: 0 4px 22px #1720331f; }
        header { border-bottom: 3px solid #0d2b62; padding-bottom: 18px; }
        h1 { margin: 0 0 6px; color: #0d2b62; font-size: 1.75rem; }
        h2 { margin: 28px 0 10px; color: #0d2b62; font-size: 1.1rem; }
        p { line-height: 1.5; }
        .notice { border-left: 5px solid #b7791f; background: #fff8e6; padding: 12px 14px; font-weight: 700; }
        .meta { color: #4a5568; font-size: .9rem; }
        dl { display: grid; grid-template-columns: minmax(150px, 220px) 1fr; gap: 8px 18px; margin: 0; }
        dt { font-weight: 700; }
        dd { margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #cbd5e0; padding: 8px; text-align: left; vertical-align: top; }
        th { background: #edf2f7; }
        code { overflow-wrap: anywhere; }
        .actions { display: flex; justify-content: flex-end; margin-bottom: 16px; }
        button { min-height: 44px; border: 0; border-radius: 6px; padding: 0 18px; color: white; background: #0d2b62; font-weight: 700; cursor: pointer; }
        @media (max-width: 640px) { main { margin: 0; padding: 20px; box-shadow: none; } dl { grid-template-columns: 1fr; } dt { margin-top: 8px; } }
        @media print { body { background: white; } main { max-width: none; margin: 0; padding: 0; box-shadow: none; } .actions { display: none; } }
        @page { margin: 18mm 12mm; @bottom-right { content: "Draft · Page " counter(page) " of " counter(pages); font: 9pt Arial, sans-serif; } }
        thead { display: table-header-group; } tr { break-inside: avoid; }
    </style>
</head>
<body>
@php
    $header = $snapshot['header'];
    $references = $header['referenceRevisions'] ?? [];
    $assignments = $header['assignments'] ?? [];
    $nameList = fn (array $ids, $names) => collect($ids)->map(fn ($id) => $names->get((string) $id, (string) $id))->join(', ');
@endphp
<main>
    <div class="actions"><button type="button" onclick="window.print()">Print or save as PDF</button></div>
    <header>
        <h1>Audit Plan Preparation Draft</h1>
        <p class="meta">{{ $document->documentReference ?: $document->fileCode }} · {{ $document->title ?: $document->originalName }}</p>
        <p class="meta">Plan IQA No.: {{ $header['iqaNumber'] ?? 'Not recorded' }} · Exact document revision {{ $snapshot['document']['revisionNumber'] ?? 'Not recorded' }} · Working-record effectivity: {{ $document->effectiveFrom ?: 'Not established' }}</p>
    </header>

    <p class="notice">Preparation draft only. This is not institutional authorization, approval, publication, or an official-template claim.</p>
    <p class="meta">Historical form reference only: Document Code No. FM-USTP-007-2 · Rev. No. 00 · Effective Date 10.01.21 (as printed in the supplied May 2024 copy). Current controlled-template status and signatory authority are unconfirmed. Historical pages “1 of 2” and “2 of 2” are not this draft's page count; generated print pages are numbered separately.</p>
    <p class="meta">Generated {{ now(config('system.timezone', 'Asia/Manila'))->format('d M Y, h:i A') }} PHT · Plan version {{ $snapshot['planVersion'] }} · State {{ ucfirst($snapshot['planState']) }}</p>

    <h2>Plan information</h2>
    <dl>
        <dt>IQA No.</dt><dd>{{ $header['iqaNumber'] ?? 'Not recorded' }}</dd>
        <dt>Audit type</dt><dd>{{ match ($header['auditType'] ?? null) { 'regular_full' => 'Regular / Full', 'special' => 'Special', default => 'Not recorded' } }}</dd>
        <dt>Audit title</dt><dd>{{ $header['cycle'] ?? 'Not recorded' }}</dd>
        <dt>Objectives</dt><dd>{{ $header['objectives'] ?? 'Not recorded' }}</dd>
        <dt>Campus</dt><dd>{{ $campusName ?: ($header['campusId'] ?? 'Not recorded') }}</dd>
        <dt>Scope</dt><dd>{{ $header['scope'] ?? 'Not recorded' }}</dd>
        <dt>Criteria</dt><dd>{{ $header['criteria'] ?? 'Not recorded' }}</dd>
        <dt>Schedule</dt><dd>{{ $header['scheduleStart'] ?? 'Not recorded' }} to {{ $header['scheduleEnd'] ?? 'Not recorded' }}</dd>
        <dt>Covered units</dt><dd>{{ $nameList($header['unitIds'] ?? [], $unitNames) ?: 'None recorded' }}</dd>
        <dt>College / registered group</dt><dd>{{ $nameList($header['organizationGroupIds'] ?? [], $groupNames) ?: 'Not applicable or not recorded' }}</dd>
        @if (!empty($header['applicableProcesses']))<dt>Previously recorded processes</dt><dd>{{ implode("\n", $header['applicableProcesses']) }}</dd>@endif
        <dt>Proposed ATL reviewers</dt><dd>{{ $nameList($header['reviewerIds'] ?? [], $reviewerNames) ?: 'None recorded' }}</dd>
        <dt>Independence procedure</dt><dd>{{ $header['procedureReference'] ?? 'Not recorded' }}</dd>
    </dl>

    <h2>Audit team</h2>
    @forelse($header['teamMembers'] ?? [] as $member)
        <p><strong>{{ $personNames->get($member['auditorId'], $member['auditorId']) }}</strong><br>{{ $member['independenceNotes'] ?? '' }}</p>
    @empty<p>Team membership not recorded separately in this version.</p>@endforelse
    <h2>Daily schedule — PHT (UTC+08:00)</h2>
    @php
        $entriesByDay = collect($header['scheduleEntries'] ?? [])->groupBy('date');
        $days = $entriesByDay->keys()->merge(collect($header['dailySecretaries'] ?? [])->pluck('date'))->filter()->unique()->sort()->values();
        $legacySecretaries = collect($header['dailySecretaries'] ?? [])->pluck('userId')->filter()->unique()->values();
        $secretaryId = array_key_exists('secretaryId', $header) ? $header['secretaryId'] : ($legacySecretaries->count() === 1 ? $legacySecretaries->first() : null);
        $start = $header['scheduleStart'] ?? '';
        $end = $header['scheduleEnd'] ?? '';
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) && $end >= $start) {
            try { $days = collect(\Carbon\CarbonPeriod::create($start, $end))->map(fn ($date) => $date->toDateString()); } catch (\Exception $exception) { /* Display recorded days for legacy dates. */ }
        }
        $referencesById = collect($references)->keyBy('revisionId');
        $referenceLabel = function ($id) use ($referencesById) {
            $reference = $referencesById->get($id);
            return $reference ? trim(($reference['reference'] ?? $reference['title'] ?? $id).(!empty($reference['revisionNumber']) ? ' · R'.$reference['revisionNumber'] : '').(($reference['revisionKind'] ?? null) === 'working' ? ' · Working draft' : '')) : $id;
        };
    @endphp
    @if($secretaryId)
        <p><strong>Secretary:</strong> {{ $personNames->get($secretaryId, $secretaryId) }}</p>
    @endif
    @foreach($days as $day)
        @php
            $entries = collect($entriesByDay->get($day, []));
            if (!$entries->contains(fn ($entry) => ($entry['type'] ?? '') === 'break' && ($entry['startTime'] ?? '') === '12:00')) {
                $entries->push(['id' => 'lunch-'.$day, 'type' => 'break', 'startTime' => '12:00', 'automaticLunch' => true]);
            }
            $entries = $entries->sortBy(fn ($entry) => ($entry['startTime'] ?? '').(!empty($entry['automaticLunch']) ? '1' : '0'));
            try { $date = \Carbon\CarbonImmutable::parse($day); $dayNumber = $start ? (int) \Carbon\CarbonImmutable::parse($start)->diffInDays($date) + 1 : $loop->iteration; $dayLabel = 'Day '.$dayNumber.': '.$date->format('F j, Y l'); }
            catch (\Exception $exception) { $dayLabel = 'Day '.$loop->iteration.': '.$day; }
        @endphp
        <table><thead><tr><th colspan="4">{{ $dayLabel }}</th></tr><tr><th>Time</th><th>Process / Area</th><th>Auditor</th><th>Auditee</th></tr></thead><tbody>
        @foreach($entries as $entry)
            <tr><td>{{ !empty($entry['automaticLunch']) ? '12:00 NOON' : (($entry['startTime'] ?? '').(!empty($entry['endTime']) ? '–'.$entry['endTime'] : ' (end not specified)')) }}</td>
                @if(($entry['type'] ?? '') === 'audit_session')
                    @php($mappings = array_merge([['unitId' => $entry['unitId'] ?? '', 'auditorIds' => $entry['auditorIds'] ?? []]], $entry['additionalUnitMappings'] ?? []))
                    <td>@if(!empty($entry['controlledRevisionIds'])){{ collect($entry['controlledRevisionIds'])->map($referenceLabel)->join(', ') }}<br>@endif
                        @if(!empty($entry['referenceStandards'])){{ $entry['referenceStandards'] }}<br>@endif
                        @if(!empty($entry['standardRevisionIds'])){{ collect($entry['standardRevisionIds'])->map($referenceLabel)->join(', ') }}<br>@endif
                        {{ $entry['processArea'] ?? '' }}</td>
                    <td>{{ $nameList(collect($mappings)->flatMap(fn ($mapping) => $mapping['auditorIds'] ?? [])->unique()->values()->all(), $personNames) }}</td>
                    <td>{{ $nameList(collect($mappings)->pluck('unitId')->all(), $unitNames) }}</td>
                @else
                    <td colspan="3" style="text-align:center">{{ !empty($entry['automaticLunch']) ? 'Lunch Break' : (($entry['meetingTitle'] ?? null) ?: ($entry['participantNotes'] ?? null) ?: ($entry['processArea'] ?? null) ?: (($entry['type'] ?? '') === 'break' ? (($entry['startTime'] ?? '') === '12:00' ? 'Lunch Break' : 'Break') : 'Meeting')) }}</td>
                @endif
            </tr>
        @endforeach
        </tbody></table>
    @endforeach

    <h2>Exact controlled-reference revisions</h2>
    @if ($references === [])
        <p>None selected.</p>
    @else
        <table><thead><tr><th>Reference</th><th>Title</th><th>Canonical document</th><th>Exact revision</th></tr></thead><tbody>
        @foreach ($references as $reference)
            <tr><td>{{ $reference['reference'] ?? 'Not recorded' }}@if (($reference['revisionKind'] ?? null) === 'working') <strong> — Working draft</strong>@endif
                @if (!empty($reference['externalReferenceRegistration']))
                    @php($registration = $reference['externalReferenceRegistration'])
                    <br><strong>ATL-attested external approval</strong><br>Source: {{ $registration['source'] ?? '' }}; edition: {{ $registration['sourceRevision'] ?? '' }}<br>Authority: {{ $registration['approvalAuthority'] ?? '' }}; approval: {{ $registration['approvalReference'] ?? '' }} ({{ $registration['approvalDate'] ?? '' }}); effective: {{ $registration['effectiveDate'] ?? '' }}
                @endif</td><td>{{ $reference['title'] ?? 'Not recorded' }}</td><td><code>{{ $reference['documentId'] ?? 'Not recorded' }}</code></td><td><code>{{ $reference['revisionId'] ?? 'Not recorded' }}</code> (revision {{ $reference['revisionNumber'] ?? 'unknown' }})</td></tr>
        @endforeach
        </tbody></table>
    @endif

    <h2>Proposed assignments</h2>
    @if ($assignments === [])
        <p>No proposed assignments recorded.</p>
    @else
        <table><thead><tr><th>Unit</th><th>Auditor identity</th><th>Date</th><th>Process and independence notes</th></tr></thead><tbody>
        @foreach ($assignments as $assignment)
            <tr><td>{{ $unitNames->get((string) ($assignment['unitId'] ?? ''), $assignment['unitId'] ?? 'Not recorded') }}</td><td>{{ $personNames->get($assignment['auditorId'] ?? '', $assignment['auditorId'] ?? 'Not recorded') }}</td><td>{{ $assignment['schedule'] ?? 'Not recorded' }}<br>{{ $assignment['startTime'] ?? '' }}–{{ $assignment['endTime'] ?? '' }}</td><td>{{ $assignment['process'] ?? 'No process recorded' }}<br>{{ $assignment['independenceNotes'] ?? 'No notes recorded' }}</td></tr>
        @endforeach
        </tbody></table>
    @endif

    <h2>Signatory sections — historical template information</h2>
    <p>Prepared by: {{ $preparedByName }} — recorded preparing ATL.<br>Reviewed by: IQA Coordinator / QMR — historical role label only; current authorized reviewer not established.<br>Approved by: Campus Director / Chancellor — historical role label only; current authority and matching external authorization required. No approval, signature or authorization is asserted by this draft.</p>
    <h2>Verification identity</h2>
    <dl>
        <dt>Canonical document ID</dt><dd><code>{{ $snapshot['document']['canonicalId'] }}</code></dd>
        <dt>Exact plan revision ID</dt><dd><code>{{ $snapshot['document']['revisionId'] }}</code></dd>
        <dt>Document revision</dt><dd>{{ $snapshot['document']['revisionNumber'] ?? 'Not recorded' }}</dd>
        <dt>Document checksum</dt><dd><code>{{ $snapshot['document']['checksum'] ?? 'Not recorded' }}</code></dd>
        <dt>Snapshot hash</dt><dd><code>{{ $snapshot['snapshotHash'] }}</code></dd>
    </dl>
</main>
</body>
</html>
