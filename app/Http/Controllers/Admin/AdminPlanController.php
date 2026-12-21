<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Plan;
use App\Services\RecurringPlanBilling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminPlanController extends Controller
{
    public function index(): View
    {
        return view('pages.admin-plans', ['plans' => Plan::withCount(['users', 'subscriptions'])->orderBy('sort_order')->get(), 'featureCatalog' => Plan::FEATURE_CATALOG]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($request, $data) {
            $plan = Plan::create($data);
            $this->audit($request, 'plan.created', $plan, [], $plan->toArray());
        });
        return back()->with('status', 'Plan created.');
    }

    public function update(Request $request, Plan $plan): RedirectResponse
    {
        $data = $this->validated($request, $plan);
        DB::transaction(function () use ($request, $plan, $data) {
            // Lock the complete plan set so simultaneous edits cannot remove the free option.
            $plans = Plan::orderBy('id')->lockForUpdate()->get();
            $plan = $plans->firstWhere('id', $plan->id);
            if ($plan->is_active && !$data['is_active']) app(RecurringPlanBilling::class)->assertCanDeactivatePlan($plan);
            if ($plan->is_active && $plan->price === 0 && (! $data['is_active'] || $data['price'] > 0) && ! $plans->contains(fn ($candidate) => $candidate->id !== $plan->id && $candidate->is_active && $candidate->price === 0)) {
                throw ValidationException::withMessages(['plan' => 'Keep at least one active free link-in-bio plan. Create or activate another free plan before changing this one.']);
            }
            $old = $plan->toArray();
            $plan->update($data);
            $this->audit($request, 'plan.updated', $plan, $old, $plan->fresh()->toArray());
        });
        return back()->with('status', 'Plan updated.');
    }

    public function destroy(Request $request, Plan $plan): RedirectResponse
    {
        return DB::transaction(function () use ($request, $plan) {
            $plans = Plan::orderBy('id')->lockForUpdate()->get();
            $plan = $plans->firstWhere('id', $plan->id);
            if ($plan->is_active && $plan->price === 0 && ! $plans->contains(fn ($candidate) => $candidate->id !== $plan->id && $candidate->is_active && $candidate->price === 0)) {
                return back()->withErrors(['plan' => 'The last active free link-in-bio plan cannot be deleted.']);
            }
            if ($plan->users()->exists() || $plan->subscriptions()->exists()) {
                return back()->withErrors(['plan' => 'This plan has account history. Deactivate it instead of deleting it.']);
            }
            $old = $plan->toArray();
            $this->audit($request, 'plan.deleted', $plan, $old, []);
            $plan->delete();
            return back()->with('status', 'Plan deleted.');
        });
    }

    private function validated(Request $request, ?Plan $plan = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'slug' => ['nullable', 'alpha_dash', 'max:80', Rule::unique('plans', 'slug')->ignore($plan?->id)],
            'description' => ['nullable', 'string', 'max:1000'], 'price' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'annual_price' => ['nullable', 'integer', 'min:0', 'max:12000000000'],
            'billing_interval' => ['required', 'in:month,year,forever'], 'features' => ['nullable', 'array'],
            'features.*' => ['string', Rule::in(array_keys(Plan::FEATURE_CATALOG))],
            'is_active' => ['required', 'boolean'], 'is_featured' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:1000'],
        ]);
        $limitRules = ['limits' => 'nullable|array'];
        foreach (['responses', 'tokens', 'voice', 'images', 'orders', 'connections'] as $kind) {
            $limitRules['limits.whatsapp_'.$kind] = 'nullable|integer|min:0|max:1000000000';
        }
        $limits = $request->validate($limitRules)['limits'] ?? [];
        $allowed = array_map(fn ($kind) => 'whatsapp_'.$kind, ['responses', 'tokens', 'voice', 'images', 'orders', 'connections']);
        $data['limits'] = array_merge($plan?->limits ?? [], array_filter(\Illuminate\Support\Arr::only($limits, $allowed), fn ($value) => $value !== null));
        $data['slug'] = Str::slug(($data['slug'] ?? null) ?: $data['name']);
        // Validate the generated value too: a blank slug must not bypass uniqueness.
        validator(['slug' => $data['slug']], ['slug' => ['required', 'alpha_dash', 'max:80', Rule::unique('plans', 'slug')->ignore($plan?->id)]])->validate();
        $selected = $data['features'] ?? [];
        if ((int) $data['price'] === 0) {
            $selected = ['link_pages'];
            $data['billing_interval'] = 'forever';
            $data['limits'] = [];
            $data['annual_price'] = 0;
        } elseif ($data['billing_interval'] === 'month') {
            if (isset($data['annual_price']) && (int) $data['annual_price'] <= 0) {
                throw ValidationException::withMessages(['annual_price' => 'Enter a positive annual total for a paid monthly plan.']);
            }
            $data['annual_price'] = $data['annual_price'] ?? ($plan?->billing_interval === 'month' && $plan->annual_price > 0 ? $plan->annual_price : (int) $data['price'] * 12);
        } else {
            // Legacy yearly plans keep price as their annual total; forever is one-time.
            $data['annual_price'] = null;
        }
        $data['features'] = collect(Plan::FEATURE_CATALOG)->mapWithKeys(fn ($label, $key) => [$key => in_array($key, $selected, true)])->all();
        return $data;
    }

    private function audit(Request $request, string $action, Plan $plan, array $old, array $new): void
    {
        AuditLog::create(['user_id' => $request->user()->id, 'action' => $action, 'auditable_type' => Plan::class, 'auditable_id' => $plan->id, 'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(), 'old_values' => $old, 'new_values' => $new, 'created_at' => now()]);
    }
}
