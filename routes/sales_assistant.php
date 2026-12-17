<?php

use App\Http\Controllers\SalesAssistant\AdminController;
use App\Http\Controllers\SalesAssistant\DashboardController;
use App\Http\Controllers\SalesAssistant\WebhookController;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\SalesAssistant\Cart;
use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\PaymentReceipt;
use App\Models\SalesAssistant\UsagePurchase;
use App\Services\SalesAssistant\Inbox;
use App\Services\SalesAssistant\UsagePurchases;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::get('/webhooks/whatsapp-sales', [WebhookController::class, 'verify'])->name('sales.webhook.verify');
Route::post('/webhooks/whatsapp-sales', [WebhookController::class, 'receive'])->name('sales.webhook.receive');

Route::middleware(['auth', 'admin', 'throttle:30,1'])->prefix('admin/whatsapp-ai')->name('admin.sales.')->group(function () {
    Route::get('/', [AdminController::class, 'index'])->name('index');
    Route::post('/', [AdminController::class, 'update'])->name('update');
    Route::post('/merchants/{id}', [AdminController::class, 'merchant'])->whereNumber('id')->name('merchant');
    Route::post('/events/{id}/retry', [AdminController::class, 'retry'])->whereNumber('id')->name('retry');
    Route::post('/usage/{id}/hold', [AdminController::class, 'holdPurchase'])->whereNumber('id')->name('usage.hold');
});

Route::middleware(['auth', 'plan.feature:whatsapp_ai', 'throttle:60,1'])->prefix('whatsapp-ai')->name('sales.')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('index');
    Route::post('/connection', [DashboardController::class, 'connect'])->name('connect');
    Route::post('/signup', [DashboardController::class, 'signup'])->name('signup');
    Route::post('/disconnect', [DashboardController::class, 'disconnect'])->name('disconnect');
    Route::post('/health', [DashboardController::class, 'health'])->name('health');
    Route::post('/settings', [DashboardController::class, 'settings'])->name('settings');
    Route::post('/knowledge', [DashboardController::class, 'knowledge'])->name('knowledge.store');
    Route::delete('/knowledge/{id}', [DashboardController::class, 'deleteKnowledge'])->whereNumber('id')->name('knowledge.delete');
    Route::post('/conversations/{id}/reply', [DashboardController::class, 'reply'])->whereNumber('id')->name('reply');
    Route::post('/conversations/{id}/takeover', [DashboardController::class, 'takeover'])->whereNumber('id')->name('takeover');
    Route::get('/conversations/{id}/export', [DashboardController::class, 'export'])->whereNumber('id')->name('export');
    Route::delete('/conversations/{id}', [DashboardController::class, 'delete'])->whereNumber('id')->name('delete');
    Route::post('/conversations/{id}/followup', [DashboardController::class, 'followup'])->whereNumber('id')->name('followup');
    Route::post('/simulate', [DashboardController::class, 'simulate'])->middleware('throttle:20,1')->name('simulate');
    Route::post('/templates/sync', [DashboardController::class, 'syncTemplates'])->name('templates.sync');
    Route::post('/usage', [DashboardController::class, 'buyUsage'])->middleware('throttle:5,1')->name('usage.buy');
    Route::post('/usage/{id}/verify', [DashboardController::class, 'verifyUsage'])->whereNumber('id')->middleware('throttle:5,1')->name('usage.verify');
});

Route::get('/payments/whatsapp-usage/callback', function (Request $r, UsagePurchases $service) {
    $reference = $r->validate(['reference' => 'required|string|max:100'])['reference'];
    $purchase = UsagePurchase::where('reference', $reference)->firstOrFail();
    $service->requestVerification($purchase);

    return response('We are checking your payment. Return to your MyGee WhatsApp overview to see the result.')->header('Content-Type', 'text/plain')->header('Cache-Control', 'no-store');
})->middleware('throttle:10,1')->name('sales.usage.callback');

Route::get('/payments/whatsapp/callback', function (Request $r, Inbox $inbox) {
    $reference = $r->validate(['reference' => 'required|string|max:100'])['reference'];
    $order = Order::where('payment_reference', $reference)->where('metadata->source', 'whatsapp_ai')->firstOrFail();
    $cart = Cart::where('order_id', $order->id)->where('user_id', $order->seller_id)->firstOrFail();
    $c = Conversation::findOrFail($cart->conversation_id);
    $inbox->store($c->connection, ['sales_payment_reference' => $reference, 'verification_trigger' => 'return:'.intdiv(now()->timestamp, 60)]);

    return response('Payment verification has been requested. Please return to your chat with the merchant for confirmation.')->header('Content-Type', 'text/plain')->header('Cache-Control', 'no-store');
})->middleware('throttle:10,1')->name('sales.payment.callback');

Route::middleware(['signed', 'throttle:30,1'])->group(function () {
    Route::get('/whatsapp-sales/orders/{order}/receipt', function (Order $order) {
        abort_unless(data_get($order->metadata, 'source') === 'whatsapp_ai' && $order->payment_status === 'paid' && PaymentReceipt::where('order_id', $order->id)->exists(), 402);

        return response()->view('pages.order-receipt', ['order' => $order->load(['items', 'seller.profile'])])->header('Cache-Control', 'no-store');
    })->name('sales.order.receipt');
    Route::get('/whatsapp-sales/orders/{order}/download/{item}', function (Order $order, OrderItem $item) {
        abort_unless(data_get($order->metadata, 'source') === 'whatsapp_ai' && $order->payment_status === 'paid' && $order->status !== 'needs_attention' && $item->order_id === $order->id && PaymentReceipt::where('order_id', $order->id)->exists(), 402);
        $product = Product::withTrashed()->where('user_id', $order->seller_id)->where('type', 'digital')->findOrFail($item->product_id);
        abort_unless($product->file_path && Storage::disk('local')->exists($product->file_path), 404);

        return Storage::disk('local')->download($product->file_path, null, ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store']);
    })->name('sales.order.download');
});
