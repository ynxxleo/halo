<?php

namespace App\Jobs\SalesAssistant;

use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\Message;
use App\Models\SalesAssistant\Settings;
use App\Services\SalesAssistant\Access;
use App\Services\SalesAssistant\Assistant;
use App\Services\SalesAssistant\Commerce;
use App\Services\SalesAssistant\ConversationControl;
use App\Services\SalesAssistant\CustomerMessages;
use App\Services\SalesAssistant\Media;
use App\Services\SalesAssistant\Payments;
use App\Services\SalesAssistant\Providers\ProviderFailure;
use App\Services\SalesAssistant\Transport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ProcessConversation implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 110;

    public function __construct(public int $conversationId)
    {
        $this->timeout = config('sales_assistant.job_timeout');
        $this->tries = config('sales_assistant.max_attempts');
    }

    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(Transport $transport): void
    {
        $lock = Cache::lock('sales:conversation:'.$this->conversationId, config('sales_assistant.lock_seconds'));
        if (! $lock->get()) {
            if ($this->job) {
                $this->release(10);
            }

            return;
        }
        try {
            $c = Conversation::with(['connection', 'merchant'])->find($this->conversationId);
            if (! $c) {
                return;
            }
            try {
                app(Access::class)->conversation($c);
            } catch (HttpException) {
                return;
            }
            if ($pending = $c->messages()->where('direction', 'outbound')->where('status', 'queued')->orderBy('id')->first()) {
                $transport->send($pending);
                if ($pending->fresh()->status !== 'queued') {
                    self::dispatch($c->id)->onConnection(config('sales_assistant.queue_connection'))->onQueue(config('sales_assistant.queue'));
                }

                return;
            }
            // Each worker claim advances a fencing generation. An expired worker cannot commit AI tools.
            DB::transaction(function () use ($c) {
                Conversation::whereKey($c->id)->lockForUpdate()->firstOrFail()->increment('worker_fence');
            });
            $c->refresh();
            $settings = Settings::firstOrCreate(['user_id' => $c->user_id]);
            if ($c->mode === 'human' && $c->human_until?->isPast() && ! $c->messages()->whereIn('status', ['sending', 'unknown'])->exists()) {
                app(ConversationControl::class)->resume($c);
                $c->refresh();
            }
            $source = $c->messages()->where('direction', 'inbound')->whereNull('processed_at')->orderBy('id')->first();
            if (! $source) {
                return;
            }
            if (Message::where('idempotency_key', 'reply:'.$source->id)->exists()) {
                $source->update(['processed_at' => now()]);

                return;
            }
            $text = trim((string) $source->body);
            if (preg_match('/^(stop|unsubscribe|opt out)$/i', $text)) {
                $c->update(['opted_out' => true, 'followup_consent' => false]);
                app(ConversationControl::class)->pause($c, 'customer_opted_out');
                $source->update(['processed_at' => now()]);

                return;
            }
            if (preg_match('/^(start|opt in)$/i', $text) && (! $c->consent_event_at || ($c->opted_out ? $source->created_at->gt($c->consent_event_at) : $source->created_at->gte($c->consent_event_at)))) {
                $c->update(['opted_out' => false, 'followup_consent' => true, 'consent_at' => Carbon::parse(data_get($source->metadata, 'received_at', $source->created_at->toIso8601String())), 'consent_event_at' => $source->created_at]);
            }
            if ($c->mode !== 'ai' || ! $settings->enabled || $c->opted_out) {
                $source->update(['processed_at' => now()]);

                return;
            }
            if (! $c->windowOpen()) {
                $source->update(['processed_at' => now(), 'error_code' => 'window_expired']);

                return;
            }
            if (preg_match('/\b(human|speak to someone|speak to merchant|serious complaint|refund|dispute|discount|suicide|medical|legal advice)\b/i', $text)) {
                app(ConversationControl::class)->pause($c, 'customer_requested_assistance');
                $out = $transport->enqueue($c->fresh(), app(CustomerMessages::class)->text($c, 'handoff_requested', source: $source), 'reply:'.$source->id, 'system');
            } else {
                try {
                    if (in_array($source->type, ['image', 'audio']) && ! data_get($source->metadata, 'interpreted')) {
                        app(Media::class)->prepare($c, $source, $settings);
                        self::dispatch($c->id)->onConnection(config('sales_assistant.queue_connection'))->onQueue(config('sales_assistant.queue'));

                        return;
                    } elseif (! in_array($source->type, ['text', 'interactive', 'image', 'audio'])) {
                        throw new ProviderFailure('unsupported_message_type');
                    }
                    if (preg_match('/^DETAILS\s+(.+)$/is', $text, $detailsMatch)) {
                        $parts = array_map('trim', explode('|', $detailsMatch[1]));
                        $details = \Validator::make(['name' => $parts[0] ?? null, 'email' => $parts[1] ?? null, 'address' => ($parts[2] ?? '') ?: null, 'method' => ($parts[3] ?? 'digital') ?: 'digital', 'zone' => ($parts[4] ?? '') ?: null], [
                            'name' => 'required|string|max:120', 'email' => 'required|email|max:200', 'address' => 'nullable|string|max:600', 'method' => 'required|in:delivery,pickup,digital', 'zone' => 'nullable|string|max:120'])->validate();
                        app(Commerce::class)->updateDetails($c, $details);
                        $reply = app(CustomerMessages::class)->text($c, 'details_saved', source: $source);
                    } elseif (preg_match('/^CONFIRM ([A-F0-9]{10})$/D', $text, $match)) {
                        $order = app(Commerce::class)->confirm($c, $source, $match[1]);
                        $reply = isset($order['simulated_order']) ? app(CustomerMessages::class)->text($c, 'sim_order', ['reference' => $order['simulated_order']['reference']], $source) : app(CustomerMessages::class)->text($c, 'order_created', ['number' => $order['number'], 'total' => number_format($order['total'])], $source);
                        if ($settings->auto_payments) {
                            $payment = app(Payments::class)->generate($c, $order['order_id'] ?? 0, $source);
                            $reply .= "\n".($payment['url'] ?? $payment['instructions'] ?? $payment['error'] ?? app(CustomerMessages::class)->text($c, 'payment_pending', source: $source));
                        }
                    } else {
                        $reply = app(Assistant::class)->reply($c, $source);
                    }
                    $fresh = $c->fresh();
                    if ($fresh->mode === 'human' && in_array($fresh->human_reason, ['assistant_escalation', 'tool_iteration_limit'], true)) {
                        $out = $transport->enqueue($fresh, app(CustomerMessages::class)->text($fresh, 'handoff', source: $source), 'reply:'.$source->id, 'system');
                    } elseif ($fresh->generation !== $c->generation || $fresh->worker_fence !== $c->worker_fence || $fresh->mode !== 'ai') {
                        $source->update(['processed_at' => now(), 'error_code' => 'ai_state_changed']);

                        return;
                    } else {
                        $out = $transport->enqueue($c, $reply, 'reply:'.$source->id);
                    }
                } catch (ValidationException $e) {
                    $out = $transport->enqueue($c, app(CustomerMessages::class)->error($c, collect($e->errors())->flatten()->first(), $source).app(CustomerMessages::class)->text($c, 'merchant_help', source: $source), 'reply:'.$source->id, 'system');
                    app(ConversationControl::class)->pause($c, 'usage_or_checkout_limit');
                } catch (ProviderFailure $e) {
                    if ($e->retryable) {
                        throw $e;
                    }
                    app(ConversationControl::class)->pause($c, $e->reason);
                    $out = $transport->enqueue($c->fresh(), app(CustomerMessages::class)->text($c, 'unsafe', source: $source), 'reply:'.$source->id, 'system');
                }
            }
            $source->update(['processed_at' => now()]);
            if (isset($out)) {
                $out->update(['response_seconds' => (int) max(0, $source->created_at->diffInSeconds(now()))]);
                $transport->send($out);
            }
            if ($c->messages()->where(fn ($q) => $q->where(fn ($q) => $q->where('direction', 'inbound')->whereNull('processed_at'))->orWhere(fn ($q) => $q->where('direction', 'outbound')->where('status', 'queued')))->exists()) {
                self::dispatch($c->id)->onConnection(config('sales_assistant.queue_connection'))->onQueue(config('sales_assistant.queue'));
            }
        } finally {
            $lock->release();
        }
    }

    public function failed(?\Throwable $e): void
    {
        if ($c = Conversation::find($this->conversationId)) {
            Message::where('conversation_id', $c->id)->where('direction', 'inbound')->whereNull('processed_at')->update(['processed_at' => now(), 'error_code' => 'processing_failed']);
            Message::where('conversation_id', $c->id)->where('status', 'queued')->update(['status' => 'failed', 'error_code' => 'retry_exhausted']);
            app(ConversationControl::class)->pause($c, 'conversation_job_failed');
        }
    }
}
