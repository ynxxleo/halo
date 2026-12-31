<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Account facts and native actions that remain useful without a model connection. */
class AccountBusinessIntents
{
    public function handle(User $user, string $message, string $language = 'en'): ?array
    {
        $question = Str::lower(str_replace(['’', '‘'], "'", $message));
        // Normalize only the routing question. Stored product fields always receive the original message.
        $question = preg_replace('/^abeg[,\s]+/u', '', trim($question));
        $question = preg_replace(['/\bi wan know\b/u', '/\bwetin (?:i|we) don (?:make|earn)\b/u', '/\b(i|we) don (make|earn)\b/u', '/\bwetin be my\b/u'], ['i want to know', 'how much have i made', '$1 made', 'what is my'], $question);
        if ($revenue = $this->revenueReply($user, trim($question), $language)) return $revenue;
        if ($this->isServiceCreation($question)) {
            if (!$user->hasPlanFeature('bookings')) {
                return ['reply' => $language === 'pcm' ? 'Your current plan no include services and bookings. Choose a plan with bookings, then I fit open the service setup form for you.' : 'Your current plan does not include services and bookings. Choose a plan with bookings, then I can take you to the service setup form.', 'action' => ['url' => route('pricing'), 'label' => 'View plans with bookings']];
            }
            return [
                'reply' => $language === 'pcm' ? "Make we set up your bookable service. Open **Create a booking service** below, then enter:\n\n1. Your service name and description.\n2. How long each session go take and the price, or leave am free.\n3. Your time zone, available days and hours.\n4. The meeting location or call details.\n\nCheck the details and select **Create service** to save am. I never create or publish any service yet." : "Let’s set up a bookable service. Open **Create a booking service** below, then enter:\n\n1. Your service name and description.\n2. Session duration and price (or leave it free).\n3. Your time zone, available days and hours.\n4. The meeting location or call details.\n\nReview the details and select **Create service** to save it. I haven’t created or published a service yet.",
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
            if ($language === 'pcm') return ['reply' => $paidOnly ? 'You never get any recorded paid sale'.(str_contains($question, 'today') ? ' today' : '').'. Orders wey payment never complete no count as sales.' : 'You never get any recorded order'.(str_contains($question, 'today') ? ' today' : '').'.', 'action' => $action];
            return ['reply' => $paidOnly ? 'You do not have any paid sales'.(str_contains($question, 'today') ? ' today' : '').' recorded yet. Unpaid orders are not counted as sales.' : 'You do not have any orders'.(str_contains($question, 'today') ? ' today' : '').' recorded yet.', 'action' => $action];
        }
        $heading = $paidOnly ? 'Your latest paid '.($orders->count() === 1 ? 'sale' : 'sales') : 'Your latest '.($orders->count() === 1 ? 'order' : 'orders');
        if ($language === 'pcm') $heading = $paidOnly ? 'Na your latest paid sales be this' : 'Na your latest orders be this';
        $lines = $orders->map(function ($order) {
            $items = $order->items->map(fn ($item) => Str::limit($item->name, 120).' × '.(int) $item->quantity)->join('; ');
            $money = ($order->currency === 'NGN' ? '₦' : $order->currency.' ').number_format((int) $order->total);
            $date = $order->created_at->copy()->timezone(config('app.timezone', 'UTC'))->format('d M Y, H:i T');
            return '- **'.$order->number.'** — **'.$money.'** · Placed '.$date."\n  ".($items ?: 'No item details recorded')."\n  Payment: ".Str::headline($order->payment_status).'; order: '.Str::headline($order->status).'; fulfilment: '.Str::headline($order->fulfillment_status).'.';
        });
        return ['reply' => $heading.":\n\n".$lines->join("\n\n"), 'action' => $action];
    }

    private function revenueReply(User $user, string $question, string $language = 'en'): ?array
    {
        $question = preg_replace('/\s+/u', ' ', $question);
        $request = preg_match('/^(?:please\s+)?(?:(?:can|could|would|will)\s+you\b|how\s+much\b|what\b|show\b|tell\b|give\b|calculate\b|summari[sz]e\b|compare\b|check\b|i\s+(?:want|would\s+like)\s+to\s+know\b)/u', $question);
        $financial = preg_match('/\b(?:revenue|earnings|income|profit|money)\b|\b(?:i|we)\b.{0,35}\b(?:made|make|earned|earn)\b|\bhow\s+much\b.{0,60}\b(?:sold|sell)\b/u', $question);
        if (!$request || !$financial) return null;
        // Financial words in a product title or copywriting request are field content.
        if (preg_match('/\b(?:write|rewrite|draft|create|publish|design|build|edit|improve|description|caption|copywriting)\b/u', $question)) return null;
        if (preg_match('/\b(?:profit|costs?|spend|budget|forecast|predict|projected|expect)\b|\b(?:will|would|could|can)\s+(?:i|we)\s+(?:make|earn)\b/u', $question)) {
            if ($language === 'pcm') return ['reply' => 'I fit show your recorded paid revenue, my gee. I no get the costs or future sales to calculate profit or predict earnings. Which period you wan check: last 30 days, last week, last month or all time?'];
            return ['reply' => 'I can report your recorded paid revenue, my gee. I do not have the costs or future sales needed to calculate profit or predict earnings. Which paid-revenue period would you like: the last 30 days, last week, last month, or all time?'];
        }

        $end = CarbonImmutable::now(config('app.timezone', 'UTC'));
        $period = $this->revenuePeriod($question, $end);
        if ($period === null) {
            if ($language === 'pcm') return ['reply' => 'Which period make I use, my gee? Choose last 30 days, last week, last month or all time, so I fit use the correct date range.'];
            return ['reply' => 'Which reporting period should I use, my gee? Please choose the last 30 days, last week, last month, or all time. I need a supported period to apply that date range accurately.'];
        }
        [$start, $label] = $period;
        $orders = $user->sales()->where('payment_status', 'paid')->where('created_at', '<=', $end);
        if ($start) $orders->where('created_at', '>=', $start);
        $totals = $orders->select('currency', DB::raw('SUM(total) as revenue'), DB::raw('COUNT(*) as paid_orders'))->groupBy('currency')->orderBy('currency')->get();
        $count = (int) $totals->sum('paid_orders');
        $when = $start ? 'in '.$label : 'in total';
        if ($count === 0) {
            $reply = 'You have **0 paid orders** '.$when.', my gee, so there is no recorded paid revenue for that period.';
        } else {
            $amounts = $totals->map(fn ($total) => '**'.($total->currency === 'NGN' ? '₦' : ($total->currency ?: 'Unspecified currency').' ').number_format((int) $total->revenue).'**')->join(', ', ' and ');
            $reply = 'You’ve made '.$amounts.' '.$when.', my gee. That’s **'.number_format($count).' '.Str::plural('paid order', $count).'**.';
        }
        $window = $start ? $start->format('d M Y, H:i:s T').' → '.$end->format('d M Y, H:i:s T') : 'All recorded dates through '.$end->format('d M Y, H:i:s T');
        if ($language === 'pcm') {
            $when = $start ? 'for '.$label : 'in total';
            $reply = $count === 0 ? 'You get **0 paid orders** '.$when.', my gee, so no paid revenue dey recorded for that period.' : 'You don make '.$amounts.' '.$when.', my gee. Na **'.number_format($count).' paid orders** be that.';
            return ['reply' => $reply."\n\nReporting window (order date): **".$window."**.\n\nNa only paid orders count. Each currency dey separate. Na order totals be this, no be profit after costs.", 'action' => $user->hasPlanFeature('commerce') ? ['url' => route('commerce'), 'label' => 'View orders in Commerce'] : null];
        }
        return [
            'reply' => $reply."\n\nReporting window (order date): **".$window."**.\n\nPaid orders only; currencies are kept separate. These are order totals, not profit after costs.",
            'action' => $user->hasPlanFeature('commerce') ? ['url' => route('commerce'), 'label' => 'View orders in Commerce'] : null,
        ];
    }

    /** Rolling periods include both boundaries; unsupported ranges never become all-time totals. */
    private function revenuePeriod(string $question, CarbonImmutable $end): ?array
    {
        if (preg_match('/\b(?:since|between|before|after|versus|vs|compare|compared|excluding|except|weekends?|weekdays?|business|working|yesterday|tomorrow|next|upcoming|future|until|daily|weekly|monthly|annually|yearly|fortnights?|years?|quarters?|hours?)\b|\b(?:19|20)\d{2}\b|\d{1,2}[\/-]\d{1,2}|\b(?:january|february|march|april|may|june|july|august|september|october|november|december)\b/u', $question)) return null;
        $allTime = (bool) preg_match('/\ball[ -]?time\b|\blifetime\b|\boverall\b/u', $question);
        $rangePattern = '/\b(?:last|past|previous)\s+(?:(\d+|a|an|one|two|three|four|five|six|seven|eight|nine|ten|twelve|thirty|sixty|ninety)\s*)?(days?|weeks?|months?)\b/u';
        $calendarPattern = '/\b(today|this\s+week|this\s+month)\b/u';
        preg_match_all($rangePattern, $question, $matches, PREG_SET_ORDER);
        $calendar = preg_match_all($calendarPattern, $question, $calendarMatches);
        $remaining = preg_replace([$rangePattern, $calendarPattern], '', $question);
        if (preg_match('/\b(?:days?|weeks?|months?)\b/u', $remaining)) return null;
        if (count($matches) + $calendar > 1 || ($allTime && (count($matches) + $calendar))) return null;
        if ($matches) {
            $words = ['a'=>1,'an'=>1,'one'=>1,'two'=>2,'three'=>3,'four'=>4,'five'=>5,'six'=>6,'seven'=>7,'eight'=>8,'nine'=>9,'ten'=>10,'twelve'=>12,'thirty'=>30,'sixty'=>60,'ninety'=>90];
            $match = $matches[0]; $unit = rtrim($match[2], 's');
            if ($match[1] === '' && str_ends_with($match[2], 's')) return null;
            $number = $match[1] === '' ? 1 : ($words[$match[1]] ?? (int) $match[1]);
            if ($number < 1 || $number > ['day'=>3650,'week'=>520,'month'=>120][$unit]) return null;
            $start = match ($unit) {'day'=>$end->subDays($number),'week'=>$end->subWeeks($number),'month'=>$end->subMonthsNoOverflow($number)};
            return [$start, 'the last '.($number === 1 ? '' : $number.' ').Str::plural($unit, $number)];
        }
        if ($calendar) {
            $name = $calendarMatches[0][0];
            return [match ($name) {'today'=>$end->startOfDay(),'this week'=>$end->startOfWeek(),'this month'=>$end->startOfMonth()}, $name];
        }
        if (!$allTime && preg_match('/\b(?:last|past|previous|days?|weeks?|months?|from|during|period|range|recent|lately)\b/u', $question)) return null;
        return [null, 'all time'];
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
