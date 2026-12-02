<?php

namespace App\Http\Controllers\SalesAssistant;

use App\Http\Controllers\Controller;
use App\Jobs\SalesAssistant\ProcessEvent;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\SalesAssistant\Connection;
use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\Message;
use App\Models\SalesAssistant\PlatformSettings;
use App\Models\SalesAssistant\Settings;
use App\Models\SalesAssistant\Usage;
use App\Models\SalesAssistant\UsagePurchase;
use App\Models\SalesAssistant\WebhookEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    public function index()
    {
        $connections = Connection::where('provider', 'meta');

        return view('pages.admin-whatsapp-ai', [
            'platform' => PlatformSettings::find(1)?->values ?? [],
            'counts' => ['merchants' => (clone $connections)->distinct()->count('user_id'), 'active' => (clone $connections)->where('status', 'connected')->count(),
                'failed' => (clone $connections)->where('status', 'error')->count(), 'messages' => Message::count(),
                'requests' => Usage::sum('requests'), 'cost' => Usage::whereNotNull('cost_usd')->sum('cost_usd'),
                'orders' => Order::where('metadata->source', 'whatsapp_ai')->count(),
                'revenue' => Order::where('metadata->source', 'whatsapp_ai')->where('payment_status', 'paid')->sum('total'),
                'jobs' => DB::table('jobs')->where('queue', config('sales_assistant.queue'))->count(),
                'failed_jobs' => DB::table('failed_jobs')->where('queue', config('sales_assistant.queue'))->count(),
                'unknown' => Message::whereIn('status', ['sending', 'unknown'])->count()],
            'merchants' => User::whereIn('id', Connection::select('user_id'))->with('planRecord')->paginate(30),
            'settings' => Settings::all()->keyBy('user_id'),
            'usage' => Usage::select('user_id', DB::raw('SUM(requests) as requests'), DB::raw('SUM(input_tokens) as input_tokens'), DB::raw('SUM(output_tokens) as output_tokens'))->where('created_at', '>=', now()->startOfMonth())->groupBy('user_id')->get()->keyBy('user_id'),
            'events' => WebhookEvent::where('status', 'failed')->latest()->limit(30)->get(['id', 'user_id', 'status', 'error_code', 'created_at']),
            'purchases' => UsagePurchase::latest()->limit(30)->get(),
        ]);
    }

    public function update(Request $r)
    {
        if (is_array($packages = $r->input('usage_packages'))) {
            $r->merge(['usage_packages' => array_filter($packages, fn ($p) => ! is_array($p) || filled($p['amount'] ?? null) || ! empty($p['active']))]);
        }
        $rules = ['paused' => 'required|boolean', 'model' => 'nullable|string|max:100|regex:/^[a-zA-Z0-9._:-]+$/', 'monthly_spend_usd' => 'nullable|numeric|min:0|max:1000000',
            'usage_packages' => 'nullable|array|max:3', 'usage_packages.*' => 'array:name,amount,active,credits', 'usage_packages.*.name' => 'required|string|max:100',
            'usage_packages.*.amount' => 'required|integer|min:1|max:10000000', 'usage_packages.*.active' => 'required|boolean', 'usage_packages.*.credits' => 'required|array:responses,tokens,voice,images,orders'];
        foreach (['responses', 'tokens', 'voice', 'images', 'orders'] as $kind) {
            $rules['usage_packages.*.credits.'.$kind] = 'required|integer|min:0|max:100000000';
        }
        $data = $r->validate($rules);
        foreach ($data['usage_packages'] ?? [] as $key => $package) {
            abort_unless(preg_match('/^[a-zA-Z0-9_-]{1,40}$/D', (string) $key) && array_sum($package['credits']) > 0, 422, 'Use a valid package key and a positive allowance.');
        }
        $old = PlatformSettings::find(1)?->values ?? [];
        DB::transaction(function () use ($data) {
            $p = PlatformSettings::whereKey(1)->lockForUpdate()->firstOrFail();
            $p->update(['values' => array_merge($p->values ?? [], $data)]);
        });
        AuditLog::create(['user_id' => $r->user()->id, 'action' => 'sales.platform.updated', 'old_values' => $old, 'new_values' => $data, 'created_at' => now()]);

        return back()->with('status', 'WhatsApp AI platform controls updated.');
    }

    public function merchant(Request $r, int $id)
    {
        $user = User::findOrFail($id);
        $data = $r->validate(['suspended' => 'required|boolean']);
        Settings::updateOrCreate(['user_id' => $user->id], $data);
        if ($data['suspended']) {
            Conversation::where('user_id', $user->id)->increment('generation');
            Message::where('user_id', $user->id)->where('actor', 'ai')->where('status', 'queued')->update(['status' => 'cancelled', 'error_code' => 'merchant_suspended']);
        }
        AuditLog::create(['user_id' => $r->user()->id, 'action' => 'sales.merchant.suspension', 'auditable_type' => User::class, 'auditable_id' => $id, 'new_values' => $data, 'created_at' => now()]);

        return back()->with('status', 'Merchant integration access updated.');
    }

    public function retry(Request $r, int $id)
    {
        $event = WebhookEvent::where('status', 'failed')->findOrFail($id);
        $event->update(['status' => 'pending', 'attempts' => 0, 'error_code' => null]);
        ProcessEvent::dispatch($event->id)->onConnection(config('sales_assistant.queue_connection'))->onQueue(config('sales_assistant.queue'));
        AuditLog::create(['user_id' => $r->user()->id, 'action' => 'sales.webhook.retried', 'auditable_type' => WebhookEvent::class, 'auditable_id' => $id, 'created_at' => now()]);

        return back()->with('status', 'Failed webhook explicitly scheduled for retry.');
    }

    public function holdPurchase(Request $r, int $id)
    {
        $data = $r->validate(['held' => 'required|boolean', 'reason' => 'required|string|min:5|max:200']);
        $purchase = UsagePurchase::findOrFail($id);
        DB::transaction(function () use ($purchase, $data, $r) {
            User::whereKey($purchase->user_id)->lockForUpdate()->firstOrFail();
            $row = UsagePurchase::whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            abort_unless($row->status === 'paid', 422, 'Only verified usage credits can be held or released.');
            $row->update(['held_at' => $data['held'] ? now() : null]);
            AuditLog::create(['user_id' => $r->user()->id, 'action' => 'sales.usage.hold', 'auditable_type' => get_class($row), 'auditable_id' => $row->id,
                'new_values' => ['held' => (bool) $data['held'], 'reason' => $data['reason']], 'created_at' => now()]);
        });

        return back()->with('status', 'Usage credit access updated. Payment and consumed usage history remain recorded.');
    }
}
