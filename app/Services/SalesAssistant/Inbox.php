<?php

namespace App\Services\SalesAssistant;

use App\Jobs\SalesAssistant\ProcessEvent;
use App\Models\SalesAssistant\Cart;
use App\Models\SalesAssistant\Connection;
use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\Message;
use App\Models\SalesAssistant\Template;
use App\Models\SalesAssistant\WebhookEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class Inbox
{
    public function store(Connection $connection, array $payload): WebhookEvent
    {
        $event = WebhookEvent::firstOrCreate(['fingerprint' => hash('sha256', $connection->id.json_encode($payload))],
            ['user_id' => $connection->user_id, 'connection_id' => $connection->id, 'payload' => $payload]);
        if (in_array($payload['event'] ?? '', ['PARTNER_REMOVED', 'ACCOUNT_OFFBOARDED'], true)) {
            $connection->update(['status' => 'disconnected', 'access_token' => null, 'error_code' => 'meta_partner_removed']);
            foreach (Conversation::where('connection_id', $connection->id)->get() as $c) {
                app(ConversationControl::class)->pause($c, 'disconnected');
            }
        }
        // Apply revocations on the verified request path, ahead of older queued replies.
        if ($event->wasRecentlyCreated) {
            foreach (array_merge($payload['messages'] ?? [], $payload['message_echoes'] ?? []) as $incoming) {
                $text = trim((string) data_get($incoming, 'text.body', data_get($incoming, 'interactive.button_reply.id', data_get($incoming, 'interactive.list_reply.id', ''))));
                $echo = isset($incoming['to_user_id']) || isset($incoming['to']);
                if (! $echo && ! preg_match('/^(stop|unsubscribe|opt out|cancel|cancel order)$/i', $text) && ! preg_match('/\b(human|speak to someone|speak to merchant)\b/i', $text)) {
                    continue;
                }
                $keys = array_filter([$incoming['from_user_id'] ?? null, $incoming['from'] ?? null]);
                if ($echo) {
                    $keys = array_filter([$incoming['to_user_id'] ?? null, $incoming['to'] ?? null]);
                }
                $hashes = array_map(fn ($key) => hash_hmac('sha256', (string) $key, (string) config('app.key')), $keys);
                $ids = DB::table('sales_customer_aliases')->where('connection_id', $connection->id)->whereIn('alias_hash', $hashes)->pluck('conversation_id');
                foreach (Conversation::where('connection_id', $connection->id)->where(fn ($q) => $q->whereIn('id', $ids)->orWhereIn('customer_key', $keys))->get() as $c) {
                    if (preg_match('/^(stop|unsubscribe|opt out)$/i', $text)) {
                        [$controlTime] = $this->timestamp($connection, $incoming, $event->created_at);
                        $this->optOut($c, $controlTime, $event->created_at);
                    }
                    app(ConversationControl::class)->pause($c, $echo ? 'business_app_reply' : ($c->opted_out ? 'customer_opted_out' : 'customer_requested_assistance'));
                }
            }
        }
        // Recovery command also dispatches pending events; durable event is authoritative.
        try {
            if ($event->status === 'pending') {
                ProcessEvent::dispatch($event->id)->onConnection(config('sales_assistant.queue_connection'))->onQueue(config('sales_assistant.queue'));
            }
        } catch (\Throwable) { /* A cron recovery pass will retry the durable inbox. */
        }

        return $event;
    }

    public function ingest(Connection $connection, array $value, ?Carbon $receivedAt = null): void
    {
        if (($value['_field'] ?? '') === 'message_template_status_update') {
            $status = strtoupper((string) ($value['event'] ?? ''));
            if (in_array($status, ['APPROVED', 'REJECTED', 'PAUSED', 'DISABLED', 'PENDING', 'DELETED'], true)) {
                Template::where('connection_id', $connection->id)->where('user_id', $connection->user_id)->where('provider_id', (string) ($value['message_template_id'] ?? ''))->update(['status' => $status]);
            }

            return;
        }
        if (($value['_field'] ?? '') === 'history') {
            foreach ($value['history'] ?? [] as $chunk) {
                foreach ($chunk['threads'] ?? [] as $thread) {
                    $customer = (string) data_get($thread, 'context.user_id', data_get($thread, 'context.wa_id', $thread['id'] ?? ''));
                    if (! $customer) {
                        continue;
                    }
                    foreach ($thread['messages'] ?? [] as $historical) {
                        $from = (string) ($historical['from_user_id'] ?? $historical['from'] ?? '');
                        $incoming = $from === $customer || $from === (string) ($thread['id'] ?? '');
                        if ($incoming) {
                            $historical['from_user_id'] = $customer;
                        } else {
                            $historical['to_user_id'] = $customer;
                        }
                        $this->message($connection, $historical, ! $incoming, true, $receivedAt);
                    }
                }
            }
            foreach ($value['messages'] ?? [] as $historical) {
                $this->message($connection, $historical, false, true, $receivedAt);
            }
            $connection->update(['metadata' => array_merge($connection->metadata ?? [], ['history_status' => 'received', 'last_history_at' => now()->toIso8601String()])]);

            return;
        }
        foreach ($value['statuses'] ?? [] as $status) {
            app(Transport::class)->status($connection, $status);
        }
        foreach ($value['message_echoes'] ?? [] as $echo) {
            $this->message($connection, $echo, true, false, $receivedAt);
        }
        foreach ($value['messages'] ?? [] as $message) {
            $this->message($connection, $message, false, false, $receivedAt);
        }
    }

    public function message(Connection $connection, array $data, bool $echo = false, bool $historical = false, ?Carbon $receivedAt = null): ?Message
    {
        $customer = $echo ? ($data['to_user_id'] ?? $data['to'] ?? '') : ($data['from_user_id'] ?? $data['from'] ?? '');
        $providerId = (string) ($data['id'] ?? '');
        if (! $providerId || strlen($providerId) > 200 || ! preg_match('/^[A-Za-z0-9._:+-]{3,128}$/D', $customer)) {
            return null;
        }
        $type = (string) ($data['type'] ?? 'unsupported');
        $body = (string) data_get($data, 'text.body', data_get($data, 'interactive.button_reply.id', data_get($data, 'interactive.list_reply.id', '')));
        $receivedAt ??= now();
        [$timestamp,$validTimestamp] = $this->timestamp($connection, $data, $receivedAt);

        return DB::transaction(function () use ($connection, $customer, $providerId, $type, $body, $timestamp, $validTimestamp, $data, $echo, $historical, $receivedAt) {
            $phone = $echo ? ($data['to'] ?? null) : ($data['from'] ?? null);
            $keys = [$customer];
            if ($phone && ctype_digit((string) $phone)) {
                $keys[] = $phone;
            }
            $hashes = array_map(fn ($key) => hash_hmac('sha256', (string) $key, (string) config('app.key')), $keys);
            $aliasIds = DB::table('sales_customer_aliases')->where('connection_id', $connection->id)->whereIn('alias_hash', $hashes)->pluck('conversation_id')->unique();
            if ($aliasIds->count() > 1) {
                foreach (Conversation::whereIn('id', $aliasIds)->get() as $conflict) {
                    app(ConversationControl::class)->pause($conflict, 'identity_conflict');
                }

                return null;
            }
            $c = $aliasIds->isNotEmpty() ? Conversation::where('connection_id', $connection->id)->findOrFail($aliasIds->first()) : Conversation::firstOrCreate(['connection_id' => $connection->id, 'customer_key' => $customer], ['user_id' => $connection->user_id]);
            $c = Conversation::whereKey($c->id)->lockForUpdate()->firstOrFail();
            foreach ($hashes as $hash) {
                DB::table('sales_customer_aliases')->insertOrIgnore(['connection_id' => $connection->id, 'conversation_id' => $c->id, 'alias_hash' => $hash]);
            }
            if (! ctype_digit($customer) && $c->customer_key !== $customer) {
                $c->update(['customer_key' => $customer]);
            }
            $message = Message::firstOrCreate(['idempotency_key' => 'in:'.$connection->id.':'.hash('sha256', $providerId)],
                ['user_id' => $c->user_id, 'conversation_id' => $c->id, 'provider_id' => $providerId, 'direction' => $echo ? 'outbound' : 'inbound',
                    'actor' => $echo ? 'human' : 'customer', 'type' => mb_substr($type, 0, 24), 'body' => mb_substr($body, 0, 4000),
                    'status' => $echo ? 'sent' : 'received', 'processed_at' => $historical || ! $validTimestamp ? now() : null, 'error_code' => $validTimestamp ? null : 'invalid_timestamp', 'created_at' => $timestamp, 'metadata' => ['historical' => $historical, 'received_at' => $receivedAt->toIso8601String(), 'media' => in_array($type, ['image', 'audio']) ? ($data[$type] ?? []) : null, 'source_timestamp' => $validTimestamp ? $timestamp->toIso8601String() : null]]);
            if (! $message->wasRecentlyCreated) {
                return $message;
            }
            if ($historical) {
                return $message;
            }
            if ($echo) {
                app(ConversationControl::class)->pause($c, 'business_app_reply');

                return $message;
            }
            if (! $validTimestamp) {
                if (preg_match('/^(stop|unsubscribe|opt out)$/i', trim($body))) {
                    $this->optOut($c, $timestamp, $receivedAt);
                }
                app(ConversationControl::class)->pause($c, 'invalid_timestamp');

                return $message;
            }
            $c->update(['last_customer_at' => ! $c->last_customer_at || $timestamp->gt($c->last_customer_at) ? $timestamp : $c->last_customer_at, 'unread' => true]);
            // Revoke pending automation immediately at durable ingestion, before a worker can send.
            if (preg_match('/^(stop|unsubscribe|opt out)$/i', trim($body))) {
                $this->optOut($c, $timestamp, $receivedAt);
                app(ConversationControl::class)->pause($c, 'customer_opted_out');
            } elseif (preg_match('/^(cancel|cancel order)$/i', trim($body))) {
                app(ConversationControl::class)->pause($c, 'customer_cancellation');
                Cart::where('conversation_id', $c->id)->where('status', '!=', 'ordered')->update(['quote' => null, 'status' => 'open']);
            } elseif (preg_match('/\b(human|speak to someone|speak to merchant)\b/i', $body)) {
                app(ConversationControl::class)->pause($c, 'customer_requested_assistance');
                app(Transport::class)->enqueue($c->fresh(), app(CustomerMessages::class)->text($c->fresh(), 'handoff_inbox', source: $message), 'handoff:'.$message->id, 'system');
            }

            return $message;
        });
    }

    private function timestamp(Connection $connection, array $data, Carbon $receivedAt): array
    {
        // Validate against durable reception, so a backlog cannot legitimize a future event.
        $raw = $data['timestamp'] ?? null;
        $valid = (is_int($raw) || is_string($raw)) && preg_match('/^\d{9,10}$/D', (string) $raw)
            && (int) $raw >= 946684800 && (int) $raw <= $receivedAt->timestamp + 300;
        if ($connection->provider === 'mock' && $raw === null) {
            $valid = true;
        }
        $timestamp = $valid && $raw !== null ? Carbon::createFromTimestamp((int) $raw) : $receivedAt->copy();
        if ($timestamp->gt($receivedAt)) {
            $timestamp = $receivedAt->copy();
        }

        return [$timestamp, (bool) $valid];
    }

    public function optOut(Conversation $c, Carbon $eventTime, Carbon $receivedAt): void
    {
        DB::transaction(function () use ($c, $eventTime, $receivedAt) {
            $row = Conversation::whereKey($c->id)->lockForUpdate()->firstOrFail();
            $row->update(['opted_out' => true, 'followup_consent' => false,
                'consent_at' => $row->consent_at && $row->consent_at->gt($receivedAt) ? $row->consent_at : $receivedAt,
                'consent_event_at' => $row->consent_event_at && $row->consent_event_at->gt($eventTime) ? $row->consent_event_at : $eventTime]);
        });
        $c->refresh();
    }
}
