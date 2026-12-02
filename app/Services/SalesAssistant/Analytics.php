<?php

namespace App\Services\SalesAssistant;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\Message;
use App\Models\SalesAssistant\ToolExecution;
use App\Models\SalesAssistant\Usage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class Analytics
{
    public function merchant(User $user): array
    {
        $since = now()->startOfDay()->subDays(29);
        $ids = Conversation::where('user_id', $user->id)->whereHas('connection', fn ($q) => $q->where('provider', 'meta'))->select('id');
        $orders = Order::where('seller_id', $user->id)->where('metadata->source', 'whatsapp_ai')->where('created_at', '>=', $since);
        $days = (clone $orders)->get(['created_at', 'total', 'payment_status'])->groupBy(fn ($o) => $o->created_at->toDateString())->map(fn ($rows) => [
            'orders' => $rows->count(), 'revenue' => (int) $rows->where('payment_status', 'paid')->sum('total')])->sortKeys()->all();
        $best = OrderItem::whereIn('order_id', (clone $orders)->where('payment_status', 'paid')->select('id'))
            ->select('product_id', 'name', DB::raw('SUM(quantity) AS units'), DB::raw('SUM(total) AS revenue'))
            ->groupBy('product_id', 'name')->orderByDesc('units')->limit(10)->get();
        $requested = ToolExecution::where('sales_tool_executions.user_id', $user->id)->whereIn('conversation_id', $ids)
            ->where('sales_tool_executions.created_at', '>=', $since)->whereNotNull('product_id')
            ->join('products', 'products.id', '=', 'sales_tool_executions.product_id')->where('products.user_id', $user->id)
            ->select('products.id', 'products.name', DB::raw('COUNT(*) AS enquiries'))->groupBy('products.id', 'products.name')
            ->orderByDesc('enquiries')->limit(10)->get();
        $cohort = Conversation::whereIn('id', $ids)->where('created_at', '>=', $since);
        $cohortCount = (clone $cohort)->count();
        $messages = Message::whereIn('conversation_id', $ids)->where('created_at', '>=', $since);
        $usage = Usage::where('user_id', $user->id)->where('created_at', '>=', $since);

        return ['since' => $since, 'days' => $days, 'best' => $best, 'requested' => $requested,
            'response_seconds' => (clone $messages)->where('actor', 'ai')->whereIn('status', ['accepted', 'sent', 'delivered', 'read'])->avg('response_seconds'),
            'escalation_rate' => $cohortCount ? round((clone $cohort)->where('mode', 'human')->count() / $cohortCount * 100, 1) : 0,
            'outbound' => (clone $messages)->where('direction', 'outbound')->count(),
            'voice' => (int) (clone $usage)->where('kind', 'voice')->sum('requests'),
            'images' => (int) (clone $usage)->where('kind', 'images')->sum('requests'),
            // Supplied by Meta on callbacks when available; do not infer a monetary price.
            'meta_billable' => (clone $messages)->where('direction', 'outbound')->select('metadata')->cursor()->filter(fn ($m) => data_get($m->metadata, 'meta_pricing.billable') === true)->count(),
        ];
    }
}
