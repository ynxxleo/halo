<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Services\PaystackService;
use App\Services\RecurringPlanBilling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
        $request->validate(['onboarding' => ['nullable', 'boolean'], 'billing_interval' => ['nullable', Rule::in(['month', 'year', 'forever'])]]);
        $user = $request->user();
        $onboarding = $user->onboarding_completed_at === null;
        $interval = $request->input('billing_interval') ?: $plan->defaultBillingInterval();
        if (!$plan->supportsBillingInterval($interval)) {
            throw ValidationException::withMessages(['billing_interval' => 'Choose a billing interval available for this plan.']);
        }
        if ($onboarding) return $this->selectOnboardingPlan($request, $plan, $interval);
        // Older forms omitted an interval and retain their one-time payment contract.
        // Automatic renewal requires an explicit interval and fresh consent.
        $recurring = $plan->price > 0 && $request->filled('billing_interval') && in_array($interval, ['month', 'year'], true);
        if ($recurring) $request->validate(['recurring_consent' => ['required', 'accepted']]);

        if ($onboarding && !$plan->hasFeature('link_pages')) {
            return back()->withErrors(['plan' => 'Choose a plan with link-in-bio publishing to set up your page.']);
        }

        if ($user->plan_id === $plan->id) {
            $active = $user->planSubscriptions()->where('plan_id', $plan->id)->where('status', 'active')
                ->where('starts_at', '<=', now())->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))->latest('id')->first();
            $changedTerms = $request->filled('billing_interval') && $active &&
                (data_get($active->metadata, 'billing_interval', $plan->billing_interval) !== $interval || (bool) data_get($active->metadata, 'recurring', false) !== $recurring);
            if ($plan->price > 0 && (!$active || $changedTerms)) {
                return $this->checkout($request, $plan, $paystack, $onboarding, $interval, $recurring);
            }
            if ($onboarding) {
                // A preassigned paid plan still needs an active, verified subscription.
                if ($plan->price > 0 && ! $user->planSubscriptions()->where('plan_id', $plan->id)->where('status', 'active')->where('metadata->payment_driver', 'paystack')->whereNotNull('metadata->paystack_id')->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))->exists()) {
                    return $this->checkout($request, $plan, $paystack, true, $interval, $recurring);
                }
                $user->forceFill(['plan_selected_at' => now()])->save();
                return redirect()->route('onboarding');
            }
            return back()->with('status', 'You are already on the '.$plan->name.' plan.');
        }

        if ($plan->price > 0) {
            return $this->checkout($request, $plan, $paystack, $onboarding, $interval, $recurring);
        }

        DB::transaction(function () use ($user, $plan, $onboarding) {
            abort_unless(Plan::whereKey($plan->id)->lockForUpdate()->firstOrFail()->is_active, 404);
            $user->newQuery()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            app(RecurringPlanBilling::class)->assertCanChange($user);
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

    private function selectOnboardingPlan(Request $request, Plan $plan, string $interval): RedirectResponse
    {
        DB::transaction(function () use ($request, $plan, $interval) {
            $plan = Plan::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            abort_unless($plan->is_active, 404);
            if (!$plan->hasFeature('link_pages') || !$plan->supportsBillingInterval($interval)) {
                throw ValidationException::withMessages(['plan' => 'Choose an available plan with link-in-bio publishing.']);
            }
            $user = $request->user()->newQuery()->whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $changed = $user->onboardingSelectedPlan()?->id !== $plan->id || $user->onboardingBillingInterval() !== $interval;
            if ($changed) app(RecurringPlanBilling::class)->assertCanChange($user);
            $attributes = ['onboarding_plan_id' => $plan->id, 'onboarding_billing_interval' => $interval, 'plan_selected_at' => now()];
            if (!$plan->hasFeature('commerce') && $user->onboarding_business_mode === 'store') $attributes['onboarding_business_mode'] = 'skip';
            if (!$plan->hasFeature('bookings') && $user->onboarding_business_mode === 'bookings') $attributes['onboarding_business_mode'] = 'skip';
            $user->forceFill($attributes)->save();
            if (!$plan->hasFeature('premium_templates')) $user->profile()->update(['theme' => 'editorial-aura']);
            if ($user->onboardingNeedsPayment()) $user->profile()->update(['is_published' => false, 'published_at' => null]);
        });
        $request->user()->refresh();
        return redirect()->route('onboarding')->with('status', 'Your plan choice is saved. Set up your page first; payment comes at the end.');
    }

    public function checkoutOnboarding(Request $request, PaystackService $paystack): RedirectResponse
    {
        $user = $request->user();
        if ($user->onboarding_completed_at) return redirect()->route('dashboard');
        if ($user->onboardingNextRoute() !== 'review') return redirect()->route($user->onboardingNextRoute());
        $plan = $user->onboardingSelectedPlan();
        $interval = $user->onboardingBillingInterval();
        if (!$plan || !$plan->is_active || !$plan->hasFeature('link_pages') || !$plan->supportsBillingInterval($interval)) {
            return redirect()->route('onboarding.plans')->withErrors(['plan' => 'Your plan changed. Choose an available plan before continuing.']);
        }
        if (!$user->onboardingNeedsPayment()) return redirect()->route('review');
        $pending = $user->onboardingPendingCheckout();
        $amount = $pending?->amount ?? $plan->priceForInterval($interval);
        $recurring = $pending ? (bool) data_get($pending->metadata, 'recurring') : in_array($interval, ['month','year'], true);
        $data = $request->validate(['selected_plan_id'=>['required','integer'], 'billing_interval'=>['required',Rule::in(['month','year','forever'])], 'checkout_amount'=>['required','integer','min:1']]);
        if ((int) $data['selected_plan_id'] !== $plan->id || $data['billing_interval'] !== $interval || (int) $data['checkout_amount'] !== $amount) {
            throw ValidationException::withMessages(['payment' => 'Your plan or price changed. Review the current total and confirm it again.']);
        }
        if ($recurring) $request->validate(['recurring_consent'=>['required','accepted']]);
        if ($pending && filled(data_get($pending->metadata,'authorization_url'))) return redirect()->away(data_get($pending->metadata,'authorization_url'));
        return $this->checkout($request, $plan, $paystack, true, $interval, $recurring);
    }

    private function checkout(Request $request, Plan $plan, PaystackService $paystack, bool $onboarding, string $interval, bool $recurring): RedirectResponse
    {
        // An unconfigured/manual gateway must never grant paid access.
        if (config('services.payments.driver') !== 'paystack' || blank(config('services.paystack.secret_key'))) {
            return back()->withErrors(['payment' => 'Paid checkout is not available right now. You can continue with the free link-in-bio plan and upgrade later.']);
        }
        $user = $request->user();
        $amount = $plan->priceForInterval($interval);
        [$subscription, $created] = DB::transaction(function () use ($user, $plan, $onboarding, $interval, $recurring, $amount) {
            $lockedPlan = Plan::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedPlan->is_active, 404);
            // Serialize this account's checkout creation so double clicks share one payment.
            $lockedUser = $user->newQuery()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($onboarding && ($lockedPlan->priceForInterval($interval) !== $amount || $lockedUser->onboardingSelectedPlan()?->id !== $plan->id || $lockedUser->onboardingBillingInterval() !== $interval || $lockedUser->onboardingNextRoute() !== 'review')) {
                throw ValidationException::withMessages(['payment'=>'Your setup or price changed. Review your saved page before paying.']);
            }
            $pending = $user->planSubscriptions()->where('plan_id', $plan->id)->where('status', 'pending')
                ->where('amount', $amount)->where('created_at', '>=', now()->subMinutes(15))
                ->where('metadata->payment_driver', 'paystack')->where('metadata->billing_interval', $interval)
                ->where(function ($query) use ($recurring) {
                    if ($recurring) $query->where('metadata->recurring', true);
                    else $query->whereNull('metadata->recurring')->orWhere('metadata->recurring', false);
                })
                ->where('metadata->onboarding', $onboarding)->latest('id')->first();
            app(RecurringPlanBilling::class)->assertCanChange($user, $pending?->id);
            if ($pending) return [$pending, false];
            return [$user->planSubscriptions()->create([
                'plan_id' => $plan->id, 'status' => 'pending', 'amount' => $amount, 'currency' => 'NGN',
                'payment_reference' => 'halo-plan-'.str()->lower(str()->random(24)), 'starts_at' => now(),
                'metadata' => ['payment_driver' => 'paystack', 'onboarding' => $onboarding, 'billing_interval' => $interval, 'recurring' => $recurring],
            ]), true];
        });
        if (! $created) {
            $url = data_get($subscription->metadata, 'authorization_url');
            return filled($url) ? redirect()->away($url) : back()->withErrors(['payment' => 'Your checkout is being prepared. Please try again shortly.']);
        }
        try {
            $payment = $recurring
                ? app(RecurringPlanBilling::class)->initialize($user, $plan, $subscription, $interval)
                : $paystack->initialize($user->email, $subscription->amount, $subscription->payment_reference, route('paystack.callback'), [
                    'type' => 'plan', 'subscription_id' => $subscription->id, 'user_id' => $user->id,
                    'onboarding' => $onboarding, 'billing_interval' => $interval, 'recurring' => false,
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
