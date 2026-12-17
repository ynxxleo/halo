<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('booking_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('slug', 160);
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('duration_minutes');
            $table->string('timezone', 64);
            $table->json('weekdays');
            $table->string('start_time', 5);
            $table->string('end_time', 5);
            $table->unsignedInteger('lead_time_minutes')->default(60);
            $table->unsignedBigInteger('price')->nullable();
            $table->string('location', 200)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['user_id', 'slug']);
        });
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_service_id')->constrained()->cascadeOnDelete();
            $table->uuid('reference')->unique();
            $table->string('name', 120);
            $table->string('email');
            $table->string('phone', 40)->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('timezone', 64);
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('price')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status', 'starts_at']);
        });
        // Quarter-hour reservations enforce exclusivity even when simultaneous
        // requests target different services or use different durations.
        Schema::create('booking_slot_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->unique(['user_id', 'starts_at'], 'booking_owner_slot_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_slot_reservations');
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('booking_services');
    }
};
