<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Dashboard\GetDashboardMetricsAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, GetDashboardMetricsAction $getDashboardMetrics): Response
    {
        return Inertia::render('dashboard', $getDashboardMetrics->handle()->toArray());
    }
}
