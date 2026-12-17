<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BookingService extends Model
{
    protected $fillable = ['user_id', 'name', 'slug', 'description', 'duration_minutes', 'timezone', 'weekdays', 'start_time', 'end_time', 'lead_time_minutes', 'price', 'location', 'is_active'];

    protected function casts(): array
    {
        return ['weekdays' => 'array', 'duration_minutes' => 'integer', 'lead_time_minutes' => 'integer', 'price' => 'integer', 'is_active' => 'boolean'];
    }

    public function user() { return $this->belongsTo(User::class); }
    public function bookings() { return $this->hasMany(Booking::class); }
}
