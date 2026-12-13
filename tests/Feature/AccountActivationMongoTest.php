<?php

namespace Tests\Feature;

use App\Models\PasswordResetToken;
use App\Models\User;
use App\Notifications\PasswordResetLink;
use Illuminate\Support\Facades\{Auth, Hash, Notification};
use Tests\Support\UsesIsolatedMongo;
use Tests\TestCase;

class AccountActivationMongoTest extends TestCase
{
    use UsesIsolatedMongo;

    private ?string $database = null;
    private const PREFIX = 'complitrack_activation_test_';
    private const TAB = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->database = $this->connectToIsolatedMongo(self::PREFIX);
        Notification::fake();
    }

    protected function tearDown(): void
    {
        if ($this->database) $this->dropIsolatedMongo($this->database, self::PREFIX);
        parent::tearDown();
    }

    private function invitation(): array
    {
        $admin = User::create(['email' => 'admin@example.test', 'fullName' => 'Admin', 'roleId' => 0, 'isActive' => true, 'password' => 'Admin-password-123']);
        $this->actingAs($admin)->postJson('/api/v1/users', ['email' => 'new@example.test', 'fullName' => 'New User', 'roleId' => 0])->assertCreated();
        $user = User::where('email', 'new@example.test')->firstOrFail();
        $this->assertTrue($user->passwordChangeRequired);
        $query = [];
        Notification::assertSentOnDemand(PasswordResetLink::class, function ($notification, $channels, $notifiable) use (&$query) {
            $url = $notification->toMail($notifiable)->actionUrl;
            $this->assertStringContainsString('/account/activate?', $url);
            parse_str(parse_url($url, PHP_URL_QUERY), $query);
            return true;
        });
        Auth::guard('web')->logout();
        Auth::shouldUse('web');
        return [$user, $query];
    }

    public function test_invitation_signs_in_once_and_requires_a_password_before_access(): void
    {
        [$user, $query] = $this->invitation();
        $query['_tab'] = self::TAB;
        $url = '/account/activate?'.http_build_query($query);
        $this->get($url)->assertRedirectContains('/account/setup')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertSame('new@example.test', Auth::guard('web')->user()->email);
        $this->assertTrue(Auth::guard('web')->user()->passwordChangeRequired);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->get('/super-admin/dashboard?_tab='.self::TAB)->assertRedirectContains('/account/setup');
        $this->get('/account/setup?_tab='.self::TAB)->assertOk()->assertSee('Activate account and continue');
        $this->post('/account/setup/password?_tab='.self::TAB, ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->post('/account/setup/password?_tab='.self::TAB, ['password' => 'New-password-123!', 'password_confirmation' => 'New-password-123!'])->assertRedirectContains('/super-admin/dashboard');
        $this->assertTrue(Hash::check('New-password-123!', $user->fresh()->password));
        $this->assertFalse($user->fresh()->passwordChangeRequired);
        $this->get($url)->assertRedirectContains('/activate-account/unavailable');
    }

    public function test_expired_and_wrong_account_invitations_cannot_sign_in(): void
    {
        [$user, $query] = $this->invitation();
        $token = PasswordResetToken::where('email', $user->email)->firstOrFail();
        $token->createdAt = now()->subHours(24)->subSecond(); $token->save();
        $query['_tab'] = self::TAB;
        $this->get('/account/activate?'.http_build_query($query))->assertRedirectContains('/activate-account/unavailable');
        $this->assertGuest('web');
        $token->createdAt = now()->subHours(23); $token->userId = (string) new \MongoDB\BSON\ObjectId(); $token->save();
        $this->get('/account/activate?'.http_build_query($query))->assertRedirectContains('/activate-account/unavailable');
        $this->assertGuest('web');
    }

    public function test_administrator_can_replace_an_expired_invitation(): void
    {
        [$user, $old] = $this->invitation();
        $admin = User::where('email', 'admin@example.test')->firstOrFail();
        $this->actingAs($admin)->postJson('/api/v1/users/'.$user->getKey().'/reset-password')
            ->assertOk()->assertJsonPath('message', 'A new account activation link was sent.');
        $newToken = PasswordResetToken::where('email', $user->email)->firstOrFail();
        $this->assertSame('account_setup', $newToken->purpose);
        $this->assertNotSame(hash('sha256', $old['token']), $newToken->token);
        Auth::guard('web')->logout(); Auth::shouldUse('web');
        $old['_tab'] = self::TAB;
        $this->get('/account/activate?'.http_build_query($old))->assertRedirectContains('/activate-account/unavailable');
        $this->assertGuest('web');
    }

    public function test_administrator_can_replace_a_used_invitation_before_setup_finishes(): void
    {
        [$user, $query] = $this->invitation();
        $query['_tab'] = self::TAB;
        $this->get('/account/activate?'.http_build_query($query))->assertRedirectContains('/account/setup');
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertTrue($user->fresh()->passwordChangeRequired);

        $admin = User::where('email', 'admin@example.test')->firstOrFail();
        $this->actingAs($admin)->postJson('/api/v1/users/'.$user->getKey().'/reset-password')
            ->assertOk()->assertJsonPath('message', 'A new account activation link was sent.');
        $this->assertSame('account_setup', PasswordResetToken::where('email', $user->email)->firstOrFail()->purpose);
    }

    public function test_migration_extends_existing_token_expiration_index(): void
    {
        $collection = \Illuminate\Support\Facades\DB::connection('mongodb')->getMongoDB()->selectCollection('password_reset_tokens');
        $collection->createIndex(['createdAt' => 1], ['name' => 'password_reset_tokens_created_ttl', 'expireAfterSeconds' => 600]);
        $migration = require database_path('migrations/2026_12_06_000000_extend_account_activation_token_retention.php');
        $migration->up();
        $index = collect(iterator_to_array($collection->listIndexes()))->first(fn ($index) => $index->getName() === 'password_reset_tokens_created_ttl');
        $this->assertSame(86400, $index['expireAfterSeconds']);
    }
}
