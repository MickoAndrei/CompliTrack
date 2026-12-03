<?php

namespace Tests\Unit;

use App\Http\Controllers\Api\V1\AuditLogController;
use App\Support\AuditLogFields;
use PHPUnit\Framework\TestCase;

class TechnicalLogDomainTest extends TestCase
{
    private function included(array $record, ?string $category = null): bool
    {
        $filter = AuditLogFields::technicalFilter($category);
        if (($record['domain'] ?? null) !== $filter['domain']) { return false; }
        foreach ($filter['$or'] as $pair) {
            if (isset($pair['action'], $pair['entityType']) && $pair['action'] === ($record['action'] ?? null)
                && $pair['entityType'] === ($record['entityType'] ?? null)) { return true; }
        }
        return false;
    }

    public function test_only_explicit_technical_pairs_with_system_domain_are_included(): void
    {
        $technical = ['domain' => 'system', 'action' => 'Signed in', 'entityType' => 'authentication'];
        $this->assertSame('system', AuditLogFields::domain('Signed in', 'authentication'));
        $this->assertTrue($this->included($technical));
        $this->assertTrue($this->included($technical, 'authentication'));
        $this->assertFalse($this->included($technical, 'audits'));
        $this->assertFalse($this->included(['action' => 'Signed in', 'entityType' => 'authentication']));
        $this->assertFalse($this->included(['domain' => 'system', 'action' => 'Viewed QMS document metadata', 'entityType' => 'archive_document']));
        $this->assertFalse($this->included(['domain' => 'system', 'action' => 'Assigned scoped QMS position', 'entityType' => 'user']));
        $this->assertFalse($this->included(['domain' => 'system', 'action' => 'Unknown system event', 'entityType' => 'security']));
        $this->assertSame('document', AuditLogFields::domain('Assigned scoped QMS position', 'user'));
        $this->assertSame('audit', AuditLogFields::domain('Assigned audit', 'audit'));
        $this->assertSame('unknown', AuditLogFields::domain('Unknown event', 'security'));
    }

    public function test_csv_formula_prefixes_are_neutralized_even_after_whitespace(): void
    {
        foreach (['=1+1', '  +cmd', "\t@cmd", "\r-2", "\n=3", "\u{00a0}=4"] as $value) {
            $this->assertSame("'".$value, AuditLogController::csvCell($value));
        }
        $this->assertSame('ordinary', AuditLogController::csvCell('ordinary'));
    }
}
