<?php

namespace App\Jobs\SalesAssistant;

use App\Models\SalesAssistant\Cart;
use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\WebhookEvent;
use App\Services\SalesAssistant\Access;
use App\Services\SalesAssistant\Inbox;
use App\Services\SalesAssistant\Payments;
use App\Services\SalesAssistant\Providers\ProviderFailure;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ProcessEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 110;

    public function __construct(public int $eventId)
    {
        $this->timeout = config('sales_assistant.job_timeout');
        $this->tries = config('sales_assistant.max_attempts');
    }

    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(Inbox $inbox): void
    {
        $event = WebhookEvent::with('connection')->find($this->eventId);
        if (! $event || $event->processed_at) {
            return;
        }
        if ($event->connection->user_id !== $event->user_id) {
            $event->update(['status' => 'failed', 'error_code' => 'ownership_mismatch']);

            return;
        }
        try {
            if (! data_get($event->payload, 'sales_payment_reference') && ($event->payload['_field'] ?? '') !== 'account_update') {
                app(Access::class)->connection($event->connection);
            }
        } catch (HttpException) {
            $event->update(['status' => 'failed', 'error_code' => 'connection_unavailable']);

            return;
        }
        $event->increment('attempts');
        if ($reference = data_get($event->payload, 'sales_payment_reference')) {
            $cart = Cart::where('user_id', $event->user_id)->whereHas('order', fn ($q) => $q->where('payment_reference', $reference))->firstOrFail();
            $result = app(Payments::class)->verify(Conversation::findOrFail($cart->conversation_id), $cart->order_id);
            if (($result['status'] ?? '') !== 'paid' && str_starts_with((string) data_get($event->payload, 'verification_trigger'), 'charge.success:')) {
                throw new ProviderFailure('payment_verification_pending', true);
            }
        } else {
            $inbox->ingest($event->connection, $event->payload, $event->created_at);
        }
        $event->update(['status' => 'processed', 'processed_at' => now(), 'error_code' => null]);
        $ids = Conversation::where('connection_id', $event->connection_id)->whereHas('messages', fn ($q) => $q->where('direction', 'inbound')->whereNull('processed_at'))->pluck('id');
        foreach ($ids as $id) {
            ProcessConversation::dispatch($id)->onConnection(config('sales_assistant.queue_connection'))->onQueue(config('sales_assistant.queue'));
        }
    }

    public function failed(?\Throwable $e): void
    {
        WebhookEvent::whereKey($this->eventId)->update(['status' => 'failed', 'error_code' => 'event_job_failed']);
    }
}
