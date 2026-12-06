<?php

namespace Tests\Feature;

use App\Services\PasswordResetService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PasswordResetWatchTest extends TestCase
{
    public function test_multiple_watches_report_completion_for_the_same_reset(): void
    {
        $service = app(PasswordResetService::class);
        $first = $service->createWatch();
        $second = $service->createWatch();
        $resetHash = hash('sha256', 'test-reset-token');
        foreach ([$first, $second] as $watch) {
            Cache::put('password-reset-watch:'.hash('sha256', $watch), 'reset:'.$resetHash, now()->addMinutes(10));
            $this->assertSame('pending', $service->status($watch));
        }

        $service->complete($resetHash);
        $this->assertSame('completed', $service->status($first));
        $this->assertSame('completed', $service->status($second));
    }
}
