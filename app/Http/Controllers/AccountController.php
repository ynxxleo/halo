<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AccountController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'display_name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'alpha_dash', 'max:100', Rule::unique('profiles')->ignore($user->profile->id)],
            'bio' => ['nullable', 'string', 'max:1000'],
        ]);
        $user->update(['name' => $data['name'], 'email' => $data['email']]);
        $user->profile->update(collect($data)->only(['display_name', 'slug', 'bio'])->all());
        return back()->with('status', 'Account settings saved.');
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'min:8'],
        ]);
        $request->user()->update(['password' => Hash::make($data['password'])]);
        $request->session()->regenerate();
        return back()->with('status', 'Password updated.');
    }

    public function unpublish(Request $request): RedirectResponse
    {
        $request->user()->profile()->update(['is_published' => false, 'published_at' => null]);
        return back()->with('status', 'Your MyGee is now unpublished.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);
        $user = $request->user();
        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($user) {
                $locked = $user->newQuery()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                app(\App\Services\RecurringPlanBilling::class)->cancelForAccountDeletion($locked);
                $locked->delete();
            });
        }
        catch (\Illuminate\Validation\ValidationException $error) { throw $error; }
        catch (\Throwable $error) { report($error); return back()->withErrors(['billing'=>'We could not stop automatic billing with Paystack, so your account is still open. Please try again or contact support.']); }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('home')->with('status', 'Account deleted.');
    }
}
