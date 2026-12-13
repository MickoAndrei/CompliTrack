<?php

namespace App\Support;

final class AuditeeResult
{
    public static function present(array $row): array
    {
        $item = $row['data'];
        if ($row['type'] === 'legacy') {
            $status = CarStatus::canonical($item->correctiveStatus);
            $hasCar = $item->result === 'non_compliant' && CarStatus::known($status) && $status !== 'proposed';
            return [
                'code' => $item->checkCode,
                'subtitle' => $item->referenceStandard,
                'date' => $item->createdAt?->format('M j, Y'),
                'result' => $item->result,
                'carStatus' => $hasCar ? $status : null,
                'checkId' => (string) $item->getKey(),
            ];
        }

        // Only include published fields and files already authorized by visibleResults.
        return [
            'code' => $item['auditCode'].' · Item '.($item['itemNumber'] ?? 'not recorded'),
            'subtitle' => implode(' · ', array_filter([$item['question'], $item['department']])),
            'date' => PortalDate::format($item['at'] ?? null, true),
            'result' => match ($item['result']) {
                'C' => 'compliant', 'N' => 'non_compliant', 'O' => 'observation', default => 'unknown',
            },
            'carStatus' => CarStatus::canonical($item['carStatus'] ?? null),
            'checkId' => $item['carId'] ?? null,
            'carCode' => $item['carCode'] ?? null,
            'requestId' => $item['requestId'] ?? null,
            'auditId' => $item['auditId'],
            'details' => [
                'Department' => $item['department'],
                'Checklist item' => $item['question'] ?: ($item['questionRecorded'] ? 'Checklist item not shared' : 'Checklist item title not recorded'),
                'Criterion' => $item['criterion'] ?: ($item['criterionRecorded'] ? 'Criterion not shared' : 'No criterion recorded'),
                'Assigned DPM' => collect($item['dpmReferences'] ?? [])->map(fn ($d) => $d['code'].' · Rev '.$d['revision'])->implode(', '),
                'Finding description' => $item['finding'] ?: ($item['findingRecorded'] ? 'Finding description not shared' : 'No finding description provided'),
                'Audit remarks' => $item['remarks'] ?: 'Not recorded',
                'Result status' => ($item['status'] ?? null) === 'evaluation_shared' ? 'Shared by the auditor' : 'Accepted and shared',
                'Evidence reviews' => ($item['evidenceCount'] ?? 0).' recorded',
            ],
            'files' => collect($item['evidenceFiles'] ?? [])->map(fn ($file) => [
                'id' => $file['id'], 'filename' => $file['filename'], 'size' => $file['size'],
                'preview' => !empty($file['previewUrl']),
            ])->values(),
        ];
    }
}
