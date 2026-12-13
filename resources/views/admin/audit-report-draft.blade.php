<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Draft deliberation report — {{ $audit->auditCode }}</title>
    <style>
        body{font:16px/1.55 Arial,sans-serif;color:#172033;margin:0;background:#eef1f5}main{max-width:960px;margin:24px auto;background:#fff;padding:40px;border:1px solid #c9ced8}header{border-bottom:3px solid #0b2f6b;margin-bottom:24px}.watermark{color:#9b1c1c;font-weight:800;letter-spacing:.08em}.meta{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px 24px}.item{border-top:1px solid #d7dbe2;padding:18px 0}.badge{display:inline-block;border:1px solid #8a93a2;padding:2px 8px;border-radius:999px;font-weight:700}.hash{overflow-wrap:anywhere;font-family:monospace;font-size:12px}@media(max-width:640px){main{margin:0;padding:20px}.meta{grid-template-columns:1fr}}@media print{body{background:#fff}main{border:0;margin:0;max-width:none}.no-print{display:none}}
    </style>
</head>
<body><main>
    <header><p class="watermark">DRAFT — FOR DELIBERATION ONLY</p><h1>{{ $audit->title }}</h1><p>{{ $audit->auditCode }} · {{ $audit->departmentName }}</p></header>
    <p>This working export is not an official IQA report and does not record external issuance authorization.</p>
    <div class="meta"><p><strong>Audit cycle</strong><br>{{ $audit->cycle ?: 'Not recorded' }}</p><p><strong>Process</strong><br>{{ $audit->process ?: 'Not recorded' }}</p><p><strong>Scope</strong><br>{{ $audit->scope ?: 'Not recorded' }}</p><p><strong>Objectives</strong><br>{{ $audit->objectives ?: 'Not recorded' }}</p><p><strong>Result version</strong><br>{{ $submission['number'] }}</p><p><strong>Submitted</strong><br>{{ \App\Support\PortalDate::format($submission['submittedAt'] ?? null) }}</p></div>
    <h2>Deliberation summary</h2><p>{{ $audit->deliberation['summary'] ?? 'No deliberation summary has been recorded.' }}</p>
    <h2>Exact submitted results</h2>
    @foreach($submission['items'] ?? [] as $index => $item)<section class="item"><h3>{{ $index + 1 }}. {{ $item['question'] ?? 'Check item' }}</h3><p><span class="badge">{{ $item['result'] ?? 'Unanswered' }}</span> {{ $item['criteria'] ?? $item['reference'] ?? 'Criterion not recorded' }}</p><p><strong>Remarks:</strong> {{ $item['remarks'] ?? 'Not recorded' }}</p><p><strong>Finding:</strong> {{ $item['finding'] ?? 'Not recorded' }}</p></section>@endforeach
    <footer><p class="hash"><strong>Submitted result SHA-256:</strong> {{ $submission['hash'] }}</p><p class="hash"><strong>Deliberation SHA-256:</strong> {{ $audit->deliberation['hash'] ?? 'Not recorded' }}</p><button class="no-print" type="button" onclick="window.print()">Print / Save PDF working copy</button></footer>
</main></body></html>
