<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    protected $fillable = ['user_id', 'booking_service_id', 'reference', 'name', 'email', 'phone', 'notes', 'starts_at', 'ends_at', 'timezone', 'status', 'price'];
    protected $hidden = ['name', 'email', 'phone', 'notes'];

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'price' => 'integer'];
    }

    public function user() { return $this->belongsTo(User::class); }
    public function service() { return $this->belongsTo(BookingService::class, 'booking_service_id'); }
}
