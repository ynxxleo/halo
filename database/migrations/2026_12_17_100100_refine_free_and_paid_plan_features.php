<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            foreach (DB::table('plans')->orderBy('id')->get() as $plan) {
                $features = json_decode($plan->features ?? '{}', true) ?: [];
                if ((int) $plan->price === 0) {
                    DB::table('plans')->where('id', $plan->id)->update([
                        'features' => json_encode(['link_pages' => true]), 'limits' => json_encode([]),
                        'billing_interval' => 'forever', 'updated_at' => now(),
                    ]);
                } else {
                    // Existing commerce tiers can offer services as well as products.
                    if (! array_key_exists('bookings', $features)) $features['bookings'] = (bool) ($features['commerce'] ?? false);
                    // Complete the shipped Studio tier while preserving explicit admin choices.
                    if ($plan->slug === 'studio') {
                        if (! array_key_exists('whatsapp_ai', $features)) $features['whatsapp_ai'] = true;
                        if (! array_key_exists('whatsapp_analytics', $features)) $features['whatsapp_analytics'] = true;
                    }
                    DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode($features), 'updated_at' => now()]);
                }
            }
            DB::table('plans')->where('price', 0)->where('description', 'Build, publish and sell with the essential Halo toolkit.')->update(['description' => 'Your links, contact details and profile in one beautiful page.']);
            if (! DB::table('plans')->where('price', 0)->where('is_active', true)->exists()) {
                $free = DB::table('plans')->where('price', 0)->orderBy('sort_order')->first();
                if ($free) {
                    DB::table('plans')->where('id', $free->id)->update(['is_active' => true, 'updated_at' => now()]);
                } else {
                    $slug = 'free';
                    for ($suffix = 2; DB::table('plans')->where('slug', $slug)->exists(); $suffix++) $slug = 'free-'.$suffix;
                    DB::table('plans')->insert([
                        'name' => 'Free', 'slug' => $slug, 'description' => 'Your links, contact details and profile in one beautiful page.',
                        'price' => 0, 'billing_interval' => 'forever', 'features' => json_encode(['link_pages' => true]), 'limits' => json_encode([]),
                        'is_active' => true, 'is_featured' => false, 'sort_order' => 0, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        // Do not restore paid entitlements to free accounts or overwrite later admin edits.
    }
};
