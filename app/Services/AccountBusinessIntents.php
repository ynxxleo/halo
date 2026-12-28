<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Str;

/** Account facts and native actions that remain useful without a model connection. */
class AccountBusinessIntents
{
    public function handle(User $user, string $message): ?array
    {
        $question = Str::lower(str_replace(['’', '‘'], "'", $message));
        if ($this->isServiceCreation($question)) {
            if (!$user->hasPlanFeature('bookings')) {
                return ['reply' => 'Your current plan does not include services and bookings. Choose a plan with bookings, then I can take you to the service setup form.', 'action' => ['url' => route('pricing'), 'label' => 'View plans with bookings']];
            }
            return [
                'reply' => "Let’s set up a bookable service. Open **Create a booking service** below, then enter:\n\n1. Your service name and description.\n2. Session duration and price (or leave it free).\n3. Your time zone, available days and hours.\n4. The meeting location or call details.\n\nReview the details and select **Create service** to save it. I haven’t created or published a service yet.",
                'action' => ['url' => route('bookings.index').'#new-booking-service', 'label' => 'Create a booking service'],
            ];
        }
        if (!$this->isRecentOrders($question)) return null;

        $paidOnly = !preg_match('/\b(?:orders?|transactions?|purchases?)\b/u', $question) || preg_match('/\bpaid\b/u', $question);
        $limit = preg_match('/\b(?:last|latest|recent|newest)\s+(\d+)\b/u', $question, $count)
            ? max(1, min(10, (int) $count[1]))
            : (preg_match('/\b(?:sales|orders|transactions|purchases)\b/u', $question) ? 5 : 1);
        $query = $user->sales()->with('items')->orderByDesc('created_at')->orderByDesc('id');
        if ($paidOnly) $query->where('payment_status', 'paid');
        if (preg_match('/\btoday\b/u', $question)) $query->where('created_at', '>=', now()->startOfDay());
        $orders = $query->limit($limit)->get();
        $action = $user->hasPlanFeature('commerce') ? ['url' => route('commerce'), 'label' => 'View orders in Commerce'] : null;
        if ($orders->isEmpty()) {
            return ['reply' => $paidOnly ? 'You do not have any paid sales'.(str_contains($question, 'today') ? ' today' : '').' recorded yet. Unpaid orders are not counted as sales.' : 'You do not have any orders'.(str_contains($question, 'today') ? ' today' : '').' recorded yet.', 'action' => $action];
        }
        $heading = $paidOnly ? 'Your latest paid '.($orders->count() === 1 ? 'sale' : 'sales') : 'Your latest '.($orders->count() === 1 ? 'order' : 'orders');
        $lines = $orders->map(function ($order) {
            $items = $order->items->map(fn ($item) => Str::limit($item->name, 120).' × '.(int) $item->quantity)->join('; ');
            $money = ($order->currency === 'NGN' ? '₦' : $order->currency.' ').number_format((int) $order->total);
            $date = $order->created_at->copy()->timezone(config('app.timezone', 'UTC'))->format('d M Y, H:i T');
            return '- **'.$order->number.'** — **'.$money.'** · Placed '.$date."\n  ".($items ?: 'No item details recorded')."\n  Payment: ".Str::headline($order->payment_status).'; order: '.Str::headline($order->status).'; fulfilment: '.Str::headline($order->fulfillment_status).'.';
        });
        return ['reply' => $heading.":\n\n".$lines->join("\n\n"), 'action' => $action];
    }

    private function isRecentOrders(string $question): bool
    {
        if (!preg_match('/\b(?:sales?|orders?|transactions?|purchases?|sell|sold)\b/u', $question)) return false;
        return (bool) preg_match('/\b(?:most\s+recent|recent|latest|newest)\b|\blast\s+(?:(?:\d+|paid)\s+)*(?:sales?|orders?|transactions?|purchases?|sell|sold|made|make|received?|got)\b/u', $question);
    }

    private function isServiceCreation(string $question): bool
    {
        if (preg_match('/\bproducts?\b/u', $question)) return false;
        return (bool) preg_match('/\b(?:create|creating|add|adding|set\s*up|start|starting|offer|list|publish|make|new|accept|take)\b.{0,80}\b(?:services?|bookings?|appointments?|consultations?|sessions?)\b|\b(?:services?|bookings?|appointments?|consultations?|sessions?)\b.{0,40}\b(?:creation|setup|set\s*up)\b/u', $question);
    }
}
