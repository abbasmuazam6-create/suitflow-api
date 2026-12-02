<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Services\PlatformOverview;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(PlatformOverview $overview): View
    {
        return view('platform.dashboard', [
            'figures' => $overview->figures(),
            'withoutAdmin' => $overview->businessesWithoutActiveAdmin(),
            'newest' => $overview->newestBusinesses(),
        ]);
    }
}
