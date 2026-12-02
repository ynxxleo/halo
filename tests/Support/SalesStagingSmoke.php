<?php

use App\Models\Order;
use App\Models\Product;
use App\Models\SalesAssistant\Cart;
use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\Message;
use App\Models\SalesAssistant\Settings;
use App\Models\User;
use App\Services\SalesAssistant\Connections;
use App\Services\SalesAssistant\Inbox;
use App\Services\SalesAssistant\Payments;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

// Run only through scripts/test-sales-staging.py, against a fresh temporary SQLite file.
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$database = (string) config('database.connections.sqlite.database');
if (! app()->environment('staging') || config('database.default') !== 'sqlite' || ! str_starts_with(basename($database), 'halo-sales-') || filesize($database) !== 0 || ! config('sales_assistant.simulator')) {
    throw new RuntimeException('A new isolated temporary staging database is required.');
}
$kernel->call('migrate', ['--force' => true]);
if (User::count()) {
    throw new RuntimeException('Staging database must not contain existing accounts.');
}
$user = User::create(['name' => 'Sales Fixture Merchant', 'email' => 'sales-fixture@example.test', 'password' => bin2hex(random_bytes(24))]);
$user->refresh();
$connection = app(Connections::class)->mock($user);
Settings::create(['user_id' => $user->id, 'enabled' => true, 'auto_orders' => true, 'auto_payments' => true, 'voice_enabled' => true, 'images_enabled' => true]);
$product = Product::create(['user_id' => $user->id, 'name' => 'Fixture guide', 'slug' => 'fixture-guide', 'type' => 'digital', 'price' => 2500, 'stock' => 2]);
$send = function (string $text) use ($connection, $kernel) {
    app(Inbox::class)->store($connection, ['messages' => [['id' => 'smoke.'.bin2hex(random_bytes(12)), 'from' => '2348000000000', 'timestamp' => time(), 'type' => 'text', 'text' => ['body' => $text]]]]);
    if ($kernel->call('sales:work', ['--max-time' => 5]) !== 0) {
        throw new RuntimeException('Bounded database worker failed.');
    }
};
$send('Show products');
$reply = Message::where('direction', 'outbound')->latest('id')->first();
if (! $reply || ! str_contains($reply->body, '2,500') || $reply->status !== 'accepted') {
    throw new RuntimeException('Catalogue response was not delivered by the mock provider.');
}
foreach (['audio' => 'voice-enquiry', 'image' => 'image-enquiry'] as $type => $fixture) {
    app(Inbox::class)->store($connection, ['messages' => [['id' => 'smoke.'.$type, 'from' => '2348000000000', 'timestamp' => time(), 'type' => $type, $type => ['fixture' => $fixture]]]]);
    $kernel->call('sales:work', ['--max-time' => 5]);
    $source = Message::where('provider_id', 'smoke.'.$type)->firstOrFail();
    if (! $source->processed_at || ! data_get($source->metadata, 'interpreted')) {
        throw new RuntimeException('Mock media fixture did not complete through the database queue.');
    }
}
$send('ADD '.$product->id.' 1');
$send('DETAILS Fixture Buyer | buyer@example.test | | digital');
$send('CHECKOUT');
$cart = Cart::firstOrFail();
if (! $cart->quote) {
    throw new RuntimeException('Checkout quote was not created.');
}
$send('CONFIRM '.$cart->quote['code']);
$cart->refresh();
if ($cart->status !== 'ordered' || ! $cart->simulated_order) {
    throw new RuntimeException('Simulated checkout did not complete.');
}
$conversation = Conversation::firstOrFail();
app(Payments::class)->simulatePaid($conversation);
$kernel->call('sales:work', ['--max-time' => 5]);
if ($cart->fresh()->simulated_order['payment_status'] !== 'paid' || Order::count() !== 0 || $product->fresh()->stock !== 2) {
    throw new RuntimeException('Mock payment isolation failed.');
}
$send('STOP');
if (! $conversation->fresh()->opted_out) {
    throw new RuntimeException('Opt-out failed.');
}
if (DB::table('failed_jobs')->count()) {
    throw new RuntimeException('Staging smoke run produced failed jobs.');
}
echo "PASS: additive migrations, durable events, actual database queue worker, catalogue, voice/image fixtures, cart, exact confirmation, mock payment isolation and opt-out.\n";
