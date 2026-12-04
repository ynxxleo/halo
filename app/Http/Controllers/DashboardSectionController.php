<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DashboardSectionController extends Controller
{
    public function links(Request $request): View
    {
        $profile = $request->user()->profile()->with('links')->firstOrFail();
        return view('pages.links', compact('profile'));
    }

    public function analytics(Request $request): View
    {
        $profile = $request->user()->profile()->with('links')->firstOrFail();
        $clicks = (int) $profile->links->sum('click_count') + (int) $profile->bio_click_count;
        return view('pages.analytics', [
            'profile' => $profile,
            'clicks' => $clicks,
            'clickRate' => $profile->view_count > 0 ? round(($clicks / $profile->view_count) * 100, 1) : 0,
            'subscribers' => $request->user()->subscribers()->count(),
            'cardsTaps' => (int) $request->user()->cards()->sum('tap_count'),
        ]);
    }

    public function appearance(Request $request): View
    {
        return view('pages.appearance', ['profile' => $request->user()->profile()->with('links')->firstOrFail()]);
    }

    public function audience(Request $request): View
    {
        $query = $request->user()->subscribers()->latest('subscribed_at');
        if ($search = trim((string) $request->query('search'))) {
            $query->where(fn ($q) => $q->where('email', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"));
        }
        return view('pages.audience', ['subscribers' => $query->paginate(25)->withQueryString(), 'search' => $search ?? '']);
    }

    public function commerce(Request $request): View
    {
        $user = $request->user();
        $products = $user->products()->latest()->get();
        $orders = $user->sales()->with('items')->latest()->paginate(20);
        return view('pages.commerce', [
            'products' => $products,
            'orders' => $orders,
            'grossSales' => (int) $user->sales()->where('payment_status', 'paid')->sum('total'),
            'orderCount' => $user->sales()->count(),
        ]);
    }

    public function collections(Request $request): View
    {
        return view('pages.collections',['collections'=>$request->user()->productCollections()->with('products')->orderBy('sort_order')->latest()->get(),'products'=>$request->user()->products()->orderBy('name')->get()]);
    }

    public function card(Request $request): View
    {
        return view('pages.card', [
            'cards' => $request->user()->cards()->with('profile.links')->latest()->get(),
            'profile' => $request->user()->profile()->with('links')->firstOrFail(),
        ]);
    }

    public function settings(Request $request): View
    {
        return view('pages.settings', ['user' => $request->user()->load(['profile','planRecord','planSubscriptions' => fn ($query) => $query->latest()])]);
    }

    public function exportAudience(Request $request): StreamedResponse
    {
        return response()->streamDownload(function () use ($request) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Name', 'Email', 'Source', 'Status', 'Subscribed at']);
            $request->user()->subscribers()->orderBy('id')->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $row) fputcsv($out, [$row->name, $row->email, $row->source, $row->status, $row->subscribed_at?->toIso8601String()]);
            });
            fclose($out);
        }, 'mygee-audience.csv', ['Content-Type' => 'text/csv']);
    }
}
