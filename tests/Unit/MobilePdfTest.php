<?php

namespace Tests\Unit;

use App\Http\Middleware\MobileSync;
use Illuminate\Http\Request;
use Tests\TestCase;

class MobilePdfTest extends TestCase
{
    public function test_only_matching_pdf_requests_skip_the_body(): void
    {
        $request = Request::create('/api/v1/documents/id/download');
        $send = fn ($body) => MobileSync::verifiedFile($request, $body, hash('sha256', $body), ['Cache-Control' => 'private, no-store']);
        $bytes = '%PDF-test';
        $this->assertFalse($send($bytes)->headers->has('X-CT-Pdf'));
        $request->headers->set('X-CT-Pdf', 'v1');
        $first = $send($bytes);
        $this->assertSame($bytes, $first->getContent());
        $request->headers->set('X-CT-Pdf', $first->headers->get('X-CT-Pdf'));
        $next = $send($bytes);
        $this->assertSame(204, $next->getStatusCode());
        $this->assertSame('', $next->getContent());
        $this->assertTrue($next->headers->hasCacheControlDirective('no-store'));
        $this->assertSame('%PDF-revised', $send('%PDF-revised')->getContent());
        $this->assertSame('other', $send('other')->getContent());
    }
}
