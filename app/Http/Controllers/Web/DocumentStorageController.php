<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\DocumentStorageDiagnostics;
use App\Services\SystemSettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class DocumentStorageController extends Controller
{
    public function __construct(private DocumentStorageDiagnostics $diagnostics) {}

    public function index(SystemSettingsService $settings): View
    {
        try {
            $state = $settings->read();
        } catch (Throwable $exception) {
            report($exception);
            $state = null;
        }

        return view('super-admin.archives', [
            'storage' => $this->diagnostics->availability(),
            'checkedAt' => $this->timestamp(now()->toIso8601String()),
            'integrity' => session('document_storage.integrity'),
            'backupAt' => $this->timestamp($state['lastBackup']['completedAt'] ?? null),
            'restoreAt' => $this->timestamp($state['lastRestoreDrillAt'] ?? null),
            'backupStatus' => $state === null ? 'Records unavailable' : 'Not recorded',
        ]);
    }

    public function status(): View
    {
        return view('super-admin.storage-status', [
            'storage' => $this->diagnostics->availability(),
            'capacity' => $this->diagnostics->capacity(),
            'checkedAt' => $this->timestamp(now()->toIso8601String()),
        ]);
    }

    public function integrity(): View
    {
        return view('super-admin.storage-integrity', ['integrity' => session('document_storage.integrity')]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $request->session()->put('document_storage.integrity', [
            'status' => $this->diagnostics->checkIntegrity(),
            'checkedAt' => $this->timestamp(now()->toIso8601String()),
        ]);

        return redirect()->route('super-admin.documents.integrity');
    }

    private function timestamp(?string $value): ?string
    {
        return $value ? CarbonImmutable::parse($value)->setTimezone(config('system.timezone'))->format('M j, Y H:i:s T') : null;
    }
}
