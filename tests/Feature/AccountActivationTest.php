<?php

namespace Tests\Feature;

use App\Http\Middleware\SystemAccess;
use App\Models\User;
use App\Notifications\PasswordResetLink;
use Illuminate\Http\Request;
use Tests\TestCase;

class AccountActivationTest extends TestCase
{
    public function test_invitation_email_describes_activation_and_expiry(): void
    {
        $mail = (new PasswordResetLink('https://example.test/activate-account', 'Test User', true))->toMail(new \stdClass());
        $this->assertSame('Activate your CompliTrack account', $mail->subject);
        $this->assertSame('Activate Account', $mail->actionText);
        $this->assertStringContainsString('24 hours', implode(' ', $mail->introLines));
        $reset = (new PasswordResetLink('https://example.test/reset-password'))->toMail(new \stdClass());
        $this->assertStringContainsString('10 minutes', implode(' ', $reset->introLines));
    }

    public function test_setup_session_cannot_access_application_or_api(): void
    {
        $user = new User();
        $user->forceFill(['roleId' => 0, 'isActive' => true, 'passwordChangeRequired' => true]);
        $middleware = new SystemAccess();
        $web = Request::create('/super-admin/dashboard');
        $web->setUserResolver(fn () => $user);
        $this->assertStringEndsWith('/account/setup', $middleware->handle($web, fn () => response('unexpected'))->headers->get('Location'));
        $api = Request::create('/api/v1/users');
        $api->setUserResolver(fn () => $user);
        $this->assertSame(403, $middleware->handle($api, fn () => response('unexpected'))->getStatusCode());
    }

    public function test_activation_entry_establishes_tab_before_consuming_link(): void
    {
        $this->get('/activate-account?email=user%40example.test&token='.str_repeat('a', 64))
            ->assertOk()->assertViewIs('auth.activation-entry')->assertSee('js/tab-session.js');
    }
}
