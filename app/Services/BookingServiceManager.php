<?php

namespace App\Services;

use App\Models\BookingService;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BookingServiceManager
{
    public static function rules(): array
    {
        $quarterHour = static function ($attribute, $value, $fail) {
            if (!preg_match('/^\d{2}:(00|15|30|45)$/', (string) $value)) {
                $fail('Choose a time in 15-minute intervals.');
            }
        };

        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'duration_minutes' => ['required', 'integer', Rule::in([15, 30, 45, 60, 90, 120, 180, 240])],
            'timezone' => ['required', 'timezone:all'],
            'weekdays' => ['required', 'array', 'min:1', 'max:7'],
            'weekdays.*' => ['required', 'integer', 'between:0,6', 'distinct'],
            'start_time' => ['required', 'date_format:H:i', $quarterHour],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time', $quarterHour],
            'lead_time_minutes' => ['required', 'integer', 'min:0', 'max:10080'],
            'price' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'location' => ['nullable', 'string', 'max:200'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function create(User $user, array $validated): BookingService
    {
        self::validateSchedule($validated);
        return DB::transaction(function () use ($user, $validated) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $base = Str::slug($validated['name']) ?: 'session';
            $slug = $base;
            $number = 2;
            while (BookingService::where('user_id', $user->id)->where('slug', $slug)->exists()) {
                $slug = $base.'-'.$number++;
            }

            return BookingService::create([
                ...$validated, 'user_id' => $user->id, 'slug' => $slug,
                'weekdays' => array_values(array_map('intval', $validated['weekdays'])),
                'is_active' => $validated['is_active'] ?? true,
            ]);
        });
    }

    public static function validateSchedule(array $data): void
    {
        [$sh, $sm] = array_map('intval', explode(':', $data['start_time']));
        [$eh, $em] = array_map('intval', explode(':', $data['end_time']));
        if (($eh * 60 + $em) - ($sh * 60 + $sm) < (int) $data['duration_minutes']) {
            throw ValidationException::withMessages(['end_time' => 'Your availability window must be at least as long as one session.']);
        }
    }

}
