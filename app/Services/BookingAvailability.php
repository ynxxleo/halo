<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingService;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingAvailability
{
    /** Every value returned is a local wall-clock time in the service timezone. */
    public function slots(BookingService $service, string $date): array
    {
        $day = $this->localTime($date, '12:00', $service->timezone);
        $today = CarbonImmutable::now($service->timezone)->startOfDay();
        if (!$day || $day->startOfDay()->lt($today) || $day->startOfDay()->gt($today->addDays(90))
            || !in_array($day->dayOfWeek, array_map('intval', $service->weekdays), true)) {
            return [];
        }

        $occupied = DB::table('booking_slot_reservations')->where('user_id', $service->user_id)
            ->whereBetween('starts_at', [$day->startOfDay()->utc()->format('Y-m-d H:i:s'), $day->endOfDay()->utc()->format('Y-m-d H:i:s')])
            ->pluck('starts_at')->flip();
        [$startHour, $startMinute] = array_map('intval', explode(':', $service->start_time));
        [$endHour, $endMinute] = array_map('intval', explode(':', $service->end_time));
        $end = $endHour * 60 + $endMinute;
        $available = [];
        $earliest = CarbonImmutable::now('UTC')->addMinutes($service->lead_time_minutes);
        for ($minute = $startHour * 60 + $startMinute; $minute + $service->duration_minutes <= $end; $minute += 15) {
            $time = sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
            $local = $this->localTime($date, $time, $service->timezone);
            if (!$local || $local->utc()->lt($earliest)) continue;
            $until = $local->utc()->addMinutes($service->duration_minutes)->setTimezone($service->timezone);
            // A session must end within the same displayed availability window,
            // including on daylight-saving transition dates.
            if ($until->format('Y-m-d') !== $date || $until->format('H:i') > $service->end_time) continue;
            $free = true;
            for ($slot = $local->utc(); $slot->lt($until->utc()); $slot = $slot->addMinutes(15)) {
                if ($occupied->has($slot->format('Y-m-d H:i:s'))) { $free = false; break; }
            }
            if ($free) $available[] = $time;
        }

        return $available;
    }

    public function request(BookingService $service, array $guest): Booking
    {
        try {
            return DB::transaction(function () use ($service, $guest) {
                // Serialize edits with booking requests. Unique reservations below
                // are the database-level guarantee against concurrent overlaps.
                $current = BookingService::whereKey($service->id)->lockForUpdate()->firstOrFail();
                $creator = $current->user()->lockForUpdate()->firstOrFail();
                abort_unless($current->is_active && $creator->is_active && $creator->hasPlanFeature('bookings') && $creator->profile?->is_published, 404);
                if (!in_array($guest['time'], $this->slots($current, $guest['date']), true)) {
                    throw ValidationException::withMessages(['time' => 'That time is no longer available. Please choose another slot.']);
                }
                $start = $this->localTime($guest['date'], $guest['time'], $current->timezone)->utc();
                $end = $start->addMinutes($current->duration_minutes);
                $booking = Booking::create([
                    'user_id' => $current->user_id, 'booking_service_id' => $current->id,
                    'reference' => (string) Str::uuid(), 'name' => $guest['name'], 'email' => $guest['email'],
                    'phone' => $guest['phone'] ?? null, 'notes' => $guest['notes'] ?? null,
                    'starts_at' => $start->format('Y-m-d H:i:s'), 'ends_at' => $end->format('Y-m-d H:i:s'),
                    'timezone' => $current->timezone, 'status' => 'pending', 'price' => $current->price,
                ]);
                $reservations = [];
                for ($slot = $start; $slot->lt($end); $slot = $slot->addMinutes(15)) {
                    $reservations[] = ['booking_id' => $booking->id, 'user_id' => $current->user_id, 'starts_at' => $slot->format('Y-m-d H:i:s')];
                }
                DB::table('booking_slot_reservations')->insert($reservations);
                return $booking;
            }, 5);
        } catch (QueryException $exception) {
            if (in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
                throw ValidationException::withMessages(['time' => 'Someone just requested that time. Please choose another slot.']);
            }
            throw $exception;
        }
    }

    public function localTime(string $date, string $time, string $timezone): ?CarbonImmutable
    {
        $raw = $date.' '.$time;
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $raw, new DateTimeZone($timezone));
        // PHP normally normalizes nonexistent DST times; rejecting that change
        // prevents silently booking a different time from the one selected.
        if (!$parsed || $parsed->format('Y-m-d H:i') !== $raw) return null;
        return CarbonImmutable::instance($parsed);
    }
}
