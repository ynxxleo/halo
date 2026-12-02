<?php

namespace App\Services\SalesAssistant;

use App\Models\SalesAssistant\Connection;
use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\Message;
use App\Models\SalesAssistant\Settings;
use App\Models\SalesAssistant\Template;
use App\Services\SalesAssistant\Providers\MetaWhatsAppProvider;
use App\Services\SalesAssistant\Providers\MockWhatsAppProvider;
use App\Services\SalesAssistant\Providers\ProviderFailure;
use App\Services\SalesAssistant\Providers\WhatsAppProvider;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

class Transport
{
    public function provider(Connection $connection): WhatsAppProvider
    {
        return match ($connection->provider) {
            'mock' => app(MockWhatsAppProvider::class),
            'meta' => app(MetaWhatsAppProvider::class),
            default => throw new ProviderFailure('unknown_whatsapp_provider'),
        };
    }

    public function enqueue(Conversation $conversation, string $body, string $key, string $actor = 'ai', array $metadata = []): Message
    {
        return Message::firstOrCreate(['idempotency_key' => $key], [
            'user_id' => $conversation->user_id, 'conversation_id' => $conversation->id, 'direction' => 'outbound',
            'actor' => $actor, 'body' => mb_substr($body, 0, 4000), 'status' => 'queued', 'generation' => $conversation->generation, 'metadata' => $metadata,
        ]);
    }

    public function send(Message $message): void
    {
        // Claim against the same conversation row used by takeover and opt-out.
        $c = DB::transaction(function () use ($message) {
            $c = Conversation::whereKey($message->conversation_id)->lockForUpdate()->first();
            $m = Message::whereKey($message->id)->lockForUpdate()->first();
            if (! $c || ! $m || $m->status !== 'queued') {
                return null;
            }
            abort_unless($m->user_id === $c->user_id, 403);
            try {
                app(Access::class)->conversation($c);
            } catch (HttpException) {
                $m->update(['status' => 'failed', 'error_code' => 'connection_unavailable']);

                return null;
            }
            if ($c->opted_out || (! $c->windowOpen() && ! data_get($m->metadata, 'template'))) {
                $m->update(['status' => 'failed', 'error_code' => $c->opted_out ? 'customer_opted_out' : 'window_expired']);

                return null;
            }
            if ($m->actor === 'ai' && ($c->mode !== 'ai' || $c->generation !== $m->generation || ! Settings::where('user_id', $c->user_id)->value('enabled'))) {
                $m->update(['status' => 'cancelled', 'error_code' => 'ai_state_changed']);

                return null;
            }
            if ($c->messages()->where('direction', 'outbound')->where('id', '<', $m->id)->whereIn('status', ['queued', 'sending', 'unknown'])->exists()) {
                return null;
            }
            $m->update(['status' => 'sending']);

            return $c;
        });
        if (! $c) {
            return;
        }
        $message->refresh();
        $payload = ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $c->customer_key,
            'type' => 'text', 'text' => ['body' => $message->body, 'preview_url' => false], 'biz_opaque_callback_data' => 'halo-sales:'.$message->id];
        if (! ctype_digit($c->customer_key)) {
            $payload['recipient'] = $c->customer_key;
            unset($payload['to']);
        }
        if (! data_get($message->metadata, 'text_fallback')) {
            if ($url = data_get($message->metadata, 'product_image')) {
                $payload['type'] = 'image';
                $payload['image'] = ['link' => $url, 'caption' => mb_substr((string) $message->body, 0, 1024)];
                unset($payload['text']);
            } elseif (config('sales_assistant.interactive_messages') && str_starts_with((string) $message->body, 'Please review your order:') && mb_strlen($message->body) <= 1024 && preg_match('/CONFIRM ([A-F0-9]{10})/', $message->body, $match)) {
                $payload['type'] = 'interactive';
                $payload['interactive'] = ['type' => 'button', 'body' => ['text' => $message->body],
                    'action' => ['buttons' => [['type' => 'reply', 'reply' => ['id' => 'CONFIRM '.$match[1], 'title' => 'Confirm order']], ['type' => 'reply', 'reply' => ['id' => 'CANCEL ORDER', 'title' => 'Ask to cancel']]]]];
                unset($payload['text']);
            }
        }
        if ($template = data_get($message->metadata, 'template')) {
            $record = Template::where('user_id', $c->user_id)->where('connection_id', $c->connection_id)->where('status', 'APPROVED')->find(data_get($message->metadata, 'template_id'));
            if (! $record || ! $record->supportsStaticText() || ! $c->followup_consent || $c->mode !== 'ai') {
                $message->update(['status' => 'failed', 'error_code' => 'template_or_consent_unavailable']);

                return;
            }
            $payload = array_replace($payload, ['type' => 'template', 'template' => $template]);
            unset($payload['text']);
        }
        try {
            $id = $this->provider($c->connection)->send($c->connection, $payload);
            // A status callback may have arrived before the HTTP response.
            Message::whereKey($message->id)->where('status', 'sending')->update(['provider_id' => $id, 'status' => 'accepted']);
        } catch (ProviderFailure $e) {
            if (in_array($payload['type'], ['image', 'interactive'], true) && ! $e->ambiguous && ! $e->retryable && in_array($e->reason, ['meta_131051', 'meta_131053'], true)) {
                Message::whereKey($message->id)->where('status', 'sending')->update(['status' => 'queued', 'metadata' => encrypt(json_encode(array_merge($message->metadata ?? [], ['text_fallback' => true])), false), 'error_code' => 'rich_message_text_fallback']);

                return;
            }
            Message::whereKey($message->id)->where('status', 'sending')->update(['status' => $e->ambiguous ? 'unknown' : ($e->retryable ? 'queued' : 'failed'), 'error_code' => $e->reason]);
            if ($e->retryable) {
                throw $e;
            }
            if ($e->ambiguous) {
                app(ConversationControl::class)->pause($c, 'delivery_unknown');
            }
        }
    }

    public function status(Connection $connection, array $status): void
    {
        $id = $status['id'] ?? '';
        $query = Message::where('user_id', $connection->user_id)->where('direction', 'outbound')
            ->whereHas('conversation', fn ($q) => $q->where('connection_id', $connection->id));
        $opaque = $status['biz_opaque_callback_data'] ?? '';
        if (preg_match('/^halo-sales:(\d+)$/', $opaque, $match)) {
            $query->whereKey($match[1]);
        } else {
            $query->where('provider_id', $id);
        }
        DB::transaction(function () use ($query, $status, $id) {
            $message = $query->lockForUpdate()->first();
            if (! $message) {
                return;
            }
            if ($message->provider_id && $message->provider_id !== $id) {
                return;
            }
            if (isset($status['pricing']) && is_array($status['pricing'])) {
                $pricing = array_intersect_key($status['pricing'], array_flip(['billable', 'pricing_model', 'category', 'type']));
                $message->update(['metadata' => array_merge($message->metadata ?? [], ['meta_pricing' => $pricing])]);
            }
            $new = $status['status'] ?? '';
            $rank = ['queued' => 0, 'sending' => 1, 'unknown' => 1, 'accepted' => 2, 'sent' => 3, 'delivered' => 4, 'read' => 5];
            if ($new === 'failed' && ($rank[$message->status] ?? 0) < 4) {
                $message->update(['provider_id' => $id, 'status' => 'failed', 'error_code' => 'meta_delivery_failed']);
            } elseif (isset($rank[$new]) && $rank[$new] > ($rank[$message->status] ?? 0)) {
                $message->update(['provider_id' => $id, 'status' => $new, 'error_code' => null]);
            }
        });
    }
}
