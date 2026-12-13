<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\PushInstallations;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PushInstallationController
{
    public function store(Request $request, PushInstallations $installations): Response
    {
        abort_unless($request->bearerToken(), 401);
        $validated = $request->validate([
            'fid' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{22}$/D'],
        ]);

        $installations->register($validated['fid'], (string) $request->user()->getKey(), $request->bearerToken());

        return response()->noContent();
    }

    public function destroy(Request $request, PushInstallations $installations): Response
    {
        abort_unless($request->bearerToken(), 401);
        $installations->forgetSession((string) $request->user()->getKey(), $request->bearerToken());

        return response()->noContent();
    }
}
