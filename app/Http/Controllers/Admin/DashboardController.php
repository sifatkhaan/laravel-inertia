<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Dashboard;
use Illuminate\Http\Request;

/** The admin home: headline numbers, the sales chart and what is waiting, limited to what this person may see. */
class DashboardController extends Controller
{
    public function index(Request $request, Dashboard $dashboard)
    {
        return inertia('Admin/Dashboard', $dashboard->admin($request->user(), Dashboard::period($request->query('period'))));
    }
}
