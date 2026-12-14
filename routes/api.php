<?php

use App\Http\Controllers\Api\V1\ArchiveController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ComplianceCheckController;
use App\Http\Controllers\Api\V1\DatabaseStatsController;
use App\Http\Controllers\Api\V1\DepartmentController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;

// Capability URLs are short-lived; save callbacks additionally require the server JWT.
Route::get('/system/database-switch/{requestId}', [\App\Http\Controllers\Api\V1\SettingsController::class, 'databaseSwitchProgress'])
    ->whereUuid('requestId')->name('database-switch.progress')
    ->middleware(\Illuminate\Routing\Middleware\ValidateSignature::relative(['_tab']));

Route::get('/document-editor/{session}/file', [\App\Http\Controllers\Api\V1\DocumentEditorController::class, 'file'])->middleware('throttle:120,1');
Route::post('/document-editor/{session}/callback', [\App\Http\Controllers\Api\V1\DocumentEditorController::class, 'callback'])->middleware('throttle:120,1');

Route::prefix('v1')->group(function () {
    Route::get('/version', fn () => response()->json([
        'version' => config('app.version'),
    ]));

    // Auth (public)
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware(['throttle:5,1', \App\Http\Middleware\SystemAccess::class]);
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword']);
    Route::post('/auth/password-reset-status', [AuthController::class, 'resetStatus'])->middleware('throttle:60,1');

    Route::middleware(['auth:sanctum,api', EnsureUserIsActive::class, \App\Http\Middleware\SystemAccess::class, \App\Http\Middleware\MobileSync::class])->group(function () {
        Route::middleware('role:3')->get('/auditee/my-findings', [\App\Http\Controllers\Web\AuditeeController::class, 'results']);
        Route::middleware('role:3')->prefix('auditee/finding-details/{id}')
            ->where(['id' => '[a-fA-F0-9]{24}'])->group(function () {
                Route::post('/acknowledge-part-1', [\App\Http\Controllers\Web\AuditeeController::class, 'acknowledgePart1']);
                Route::post('/corrective-action', [\App\Http\Controllers\Web\AuditeeController::class, 'correctivePlan']);
            });
        Route::middleware('role:3')->prefix('auditee/evidence-requests/{id}/{requestId}')
            ->where(['id' => '[a-fA-F0-9]{24}', 'requestId' => '[a-fA-F0-9-]{36}'])->group(function () {
                Route::get('/', [\App\Http\Controllers\Web\AuditeeController::class, 'requestDetails']);
                Route::post('/', [\App\Http\Controllers\Web\AuditeeController::class, 'respond']);
            });
        Route::middleware('role:3')->get('/auditee/metrics', [\App\Http\Controllers\Web\AuditeeController::class, 'dashboard']);
        Route::middleware('role:3')->get('/auditee/evidence-requests', [\App\Http\Controllers\Web\AuditeeController::class, 'requests']);
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::patch('/auth/profile', [\App\Http\Controllers\Web\ProfileController::class, 'updateProfile']);
        Route::get('/organizations', [\App\Http\Controllers\Api\V1\OrganizationController::class, 'index']);
        Route::middleware('role:0')->group(function () {
            Route::get('/organizations/search', [\App\Http\Controllers\Api\V1\OrganizationController::class, 'search'])->middleware('throttle:60,1');
            Route::get('/organizations/{level}/{id}/impact', [\App\Http\Controllers\Api\V1\OrganizationController::class, 'impact']);
            Route::post('/organizations', [\App\Http\Controllers\Api\V1\OrganizationController::class, 'store']);
            Route::patch('/organizations/{level}/{id}', [\App\Http\Controllers\Api\V1\OrganizationController::class, 'update']);
            Route::patch('/users/{id}/organizational-scopes', [\App\Http\Controllers\Api\V1\OrganizationController::class, 'scopes']);
        });
        Route::get('/auth/avatar', [AuthController::class, 'avatar']);
        Route::put('/push-installations', [\App\Http\Controllers\Api\V1\PushInstallationController::class, 'store'])->middleware('throttle:30,1');
        Route::delete('/push-installations', [\App\Http\Controllers\Api\V1\PushInstallationController::class, 'destroy'])->middleware('throttle:30,1');
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::patch('/auth/password', [AuthController::class, 'changePassword']);
        Route::post('/auth/avatar', [AuthController::class, 'uploadAvatar']);

        Route::middleware('role:0,1,2')->get('/directory/auditees', [UserController::class, 'auditees']);
        Route::middleware('role:0,1,2,3')->get('/directory/departments', [DepartmentController::class, 'index']);
        Route::middleware('role:0')->get('/directory/organization', [DepartmentController::class, 'organizationSummary']);

        // Admin/ATL directories are read-only; account and department writes belong to Super Admin.
        Route::middleware('role:1')->get('/admin/workspace', [\App\Http\Controllers\Web\AtlWorkspaceController::class, 'summary']);
        Route::middleware('role:1')->group(function () {
            Route::get('/admin/cars', [\App\Http\Controllers\Web\AtlWorkspaceController::class, 'carIndex']);
            Route::get('/admin/cars/export', [\App\Http\Controllers\Web\AtlWorkspaceController::class, 'carExport']);
            Route::post('/admin/cars/{id}/issue-part-1', [\App\Http\Controllers\Web\AtlWorkspaceController::class, 'issuePart1']);
            Route::post('/admin/cars/{id}/concurrence', [\App\Http\Controllers\Web\AtlWorkspaceController::class, 'concur']);
            Route::post('/admin/cars/{id}/closure', [ComplianceCheckController::class, 'recordClosure']);
            Route::get('/admin/cars/{id}', [\App\Http\Controllers\Web\AtlWorkspaceController::class, 'carDetail'])->where('id', '[a-fA-F0-9]{24}');
            Route::get('/admin/audit-reviews', [\App\Http\Controllers\Web\AuditController::class, 'reviewQueueJson']);
            Route::get('/admin/audit-reviews/{id}', [\App\Http\Controllers\Web\AuditController::class, 'reviewJson']);
            Route::post('/admin/audit-reviews/{id}/decision', [\App\Http\Controllers\Web\AuditController::class, 'mobileReviewDecision']);
            Route::post('/admin/audit-reviews/{id}/deliberation', [\App\Http\Controllers\Web\AuditController::class, 'deliberate']);
            Route::post('/admin/audit-reviews/{id}/cars', [\App\Http\Controllers\Web\AuditController::class, 'prepareCar']);
        });
        Route::middleware(['role:0', 'throttle:60,1'])->group(function () {
            Route::get('/designation-references', [\App\Http\Controllers\Api\V1\DesignationReferenceController::class, 'index']);
            Route::post('/designation-references', [\App\Http\Controllers\Api\V1\DesignationReferenceController::class, 'store']);
        });
        Route::middleware('role:0')->get('/users/options', [UserController::class, 'options']);
        Route::middleware(['role:0', 'throttle:60,1'])->post('/users/check-email', [UserController::class, 'checkEmail']);
        Route::middleware('role:0')->get('/roles', [\App\Http\Controllers\Api\V1\RolePermissionController::class, 'index']);
        Route::middleware(['role:0', 'throttle:10,1'])->patch('/roles/{id}/permissions', [\App\Http\Controllers\Api\V1\RolePermissionController::class, 'update']);
        Route::post('/audit-plans', [\App\Http\Controllers\Api\V1\AuditPlanController::class, 'create']);
        Route::post('/audit-plans/{id}/attachment', [\App\Http\Controllers\Api\V1\AuditPlanController::class, 'uploadAttachment']);
        Route::delete('/audit-plans/{id}/attachment', [\App\Http\Controllers\Api\V1\AuditPlanController::class, 'removeAttachment']);
        Route::get('/audit-plans/{id}/attachment/preview', [\App\Http\Controllers\Api\V1\AuditPlanController::class, 'previewAttachment']);
        Route::get('/audit-plans', [\App\Http\Controllers\Api\V1\AuditPlanController::class, 'index']);
        Route::get('/audit-plans/team-options', [\App\Http\Controllers\Api\V1\AuditPlanController::class, 'teamOptions']);
        Route::get('/audit-plans/historical-assignments', [\App\Http\Controllers\Api\V1\AuditPlanController::class, 'historicalAssignments']);
        Route::get('/audit-plans/{id}/assignments', [\App\Http\Controllers\Api\V1\AuditPlanController::class, 'assignments']);
        Route::get('/audit-plans/{id}/export', [\App\Http\Controllers\Api\V1\AuditPlanController::class, 'export']);
        Route::get('/audit-plans/{id}/export/print', [\App\Http\Controllers\Api\V1\AuditPlanController::class, 'printableExport']);
        Route::post('/audit-plans/{id}/authorization-evidence', [\App\Http\Controllers\Api\V1\AuditPlanController::class, 'attachEvidence']);
        Route::middleware('role:0')->post('/audit-plans/{id}/publish', [\App\Http\Controllers\Api\V1\AuditPlanController::class, 'publish']);
        Route::post('/audit-plans/{id}', [\App\Http\Controllers\Api\V1\AuditPlanController::class, 'update']);
        Route::middleware('role:0,1')->group(function () {
            Route::apiResource('users', UserController::class)->only(['index', 'show'])->parameters(['users' => 'id']);
            Route::apiResource('departments', DepartmentController::class)->only(['index', 'show'])->parameters(['departments' => 'id']);
            Route::get('/notifications/broadcast-options', [NotificationController::class, 'broadcastOptions']);
            Route::post('/notifications/broadcast', [NotificationController::class, 'broadcast']);
        });
        Route::middleware('role:0')->group(function () {
            Route::apiResource('users', UserController::class)->only(['store', 'update', 'destroy'])->parameters(['users' => 'id']);
            Route::post('/users/{id}/reset-password', [UserController::class, 'resetPassword']);
            Route::apiResource('departments', DepartmentController::class)->only(['store', 'update', 'destroy'])->parameters(['departments' => 'id']);
        });

        // QMS Documents. The /archives namespace is reserved for future development.
        // ICT technical administration does not grant access to repository metadata or content.
        Route::middleware('role:1,2,3')->group(function () {
        Route::post('/documents/upload', [ArchiveController::class, 'upload']);
        Route::get('/documents', [ArchiveController::class, 'index']);
        Route::get('/documents/tree', [\App\Http\Controllers\Api\V1\QmsArchiveController::class, 'tree']);
        Route::get('/documents/audit-folders', [\App\Http\Controllers\Api\V1\QmsArchiveController::class, 'auditFolders']);
        Route::post('/documents/folders', [\App\Http\Controllers\Api\V1\QmsFolderController::class, 'store']);
        Route::get('/documents/folders/{id}', [\App\Http\Controllers\Api\V1\QmsFolderController::class, 'show']);
        Route::patch('/documents/folders/{id}/star', [\App\Http\Controllers\Api\V1\QmsFolderController::class, 'star']);
        Route::patch('/documents/folders/{id}', [\App\Http\Controllers\Api\V1\QmsFolderController::class, 'update']);
        Route::delete('/documents/folders/{id}', [\App\Http\Controllers\Api\V1\QmsFolderController::class, 'destroy']);
        Route::patch('/documents/folder-grants/{id}', [\App\Http\Controllers\Api\V1\QmsFolderController::class, 'grants']);
        Route::get('/documents/organization', [\App\Http\Controllers\Api\V1\QmsArchiveController::class, 'organization']);
        Route::patch('/documents/organization/{id}', [\App\Http\Controllers\Api\V1\QmsArchiveController::class, 'assign']);
        Route::patch('/documents/categories/{id}', [\App\Http\Controllers\Api\V1\QmsArchiveController::class, 'updateCategory']);
        Route::get('/documents/{id}', [\App\Http\Controllers\Api\V1\QmsArchiveController::class, 'show']);
        Route::patch('/documents/{id}', [\App\Http\Controllers\Api\V1\QmsArchiveController::class, 'updateDocument']);
        Route::delete('/documents/{id}', [\App\Http\Controllers\Api\V1\QmsArchiveController::class, 'deleteDocument']);
        Route::patch('/documents/{id}/star', [\App\Http\Controllers\Api\V1\QmsArchiveController::class, 'star']);
        Route::post('/documents/{id}/versions', [ArchiveController::class, 'version']);
        Route::post('/documents/{id}/editor', [\App\Http\Controllers\Api\V1\DocumentEditorController::class, 'start']);
        Route::get('/document-editor/{session}/status', [\App\Http\Controllers\Api\V1\DocumentEditorController::class, 'status']);
        Route::post('/document-editor/{session}/save', [\App\Http\Controllers\Api\V1\DocumentEditorController::class, 'save'])->middleware('throttle:30,1');
        Route::patch('/documents/{id}/permissions', [\App\Http\Controllers\Api\V1\QmsArchiveController::class, 'permissions']);
        Route::post('/documents/{id}/share', [\App\Http\Controllers\Api\V1\QmsArchiveController::class, 'share']);
        Route::delete('/documents/{id}/share/{auditId}', [\App\Http\Controllers\Api\V1\QmsArchiveController::class, 'revokeShare']);
        Route::get('/documents/{id}/download', [ArchiveController::class, 'download']);
        Route::get('/documents/{id}/preview', [ArchiveController::class, 'preview']);
        Route::get('/documents/{id}/verify-checksum', [ArchiveController::class, 'verifyChecksum']);
        });

        // Compliance checks & Assigned Audits
        Route::middleware('role:2')->group(function () {
            Route::get('/auditor/metrics', [\App\Http\Controllers\Web\AuditController::class, 'metrics']);
            Route::post('/auditor/audits/{id}/requests', [\App\Http\Controllers\Web\AuditeeController::class, 'createRequest']);
            Route::post('/auditor/audits/{id}/requests/{requestId}/review', [\App\Http\Controllers\Web\AuditeeController::class, 'review']);
            Route::get('/auditor/audits/{id}/items/{itemId}/auditee-evidence', [\App\Http\Controllers\Web\AuditController::class, 'itemEvidence']);
            Route::post('/auditor/audits/{id}/items/{itemId}/auditee-evidence/review', [\App\Http\Controllers\Web\AuditController::class, 'reviewAuditeeEvidence']);
            Route::post('/auditor/cars/{id}/plan-review', [ComplianceCheckController::class, 'reviewPlan']);
            Route::post('/auditor/cars/{id}/release', [\App\Http\Controllers\Web\AuditController::class, 'releaseCar']);
            Route::get('/auditor/audits', [\App\Http\Controllers\Web\AuditController::class, 'index']);
            Route::get('/auditor/audits/{id}', [\App\Http\Controllers\Web\AuditController::class, 'auditorWorkspace']);
            Route::post('/auditor/audits/{id}', [\App\Http\Controllers\Web\AuditController::class, 'update']);
            Route::get('/audits', [\App\Http\Controllers\Web\AuditController::class, 'index']);
        });
        Route::middleware('role:1,2,3')->group(function () {
        Route::get('/compliance-checks', [ComplianceCheckController::class, 'index']);
        Route::post('/compliance-checks', [ComplianceCheckController::class, 'store']);
        Route::get('/compliance-checks/{id}', [ComplianceCheckController::class, 'show']);
        Route::patch('/compliance-checks/{id}', [ComplianceCheckController::class, 'update']);
        Route::delete('/compliance-checks/{id}', [ComplianceCheckController::class, 'destroy']);
        Route::patch('/compliance-checks/{id}/status', [ComplianceCheckController::class, 'updateStatus']);
        Route::post('/compliance-checks/{id}/verification', [ComplianceCheckController::class, 'verify']);
        });

        // Notifications
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::get('/notifications/{id}/open', [NotificationController::class, 'open']);
        Route::get('/notifications/{id}', [NotificationController::class, 'show']);
        Route::patch('/notifications/{id}/read', [NotificationController::class, 'markRead']);
        Route::patch('/notifications/read-all', [NotificationController::class, 'markAllRead']);
        Route::patch('/notifications/clear-all', [NotificationController::class, 'clearAll']);

        // Super Admin only
        Route::middleware('role:0')->group(function () {
            Route::get('/settings', [\App\Http\Controllers\Api\V1\SettingsController::class, 'show'])->middleware('can:database.switch');
            Route::patch('/settings', [\App\Http\Controllers\Api\V1\SettingsController::class, 'update']);
            Route::post('/settings/backup', [\App\Http\Controllers\Api\V1\SettingsController::class, 'backup']);
            Route::post('/settings/rotate-key', [\App\Http\Controllers\Api\V1\SettingsController::class, 'rotate'])->middleware('throttle:5,1');
            Route::post('/settings/wipe', [\App\Http\Controllers\Api\V1\SettingsController::class, 'wipe'])->middleware('throttle:3,1');
            Route::get('/system/dashboard', [\App\Http\Controllers\Api\V1\SuperAdminDashboardController::class, 'summary']);
            Route::get('/system/dashboard/health', [\App\Http\Controllers\Api\V1\SuperAdminDashboardController::class, 'health']);
            Route::get('/dashboard/health', [\App\Http\Controllers\Api\V1\SuperAdminDashboardController::class, 'health']);
            Route::get('/logs', [AuditLogController::class, 'index']);
            Route::get('/logs/export', [AuditLogController::class, 'export']);
            Route::get('/logs/{id}', [AuditLogController::class, 'show']);
            Route::get('/system/database-stats', DatabaseStatsController::class);
            Route::get('/system/health', function () {
                try {
                    DB::connection('mongodb')->getMongoDB()->command(['ping' => 1]);

                    return response()->json(['database' => 'ok']);
                } catch (\Throwable $exception) {
                    report($exception);

                    return response()->json(['database' => 'unavailable'], 503);
                }
            });
            Route::post('/users/{id}/reactivate', [UserController::class, 'reactivate']);
            Route::post('/departments/{id}/reactivate', [DepartmentController::class, 'reactivate']);
        });

        Route::middleware('role:1')->group(function () {
            Route::get('/reports', [ReportController::class, 'generate']);
        });
    });
});

Route::prefix('v2')->group(function () {
    Route::get('/version', fn () => response()->json([
        'version' => config('app.version'),
        'api' => 'v2',
    ]));

    // Auth (public)
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware(['throttle:5,1', \App\Http\Middleware\SystemAccess::class]);
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword']);
    Route::post('/auth/password-reset-status', [AuthController::class, 'resetStatus'])->middleware('throttle:60,1');

    Route::middleware(['auth:sanctum,api', EnsureUserIsActive::class, \App\Http\Middleware\SystemAccess::class])->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::patch('/auth/profile', [\App\Http\Controllers\Web\ProfileController::class, 'updateProfile']);
        Route::get('/auth/avatar', [AuthController::class, 'avatar']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::patch('/auth/password', [AuthController::class, 'changePassword']);
        Route::post('/auth/avatar', [AuthController::class, 'uploadAvatar']);

        Route::middleware('role:0')->group(function () {
            Route::get('/system/dashboard', [\App\Http\Controllers\Api\V1\SuperAdminDashboardController::class, 'summary']);
            Route::get('/system/dashboard/health', [\App\Http\Controllers\Api\V1\SuperAdminDashboardController::class, 'health']);
            Route::get('/users/options', [UserController::class, 'options']);
            Route::get('/organizations/search', [\App\Http\Controllers\Api\V1\OrganizationController::class, 'search'])->middleware('throttle:60,1');
            Route::post('/organizations', [\App\Http\Controllers\Api\V1\OrganizationController::class, 'store']);
        });

        Route::middleware('role:0,1')->group(function () {
            Route::apiResource('users', UserController::class)->only(['index', 'show'])->parameters(['users' => 'id']);
            Route::get('/organizations', [\App\Http\Controllers\Api\V1\OrganizationController::class, 'index']);
        });
    });
});
