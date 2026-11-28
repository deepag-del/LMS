<?php

namespace App\Http\Controllers;

use App\Support\Dashboard;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        return view('dashboard', ['data' => Dashboard::for($request->user())]);
    }
}
