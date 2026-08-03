<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View {
        $user=request()->user()->load(['profile.links','products','cards']);
        $clicks=(int)$user->profile->links->sum('click_count')+(int)$user->profile->bio_click_count;
        return view('pages.dashboard', [
            'user'=>$user,
            'views'=>(int)$user->profile->view_count,
            'clicks'=>$clicks,
            'clickRate'=>$user->profile->view_count > 0 ? round(($clicks/$user->profile->view_count)*100,1) : 0,
            'subscriberCount'=>$user->subscribers()->count(),
            'recentOrders'=>$user->sales()->with('items')->latest()->limit(5)->get(),
        ]);
    }
}
