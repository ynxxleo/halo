<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingService;
use App\Services\BookingServiceManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BookingController extends Controller
{
    public function index(Request $request): View
    {
        $ownerId = $request->user()->id;
        return view('bookings.index', [
            'services' => BookingService::where('user_id', $ownerId)->latest()->get(),
            'bookings' => Booking::where('user_id', $ownerId)->with('service')->orderByDesc('starts_at')->paginate(20),
            'pendingCount' => Booking::where('user_id', $ownerId)->where('status', 'pending')->count(),
            'upcomingCount' => Booking::where('user_id', $ownerId)->whereIn('status', ['pending', 'confirmed'])->where('starts_at', '>=', now('UTC')->format('Y-m-d H:i:s'))->count(),
            'profile' => $request->user()->profile,
        ]);
    }

    public function store(Request $request, BookingServiceManager $manager): RedirectResponse
    {
        $manager->create($request->user(), $request->validate(BookingServiceManager::rules()));
        return back()->with('status', 'Booking service created. Publish your MyGee page to accept requests.');
    }

    public function update(Request $request, BookingService $service): RedirectResponse
    {
        abort_unless($service->user_id === $request->user()->id, 403);
        $data = $request->validate(BookingServiceManager::rules());
        BookingServiceManager::validateSchedule($data);
        $data['weekdays'] = array_values(array_map('intval', $data['weekdays']));
        $service->update($data);
        return back()->with('status', 'Booking service updated. Existing requests keep their original time.');
    }

    public function updateStatus(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($booking->user_id === $request->user()->id, 403);
        $data = $request->validate(['status' => ['required', 'in:confirmed,cancelled,completed']]);
        DB::transaction(function () use ($booking, $data) {
            $current = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $allowed = [
                'pending' => ['confirmed', 'cancelled'],
                'confirmed' => ['cancelled', 'completed'],
                'cancelled' => [], 'completed' => [],
            ];
            abort_unless(in_array($data['status'], $allowed[$current->status] ?? [], true), 422, 'This booking status cannot be changed.');
            if ($data['status'] === 'completed') abort_unless($current->ends_at->isPast(), 422, 'Complete the booking after its scheduled end time.');
            $current->update(['status' => $data['status']]);
            if ($data['status'] === 'cancelled') DB::table('booking_slot_reservations')->where('booking_id', $current->id)->delete();
        });
        return back()->with('status', 'Booking '.$data['status'].'. Contact your guest directly to share any updates.');
    }
}
