<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\{SuperAdminDashboard, SuperAdminDashboardHealth};
use Illuminate\Http\Request;

class SuperAdminDashboardController extends Controller
{
    public function summary(Request $request, SuperAdminDashboard $dashboard)
    {
        return response()->json(['data' => $dashboard->summary($request->user())])->header('Cache-Control', 'no-store');
    }

    public function health(Request $request, SuperAdminDashboardHealth $health)
    {
        abort_unless((int) $request->user()->roleId === 0 && $request->user()->isActive, 403);
        return response()->json(['data' => $health->measure()])->header('Cache-Control', 'no-store');
    }
}
