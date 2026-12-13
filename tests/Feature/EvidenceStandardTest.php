<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\ArchiveController;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EvidenceStandardTest extends TestCase
{
    // Stop before persistence using an invalid PNG signature. This exercises
    // the actual upload rules without writing to a user's archive.
    private function validationErrors(array $fields): array
    {
        $request = Request::create('/api/v1/documents/upload', 'POST', $fields, [], [
            'file' => UploadedFile::fake()->createWithContent('page.png', 'not a PNG'),
        ]);
        try {
            app(ArchiveController::class)->upload($request);
            $this->fail('Invalid PNG was accepted');
        } catch (ValidationException $error) {
            return array_keys($error->errors());
        }
    }

    public function test_check_criterion_passes_prevalidation_but_files_are_still_checked(): void
    {
        $check = ['checkId' => str_repeat('1', 24)];
        foreach (['Test', 'ISO9001-9.2', 'Signed records and training logs'] as $criterion) {
            $this->assertSame(['file'], $this->validationErrors($check + ['referenceStandard' => $criterion]));
        }
        $this->assertSame(['referenceStandard'], $this->validationErrors($check + ['referenceStandard' => '']));
    }

    public function test_audit_request_still_requires_a_listed_standard(): void
    {
        $this->assertSame(['referenceStandard'], $this->validationErrors([
            'auditId' => str_repeat('1', 24),
            'requestId' => (string) \Illuminate\Support\Str::uuid(),
            'referenceStandard' => 'Test',
        ]));
    }
}
