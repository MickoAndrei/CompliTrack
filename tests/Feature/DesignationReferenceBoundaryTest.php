<?php

namespace Tests\Feature;

use App\Http\Middleware\SystemAccess;
use App\Models\User;
use MongoDB\BSON\ObjectId;
use Tests\TestCase;

class DesignationReferenceBoundaryTest extends TestCase
{
    private function actor(int $role): User
    {
        $actor = new User(['fullName' => 'Test', 'roleId' => $role, 'isActive' => true]);
        $actor->setAttribute('_id', new ObjectId());
        return $actor;
    }

    public function test_business_roles_cannot_read_or_record_designation_metadata(): void
    {
        $this->withoutMiddleware(SystemAccess::class);
        foreach ([1, 2, 3] as $role) {
            $this->actingAs($this->actor($role));
            $this->getJson('/api/v1/designation-references?personId=0123456789abcdef01234567')->assertForbidden();
            $this->postJson('/api/v1/designation-references', [])->assertForbidden();
        }
    }

    public function test_verified_status_cannot_be_submitted_to_the_register(): void
    {
        $this->withoutMiddleware(SystemAccess::class);
        $this->actingAs($this->actor(0))->postJson('/api/v1/designation-references', [
            'referenceNumber' => 'TEST', 'title' => 'Test authorization',
            'documentId' => '0123456789abcdef01234567', 'revisionId' => '0123456789abcdef01234568',
            'personId' => '0123456789abcdef01234569', 'issuerLevel' => 'university', 'issuerId' => 'ustp',
            'responsibility' => 'atl', 'authorizedScopes' => [['level' => 'university', 'organizationId' => 'ustp']],
            'effectiveDate' => '2026-12-02', 'verificationStatus' => 'verified',
        ])->assertUnprocessable()->assertJsonValidationErrors('verificationStatus');
    }
}
