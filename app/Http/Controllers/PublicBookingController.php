<?php

namespace App\Http\Controllers;

use App\Models\BookingService;
use App\Models\Profile;
use App\Services\BookingAvailability;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicBookingController extends Controller
{
    private function ensurePublic(Profile $profile, ?BookingService $service = null): void
    {
        $owner = $profile->user;
        abort_unless($profile->is_published && $owner && $owner->is_active && $owner->hasPlanFeature('bookings'), 404);
        if ($service) abort_unless($service->user_id === $owner->id && $service->is_active, 404);
    }

    public function index(Profile $profile): View
    {
        $this->ensurePublic($profile);
        return view('bookings.public-index', [
            'profile' => $profile,
            'services' => BookingService::where('user_id', $profile->user_id)->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function show(Request $request, Profile $profile, BookingService $service, BookingAvailability $availability): View
    {
        $this->ensurePublic($profile, $service);
        $today = now($service->timezone)->toDateString();
        $data = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $date = $data['date'] ?? $today;
        return view('bookings.public-show', [
            'profile' => $profile, 'service' => $service, 'date' => $date,
            'minimumDate' => $today, 'maximumDate' => now($service->timezone)->addDays(90)->toDateString(),
            'slots' => $availability->slots($service, $date),
        ]);
    }

    public function store(Request $request, Profile $profile, BookingService $service, BookingAvailability $availability): RedirectResponse
    {
        $this->ensurePublic($profile, $service);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:254'],
            'phone' => ['nullable', 'string', 'max:40'], 'notes' => ['nullable', 'string', 'max:1000'],
            'date' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i'],
        ]);
        $booking = $availability->request($service, $data);
        // Session flash confirms only this browser's request. No public lookup of
        // booking references or guest data is exposed.
        return redirect()->route('booking.public.show', [$profile, $service->slug, 'date' => $data['date']])
            ->with('booking_confirmation', ['time' => $booking->starts_at->setTimezone($service->timezone)->format('D, j M Y \a\t g:i A'), 'timezone' => $service->timezone]);
    }
}
