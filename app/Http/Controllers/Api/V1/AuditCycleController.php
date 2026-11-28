<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AuditCycleCatalog;
use Illuminate\Http\Request;

class AuditCycleController extends Controller
{
    public function index(Request $request, AuditCycleCatalog $cycles)
    {
        return response()->json($cycles->catalog($request->user()))->header('Cache-Control', 'private, no-store');
    }

    public function active(Request $request, AuditCycleCatalog $cycles)
    {
        $available = $cycles->available($request->user());
        $active = $available->firstWhere('status', 'active') ?? $available->first();

        return response()->json([
            'data' => $active ? $cycles->describe($active) : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, string $id, AuditCycleCatalog $cycles)
    {
        abort_unless(preg_match('/^[a-f0-9]{24}$/i', $id), 404);
        $cycle = $cycles->available($request->user())
            ->first(fn ($item) => (string) $item->getKey() === strtolower($id));
        abort_unless($cycle, 403, 'This audit cycle is unavailable for your account.');

        return response()->json(['data' => $cycles->describe($cycle)])->header('Cache-Control', 'private, no-store');
    }
}
