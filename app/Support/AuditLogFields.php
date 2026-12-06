<?php

namespace App\Support;

class AuditLogFields
{
    public const CATEGORIES = ['authentication', 'accounts', 'organization', 'documents', 'audits', 'permissions', 'security', 'notifications', 'system'];

    // Exact server-defined action/target pairs only. Unknown and legacy events
    // are not promoted to the System domain by a broad category or entity name.
    private const TECHNICAL_EVENTS = [
        'authentication' => ['Signed in', 'Signed out', 'Sign in rejected'],
        'security' => ['Access denied', 'Authentication or rate limit rejected', 'Requested technical activity log export'],
        'role' => ['Granted audit_plans.approve', 'Revoked audit_plans.approve', 'Granted cars.verify', 'Revoked cars.verify', 'Granted cars.close', 'Revoked cars.close'],
        'user' => ['Created user', 'Updated user', 'Updated user permissions', 'Deactivated user', 'Reactivated user',
            'Sent password reset link', 'Sent account activation link', 'Updated profile name', 'Changed account password', 'Reset account password',
            'Requested password reset code', 'Reset password via web', 'Updated administrative organizational scope', 'Recorded designation metadata'],
        'department' => ['Created department', 'Updated department', 'Deactivated department', 'Reactivated department', 'Registered organization', 'Updated organization configuration'],
        'college' => ['Registered organization', 'Updated organization configuration'],
        'campus' => ['Registered organization', 'Updated organization configuration'],
        'cluster' => ['Registered organization', 'Updated organization configuration'],
        'university' => ['Registered organization', 'Updated organization configuration'],
    ];

    public static function domain(string $action, string $entityType): string
    {
        if (in_array($action, self::TECHNICAL_EVENTS[$entityType] ?? [], true)) { return 'system'; }
        if (in_array($entityType, ['archive_document', 'qms_category'], true) || in_array($action, ['Assigned scoped QMS position', 'Updated scoped QMS folder permissions'], true)) { return 'document'; }
        if (in_array($entityType, ['audit', 'compliance_check'], true)) { return 'audit'; }
        return 'unknown';
    }

    public static function technicalFilter(?string $category = null): array
    {
        $pairs = [];
        foreach (self::TECHNICAL_EVENTS as $type => $actions) {
            foreach ($actions as $action) {
                if ($category !== null && self::category($action, $type) !== $category) { continue; }
                $pairs[] = ['entityType' => $type, 'action' => $action];
            }
        }
        return ['domain' => 'system', '$or' => $pairs ?: [['_id' => ['$exists' => false]]]];
    }

    // Keep legacy classification and the database filter in the same order.
    private const RULES = [
        ['action', 'permission|QMS.*shar|(?:shar|revok).*QMS|QMS.*(?:responsibility|position)', 'permissions'],
        ['action', 'sign(ed)?[ -]?(in|out)|logged|login|logout|password|authentication', 'authentication'],
        ['entityType', '^authentication$', 'authentication'],
        ['entityType', '^security$', 'security'],
        ['entityType', '^user$', 'accounts'],
        ['entityType', '^(department|college|campus|cluster)$', 'organization'],
        ['entityType', '^(archive_document|qms_category)$', 'documents'],
        ['entityType', '^(audit|compliance_check)$', 'audits'],
        ['entityType', '^notification$', 'notifications'],
    ];

    public static function category(string $action, string $entityType): string
    {
        foreach (self::RULES as [$field, $pattern, $category]) {
            if (preg_match('/'.$pattern.'/i', $field === 'action' ? $action : $entityType)) {
                return $category;
            }
        }

        return 'system';
    }

    public static function categoryFilter(string $category): array
    {
        $branches = array_map(fn ($rule) => [
            'case' => ['$regexMatch' => ['input' => ['$ifNull' => ['$'.$rule[0], '']], 'regex' => $rule[1], 'options' => 'i']],
            'then' => $rule[2],
        ], self::RULES);

        return ['$or' => [
            ['category' => $category],
            ['category' => null, '$expr' => ['$eq' => [['$switch' => ['branches' => $branches, 'default' => 'system']], $category]]],
        ]];
    }

    public static function outcomeFilter(string $outcome): array
    {
        return $outcome === 'success'
            ? ['$or' => [['outcome' => 'success'], ['outcome' => null]]]
            : ['outcome' => $outcome];
    }
}
