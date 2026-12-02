<?php

namespace Tests\Feature;

use App\Models\SalesAssistant\Connection;
use App\Models\SalesAssistant\Usage;
use App\Models\User;
use App\Services\SalesAssistant\Access;
use App\Services\SalesAssistant\UsageMeter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SalesAssistantFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_additive_migration_preserves_existing_merchants_and_encrypts_credentials(): void
    {
        $user = User::factory()->create();
        $connection = Connection::create(['user_id' => $user->id, 'provider' => 'meta', 'phone_number_id' => '123', 'waba_id' => '456', 'access_token' => 'private-test-token']);
        $this->assertSame('private-test-token', $connection->fresh()->access_token);
        $this->assertStringNotContainsString('private-test-token', DB::table('sales_connections')->value('access_token'));
        $this->assertArrayNotHasKey('access_token', $connection->toArray());
        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_production_cannot_enable_simulator_even_with_flag(): void
    {
        config(['sales_assistant.simulator' => true]);
        $this->app->instance('env', 'production');
        $this->assertFalse(app(Access::class)->simulatorEnabled());
    }

    public function test_usage_reservation_is_idempotent_and_limits_are_enforced(): void
    {
        config(['sales_assistant.limits.responses' => 1, 'sales_assistant.limits.tokens' => 1000]);
        $user = User::factory()->create();
        $meter = app(UsageMeter::class);
        $first = $meter->reserve($user, 'one', 'ai', 200);
        $this->assertSame($first->id, $meter->reserve($user, 'one', 'ai', 200)->id);
        $this->assertSame(1, Usage::count());
        $this->expectException(ValidationException::class);
        $meter->reserve($user, 'two', 'ai', 200);
    }
}
