<?php

namespace App\Services;

/** Explicit logical labels only; neither folder names nor file contents confer a classification. */
class QmsLogicalAreas
{
    public const AREAS = [
        'reference_standards' => 'Reference Standards',
        'forms_templates' => 'Forms and Templates',
        'organizational_documents' => 'Organizational Documents',
        'audit_cycles' => 'Audit Cycles',
        'document_archives' => 'Document Archives',
    ];

    public function valid(?string $area): bool
    {
        return $area !== null && array_key_exists($area, self::AREAS);
    }
}
