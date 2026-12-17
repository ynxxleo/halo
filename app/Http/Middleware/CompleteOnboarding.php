<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CompleteOnboarding
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && !$user->isAdmin() && !$user->onboarding_completed_at && $request->routeIs(
            'dashboard', 'links*', 'analytics', 'appearance', 'profile.update', 'audience*', 'subscribers.*',
            'commerce', 'collections*', 'storefront.*', 'withdrawals*', 'products.*', 'card.manage', 'cards.update',
            'settings', 'account.*', 'halo-ai*', 'sales.*', 'bookings.*', 'booking-services.*', 'published'
        )) {
            $destination = route($user->onboardingNextRoute());
            if ($request->expectsJson()) return response()->json(['message' => 'Finish setting up your MyGee first.', 'redirect' => $destination], 409);
            return redirect()->to($destination);
        }
        return $next($request);
    }
}
