<?php

namespace App\Providers;

use App\Mail\PhpMailerTransport;
use App\Models\PersonalAccessToken;
use App\Services\DatabaseSwitchPermission;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;
use App\Contracts\{AuditPlanAuthorizationVerifier, AuditPlanPublicationObserver};
use App\Services\{NullAuditPlanPublicationObserver, UnavailableAuditPlanAuthorizationVerifier};

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(\App\Services\FirebaseMessaging::class);
        $this->app->bind(AuditPlanAuthorizationVerifier::class, UnavailableAuditPlanAuthorizationVerifier::class);
        $this->app->bind(AuditPlanPublicationObserver::class, NullAuditPlanPublicationObserver::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Auth::provider('portal', fn ($app, array $config) => new \App\Auth\PortalUserProvider($app['hash'], $config['model']));
        // Reuse Laravel's session guard, including its normal cookie encryption,
        // with a distinct remember-me cookie and login key for each tab context.
        Auth::extend('tab-session', function ($app, $name, array $config) {
            $tab = $app['request']->attributes->get('complitrack.tab');

            return $app['auth']->createSessionDriver($tab ? $name.'_tab_'.$tab : $name, $config);
        });
        \App\Models\Notification::observe(\App\Observers\NotificationPushObserver::class);
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
        Mail::extend('phpmailer', fn (array $config) => new PhpMailerTransport($config));
        Gate::define(
            DatabaseSwitchPermission::ABILITY,
            fn ($user) => app(DatabaseSwitchPermission::class)->allows($user),
        );
    }
}
