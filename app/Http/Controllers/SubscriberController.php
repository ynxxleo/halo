<?php

namespace App\Http\Controllers;

use App\Models\Subscriber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SubscriberController extends Controller
{
    public function update(Request $request, Subscriber $subscriber): RedirectResponse
    {
        abort_unless($subscriber->user_id === $request->user()->id, 403);
        $subscriber->update($request->validate(['status' => ['required', 'in:subscribed,unsubscribed,customer']]));
        return back()->with('status', 'Subscriber updated.');
    }

    public function destroy(Request $request, Subscriber $subscriber): RedirectResponse
    {
        abort_unless($subscriber->user_id === $request->user()->id, 403);
        $subscriber->delete();
        return back()->with('status', 'Subscriber removed.');
    }
}
