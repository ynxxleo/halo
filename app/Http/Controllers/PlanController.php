<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Services\PaystackService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PlanController extends Controller
{
    public function index(): View
    {
        return view('pages.pricing', ['plans' => Plan::where('is_active', true)->orderBy('sort_order')->orderBy('price')->get()]);
    }

    public function upgrade(Request $request, Plan $plan, PaystackService $paystack): RedirectResponse
    {
        abort_unless($plan->is_active, 404);
        $request->validate(['onboarding' => ['nullable', 'boolean']]);
        $user = $request->user();
        $onboarding = $request->boolean('onboarding') && $user->onboarding_completed_at === null;

        if ($onboarding && !$plan->hasFeature('link_pages')) {
            return back()->withErrors(['plan' => 'Choose a plan with link-in-bio publishing to set up your page.']);
        }

        if ($user->plan_id === $plan->id) {
            if ($onboarding) {
                // A preassigned paid plan still needs an active, verified subscription.
                if ($plan->price > 0 && ! $user->planSubscriptions()->where('plan_id', $plan->id)->where('status', 'active')->where('metadata->payment_driver', 'paystack')->whereNotNull('metadata->paystack_id')->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))->exists()) {
                    return $this->checkout($request, $plan, $paystack, true);
                }
                $user->forceFill(['plan_selected_at' => now()])->save();
                return redirect()->route('onboarding');
            }
            return back()->with('status', 'You are already on the '.$plan->name.' plan.');
        }

        if ($plan->price > 0) {
            return $this->checkout($request, $plan, $paystack, $onboarding);
        }

        DB::transaction(function () use ($user, $plan, $onboarding) {
            $user->planSubscriptions()->where('status', 'active')->update(['status' => 'cancelled', 'cancelled_at' => now(), 'ends_at' => now()]);
            $user->planSubscriptions()->create([
                'plan_id' => $plan->id, 'status' => 'active', 'amount' => 0, 'currency' => 'NGN',
                'payment_reference' => 'FREE-'.str()->upper(str()->random(12)), 'starts_at' => now(), 'ends_at' => null,
                'metadata' => ['payment_driver' => 'free', 'onboarding' => $onboarding],
            ]);
            $attributes = ['plan_id' => $plan->id, 'plan' => $plan->slug];
            if ($onboarding) $attributes['plan_selected_at'] = now();
            $user->forceFill($attributes)->save();
            $user->unsetRelation('planRecord');
        });

        return redirect()->route($onboarding ? 'onboarding' : 'settings')->with('status', 'Your account is now on the '.$plan->name.' plan.');
    }

    private function checkout(Request $request, Plan $plan, PaystackService $paystack, bool $onboarding): RedirectResponse
    {
        // An unconfigured/manual gateway must never grant paid access.
        if (config('services.payments.driver') !== 'paystack' || blank(config('services.paystack.secret_key'))) {
            return back()->withErrors(['payment' => 'Paid checkout is not available right now. You can continue with the free link-in-bio plan and upgrade later.']);
        }
        $user = $request->user();
        [$subscription, $created] = DB::transaction(function () use ($user, $plan, $onboarding) {
            // Serialize this account's checkout creation so double clicks share one payment.
            $user->newQuery()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $pending = $user->planSubscriptions()->where('plan_id', $plan->id)->where('status', 'pending')
                ->where('amount', $plan->price)->where('created_at', '>=', now()->subMinutes(15))
                ->where('metadata->payment_driver', 'paystack')->where('metadata->billing_interval', $plan->billing_interval)
                ->where('metadata->onboarding', $onboarding)->latest('id')->first();
            if ($pending) return [$pending, false];
            return [$user->planSubscriptions()->create([
                'plan_id' => $plan->id, 'status' => 'pending', 'amount' => $plan->price, 'currency' => 'NGN',
                'payment_reference' => 'halo-plan-'.str()->lower(str()->random(24)), 'starts_at' => now(),
                'metadata' => ['payment_driver' => 'paystack', 'onboarding' => $onboarding, 'billing_interval' => $plan->billing_interval],
            ]), true];
        });
        if (! $created) {
            $url = data_get($subscription->metadata, 'authorization_url');
            return filled($url) ? redirect()->away($url) : back()->withErrors(['payment' => 'Your checkout is being prepared. Please try again shortly.']);
        }
        try {
            $payment = $paystack->initialize($user->email, $plan->price, $subscription->payment_reference, route('paystack.callback'), [
                'type' => 'plan', 'subscription_id' => $subscription->id, 'user_id' => $user->id, 'onboarding' => $onboarding,
            ]);
            $subscription->update(['metadata' => array_merge($subscription->metadata ?? [], ['authorization_url' => $payment['authorization_url']])]);
            return redirect()->away($payment['authorization_url']);
        } catch (\Throwable $exception) {
            $subscription->update(['status' => 'failed']);
            report($exception);
            return back()->withErrors(['payment' => 'Paystack checkout could not be started. Please try again.']);
        }
    }
}
