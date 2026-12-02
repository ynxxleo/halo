<?php

namespace App\Services\SalesAssistant;

use App\Models\AuditLog;
use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\Message;
use App\Models\SalesAssistant\Settings;
use Illuminate\Support\Facades\DB;

class ConversationControl
{
    public function pause(Conversation $conversation, string $reason, ?int $actorId = null): void
    {
        DB::transaction(function () use ($conversation, $reason, $actorId) {
            $c = Conversation::whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            $minutes = (int) Settings::where('user_id', $c->user_id)->value('resume_minutes');
            if (in_array($reason, ['delivery_unknown', 'payment_initialization_unknown', 'identity_conflict', 'customer_cancellation', 'customer_opted_out', 'deletion', 'disconnected'], true)) {
                $minutes = 0;
            }
            $c->update(['mode' => 'human', 'generation' => $c->generation + 1, 'human_reason' => $reason, 'human_until' => $minutes ? now()->addMinutes($minutes) : null]);
            Message::where('conversation_id', $c->id)->where('actor', 'ai')->where('status', 'queued')->update(['status' => 'cancelled', 'error_code' => 'human_takeover']);
            AuditLog::create(['user_id' => $actorId ?? $c->user_id, 'action' => 'sales.takeover', 'auditable_type' => Conversation::class, 'auditable_id' => $c->id, 'new_values' => ['reason' => $reason], 'created_at' => now()]);
        });
    }

    public function resume(Conversation $conversation): void
    {
        DB::transaction(function () use ($conversation) {
            $c = Conversation::whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            $c->update(['mode' => 'ai', 'generation' => $c->generation + 1, 'human_reason' => null, 'human_until' => null]);
        });
    }
}
