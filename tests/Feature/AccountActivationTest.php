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
        config(['app.url' => 'https://invites.example.test/']);
        $token = str_repeat('a', 64);
        $mail = PasswordResetLink::forAccountActivation('user@example.test', $token, 'Test User')->toMail(new \stdClass());

        $url = 'https://invites.example.test/account/activate?email=user%40example.test&token='.$token;
        $this->assertSame($url, $mail->actionUrl);
        $this->assertStringContainsString('href="'.e($url).'"', (string) $mail->render());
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

    public function test_incomplete_invitation_opens_the_branded_activation_help_page(): void
    {
        $this->withoutVite();
        $tab = str_repeat('a', 32);

        $this->get('/account/activate?_tab='.$tab)
            ->assertRedirect(route('account.activation.unavailable', ['_tab' => $tab]))
            ->assertHeader('Referrer-Policy', 'no-referrer');

        $this->get('/activate-account/unavailable?_tab='.$tab)
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSee('Activation link unavailable')
            ->assertSee('images/complitrack-brand.png')
            ->assertDontSee('Forgot password');
    }

    public function test_activation_entry_establishes_tab_before_consuming_link(): void
    {
        $query = '?email=user%40example.test&token='.str_repeat('a', 64);
        foreach (['/account/activate', '/activate-account'] as $path) {
            $this->get($path.$query)
                ->assertOk()->assertViewIs('auth.activation-entry')->assertSee('js/tab-session.js');
        }
    }
}
