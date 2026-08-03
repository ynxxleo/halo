<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RequirePlanFeature
{
    public function handle(Request $request,Closure $next,string $feature){
        abort_unless($request->user()?->hasPlanFeature($feature),403,'Your current plan does not include this feature. Upgrade to continue.');
        return $next($request);
    }
}
