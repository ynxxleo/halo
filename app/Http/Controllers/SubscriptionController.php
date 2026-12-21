<?php

namespace App\Http\Controllers;

use App\Models\RecurringSubscription;
use App\Services\RecurringPlanBilling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        return view('pages.billing', [
            'user' => $user,
            'subscriptions' => RecurringSubscription::where('user_id', $user->id)->with(['plan','planSubscription'])->latest('id')->get(),
            'latestSubscription' => $user->planSubscriptions()->latest('id')->first(),
            'billingReviews' => \Illuminate\Support\Facades\DB::table('recurring_billing_receipts')
                ->whereIn('recurring_subscription_id', RecurringSubscription::where('user_id', $user->id)->select('id'))
                ->where('provider_status', 'needs_review')->pluck('recurring_subscription_id')->map(fn ($id) => (int) $id)->all(),
        ]);
    }

    public function cancel(Request $request, RecurringSubscription $subscription, RecurringPlanBilling $billing): RedirectResponse
    {
        abort_unless($subscription->user_id === $request->user()->id, 403);
        try {
            $billing->cancel($request->user(), $subscription);
            return back()->with('status', 'Automatic renewal is off. Your paid access continues until the end of the paid period.');
        } catch (ValidationException $error) { throw $error; }
        catch (\Throwable $error) {
            report($error);
            return back()->withErrors(['billing' => 'We could not confirm cancellation with Paystack. Renewal has not been marked as cancelled. Please try again or contact support.']);
        }
    }

    public function manage(Request $request, RecurringSubscription $subscription, RecurringPlanBilling $billing): RedirectResponse
    {
        abort_unless($subscription->user_id === $request->user()->id, 403);
        try {
            $url = $billing->managementLink($request->user(), $subscription);
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            if (parse_url($url, PHP_URL_SCHEME) !== 'https' || ($host !== 'paystack.com' && !str_ends_with($host, '.paystack.com'))) throw new \RuntimeException('Invalid Paystack management link.');
            return redirect()->away($url);
        } catch (ValidationException $error) { throw $error; }
        catch (\Throwable $error) {
            report($error);
            return back()->withErrors(['billing' => 'Paystack subscription management is temporarily unavailable. Please try again shortly.']);
        }
    }
}
