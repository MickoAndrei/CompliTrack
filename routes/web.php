<?php

use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\DocumentStorageController;
use App\Http\Controllers\Web\ProfileController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest:web')->group(function () {
    Route::view('/', 'auth.login');
    Route::view('/login', 'auth.login')->name('login');
});

// A bookmarked or refreshed logout URL must never perform a sign-out by GET.
Route::get('/logout', function (\Illuminate\Http\Request $request) {
    if ($request->user()) {
        return redirect('/profile')->with('status', 'Use Log Out to securely end your session.');
    }

    return redirect()->route('login');
});

Route::get('/activate-account/unavailable', [\App\Http\Controllers\Web\AccountActivationController::class, 'unavailable'])->name('account.activation.unavailable');

Route::middleware('throttle:5,1')->group(function () {
    Route::get('/account/activate', [\App\Http\Controllers\Web\AccountActivationController::class, 'activate'])->name('account.activate');
    Route::get('/activate-account', [\App\Http\Controllers\Web\AccountActivationController::class, 'activate']);
    Route::get('/forgot-password', [AuthController::class, 'showForgotForm'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendCode'])->name('password.email');
    Route::get('/reset-password', [AuthController::class, 'showResetForm'])->name('password.reset.form');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('password.update');
});

Route::middleware(['auth', \App\Http\Middleware\SystemAccess::class])->group(function () {
    Route::get('/account/setup', [\App\Http\Controllers\Web\AccountActivationController::class, 'show'])->name('account.setup');
    Route::post('/account/setup/password', [\App\Http\Controllers\Web\AccountActivationController::class, 'setPassword'])->middleware('throttle:5,1')->name('account.setup.password');
    Route::get('/audit-plans', function (\Illuminate\Http\Request $request) {
        abort_unless($request->user()->isActive && (in_array((int) $request->user()->roleId, [0, 1], true)
            || app(\App\Services\AuditPlanPermissions::class)->allows($request->user())), 403);
        return view('audit-plans.index');
    });
    Route::middleware('role:1,2')->group(function () {
        Route::post('/audits/{id}/requests', [\App\Http\Controllers\Web\AuditeeController::class, 'createRequest']);
        Route::post('/audits/{id}/requests/{requestId}/review', [\App\Http\Controllers\Web\AuditeeController::class, 'review']);
        Route::post('/audits/{id}/requests/{requestId}/publish', [\App\Http\Controllers\Web\AuditeeController::class, 'publish']);
        Route::get('/audits', [\App\Http\Controllers\Web\AuditController::class, 'index']);
        Route::get('/audits/{id}/items/{itemId}/auditee-evidence', [\App\Http\Controllers\Web\AuditController::class, 'itemEvidence']);
        Route::post('/audits/{id}/items/{itemId}/auditee-evidence/review', [\App\Http\Controllers\Web\AuditController::class, 'reviewAuditeeEvidence']);
        Route::get('/audits/{id}', [\App\Http\Controllers\Web\AuditController::class, 'show']);
        Route::post('/audits/{id}', [\App\Http\Controllers\Web\AuditController::class, 'update']);
        Route::post('/audits/{id}/deliberation', [\App\Http\Controllers\Web\AuditController::class, 'deliberate']);
        Route::post('/audits/{id}/cars', [\App\Http\Controllers\Web\AuditController::class, 'prepareCar']);
        Route::get('/audits/{id}/draft-report', [\App\Http\Controllers\Web\AuditController::class, 'draftReport']);
    });
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/session/logout-token', fn (\Illuminate\Http\Request $request) => response()
        ->json(['token' => $request->session()->token()])
        ->header('Cache-Control', 'private, no-store'))->name('logout.token');
    Route::patch('/profile', [ProfileController::class, 'updateProfile'])
        ->name('profile.update');
    Route::patch('/profile/password', [ProfileController::class, 'updatePassword'])
        ->middleware('throttle:5,1')->name('profile.password.update');
    Route::get('/profile', [ProfileController::class, 'redirectToRoleProfile']);

    Route::middleware('role:0')->prefix('super-admin')->group(function () {
        Route::view('/help', 'help.index');
        Route::view('/profile', 'auth.profile')->name('super-admin.profile');
        Route::view('/dashboard', 'super-admin.dashboard');
        Route::view('/users', 'super-admin.users');
        Route::view('/roles', 'super-admin.roles')->name('super-admin.roles');
        Route::get('/departments', fn (\Illuminate\Http\Request $request) => redirect('/super-admin/organizations'.($request->query('_tab') ? '?'.http_build_query(['_tab' => $request->query('_tab')]) : '')));
        Route::view('/organizations', 'super-admin.organizations');
        Route::get('/documents', [DocumentStorageController::class, 'index'])->name('super-admin.documents');
        Route::get('/documents/storage-status', [DocumentStorageController::class, 'status'])->name('super-admin.documents.status');
        Route::get('/documents/integrity', [DocumentStorageController::class, 'integrity'])->name('super-admin.documents.integrity');
        Route::post('/documents/integrity', [DocumentStorageController::class, 'verify'])->name('super-admin.documents.verify');
        Route::view('/logs', 'super-admin.logs');
        Route::view('/notifications', 'super-admin.notifications');
        Route::view('/settings', 'super-admin.settings')->middleware('can:database.switch');
        Route::post('/system/database-switch', [\App\Http\Controllers\Api\V1\SettingsController::class, 'requestDatabaseSwitch'])
            ->middleware(['can:database.switch', 'throttle:2,1']);
    });
    Route::middleware('role:1')->prefix('admin')->group(function () {
        Route::view('/help', 'help.index');
        Route::view('/profile', 'auth.profile')->name('admin.profile');
        Route::view('/dashboard', 'admin.dashboard');
        Route::get('/departments', fn (\Illuminate\Http\Request $request) => redirect('/admin/organizations'.($request->query('_tab') ? '?'.http_build_query(['_tab' => $request->query('_tab')]) : '')));
        Route::view('/organizations', 'super-admin.organizations');
        Route::view('/users', 'admin.users');
        Route::get('/compliance-records', [\App\Http\Controllers\Web\AtlWorkspaceController::class, 'records']);
        Route::post('/compliance-records/{id}/issue-part-1', [\App\Http\Controllers\Web\AtlWorkspaceController::class, 'issuePart1']);
        Route::post('/compliance-records/{id}/concurrence', [\App\Http\Controllers\Web\AtlWorkspaceController::class, 'concur']);
        Route::post('/compliance-records/{id}/closure', [\App\Http\Controllers\Api\V1\ComplianceCheckController::class, 'recordClosure']);
        Route::view('/documents', 'admin.archives');
        Route::view('/reports', 'admin.reports');
        Route::view('/notifications', 'admin.notifications');
    });
    Route::middleware('role:2')->prefix('auditor')->group(function () {
        Route::view('/help', 'help.index');
        Route::view('/profile', 'auth.profile')->name('auditor.profile');
        Route::view('/dashboard', 'auditor.dashboard');
        Route::view('/historical-records', 'auditor.checks')->middleware('EnsureUserIsActive')->name('auditor.historical-records');
        Route::get('/checks', fn (\Illuminate\Http\Request $request) => redirect()->route('auditor.historical-records', $request->query()));
        Route::get('/checks/{id}', [\App\Http\Controllers\Web\HistoricalComplianceController::class, 'show']);
        Route::get('/check-create', fn (\Illuminate\Http\Request $request) => redirect('/audits'.($request->has('_tab') ? '?'.http_build_query($request->only('_tab')) : '')));
        Route::view('/documents', 'auditor.archives');
        Route::view('/corrective-actions', 'auditor.corrective-actions');
        Route::post('/corrective-actions/{id}/plan-review', [\App\Http\Controllers\Api\V1\ComplianceCheckController::class, 'reviewPlan']);
        Route::view('/notifications', 'auditor.notifications');
    });
    Route::middleware('role:3')->prefix('auditee')->group(function () {
        Route::view('/profile', 'auth.profile')->name('auditee.profile');
        Route::get('/dashboard', [\App\Http\Controllers\Web\AuditeeController::class, 'dashboard']);
        Route::get('/evidence-requests', [\App\Http\Controllers\Web\AuditeeController::class, 'requests']);
        Route::post('/evidence-requests/{id}/{requestId}', [\App\Http\Controllers\Web\AuditeeController::class, 'respond']);
        Route::post('/finding-details/{id}/response', [\App\Http\Controllers\Web\AuditeeController::class, 'correctiveResponse']);
        Route::post('/finding-details/{id}/acknowledge-part-1', [\App\Http\Controllers\Web\AuditeeController::class, 'acknowledgePart1']);
        Route::post('/finding-details/{id}/corrective-action', [\App\Http\Controllers\Web\AuditeeController::class, 'correctivePlan']);
        Route::get('/my-findings', [\App\Http\Controllers\Web\AuditeeController::class, 'results']);
        Route::get('/finding-details/{id}', [\App\Http\Controllers\Web\AuditeeController::class, 'finding']);
        Route::get('/upload', fn (\Illuminate\Http\Request $request) => redirect('/auditee/documents'.($request->filled('checkId') ? '?'.http_build_query($request->only('checkId')) : '')));
        Route::get('/documents', [\App\Http\Controllers\Web\AuditeeController::class, 'archives']);
        Route::view('/notifications', 'auditee.notifications');
        Route::view('/help', 'auditee.help');
    });
});
