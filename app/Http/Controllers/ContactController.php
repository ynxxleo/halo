<?php

namespace App\Http\Controllers;

use App\Models\SupportTicket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ContactController extends Controller
{
    public function create(): View
    {
        return view('pages.contact');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'category' => ['required', 'in:general,sales,contactless,billing,technical,partnership'],
            'subject' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string', 'min:20', 'max:5000'],
        ]);
        $ticket = SupportTicket::create($data + [
            'user_id' => $request->user()?->id,
            'priority' => $request->user()?->hasPlanFeature('priority_support') ? 'high' : 'normal',
            'status' => 'open',
        ]);
        return back()->with('status', "Thanks — your request {$ticket->number} has been received.");
    }
}
