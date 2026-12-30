<?php

namespace App\Http\Controllers\SalesAssistant;

use App\Http\Controllers\Controller;
use App\Jobs\SalesAssistant\ProcessConversation;
use App\Models\Order;
use App\Models\Product;
use App\Models\SalesAssistant\Cart;
use App\Models\SalesAssistant\Connection;
use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\Followup;
use App\Models\SalesAssistant\Knowledge;
use App\Models\SalesAssistant\Message;
use App\Models\SalesAssistant\RestockSubscription;
use App\Models\SalesAssistant\Settings;
use App\Models\SalesAssistant\Template;
use App\Models\SalesAssistant\ToolExecution;
use App\Models\SalesAssistant\Usage;
use App\Models\SalesAssistant\UsagePurchase;
use App\Models\SalesAssistant\WebhookEvent;
use App\Models\User;
use App\Services\SalesAssistant\Access;
use App\Services\SalesAssistant\Analytics;
use App\Services\SalesAssistant\Connections;
use App\Services\SalesAssistant\ConversationControl;
use App\Services\SalesAssistant\Inbox;
use App\Services\SalesAssistant\Payments;
use App\Services\SalesAssistant\Providers\ProviderFailure;
use App\Services\SalesAssistant\Transport;
use App\Services\SalesAssistant\UsagePurchases;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class DashboardController extends Controller
{
    private function merchant(Request $r): User
    {
        app(Access::class)->merchant($r->user());

        return $r->user();
    }

    private function conversation(Request $r, int $id): Conversation
    {
        return Conversation::where('user_id', $this->merchant($r)->id)->findOrFail($id);
    }

    private function connection(Request $r): Connection
    {
        return Connection::where('user_id', $this->merchant($r)->id)->findOrFail($r->integer('connection_id'));
    }

    private function dispatch(Conversation $c): void
    {
        ProcessConversation::dispatch($c->id)->onConnection(config('sales_assistant.queue_connection'))->onQueue(config('sales_assistant.queue'));
    }

    public function index(Request $r)
    {
        $user = $this->merchant($r);
        $section = $r->string('section', 'overview')->toString();
        abort_unless(in_array($section, ['overview', 'connection', 'conversations', 'settings', 'knowledge', 'analytics', 'simulator']), 404);
        if ($section === 'simulator') {
            abort_unless(app(Access::class)->simulatorEnabled(), 404);
        }
        if ($section === 'analytics' && ! app(Access::class)->simulatorEnabled()) {
            abort_unless(app(Access::class)->entitled($user, 'whatsapp_analytics'), 403);
        }
        $query = Conversation::where('user_id', $user->id)->with('connection');
        $q = mb_substr(trim((string) $r->query('q')), 0, 100);
        if ($q) {
            $query->where(fn ($x) => $x->where('customer_key', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('customer_name', 'like', '%'.addcslashes($q, '%_\\').'%'));
        }
        if (in_array($r->query('filter'), ['ai', 'human'])) {
            $query->where('mode', $r->query('filter'));
        }
        if ($r->query('filter') === 'unread') {
            $query->where('unread', true);
        }
        $selected = $r->integer('conversation') ? $this->conversation($r, $r->integer('conversation')) : null;
        if ($selected) {
            $selected->update(['unread' => false]);
        }
        $connections = Connection::where('user_id', $user->id)->orderByRaw("CASE WHEN provider='meta' THEN 0 ELSE 1 END")->get();
        $liveIds = Conversation::where('user_id', $user->id)->whereHas('connection', fn ($q) => $q->where('provider', 'meta'))->pluck('id');
        $liveMessages = Message::whereIn('conversation_id', $liveIds);
        $orders = Order::where('seller_id', $user->id)->where('metadata->source', 'whatsapp_ai');
        $usage = Usage::where('user_id', $user->id)->where('created_at', '>=', now()->startOfMonth());
        $metrics = ['conversations' => $liveIds->count(), 'enquiries' => (clone $liveMessages)->where('direction', 'inbound')->count(),
            'orders' => (clone $orders)->count(), 'revenue' => (int) (clone $orders)->where('payment_status', 'paid')->sum('total'),
            'pending' => (clone $orders)->where('payment_status', '!=', 'paid')->count(),
            'attention' => Conversation::whereIn('id', $liveIds)->where('mode', 'human')->count(),
            'requests' => (int) (clone $usage)->sum('requests'), 'input_tokens' => (int) (clone $usage)->sum('input_tokens'), 'output_tokens' => (int) (clone $usage)->sum('output_tokens'),
            'responses' => (clone $usage)->where('kind', 'ai')->distinct()->count('response_key'),
            'cost_usd' => (clone $usage)->whereNotNull('cost_usd')->sum('cost_usd'),
            'unknown_sends' => (clone $liveMessages)->where('status', 'unknown')->count(),
            'conversion' => $liveIds->count() ? round(Cart::whereIn('conversation_id', $liveIds)->whereHas('order', fn ($q) => $q->where('payment_status', 'paid'))->distinct()->count('conversation_id') / $liveIds->count() * 100, 1) : 0,
            'abandoned' => Cart::where('user_id', $user->id)->whereIn('conversation_id', $liveIds)->where('status', '!=', 'ordered')->where('updated_at', '<', now()->subDay())->count(),
        ];
        $daily = Conversation::whereIn('id', $liveIds)->where('created_at', '>=', now()->subDays(29))->get(['created_at'])->groupBy(fn ($c) => $c->created_at->toDateString())->map->count()->sortKeys()->all();
        $analytics = $section === 'analytics' ? app(Analytics::class)->merchant($user) : [];

        return view('pages.whatsapp-ai', [
            'section' => $section, 'settings' => Settings::firstOrCreate(['user_id' => $user->id]), 'connection' => $connections->first(), 'connections' => $connections,
            'conversations' => $query->latest('updated_at')->paginate(20)->withQueryString(), 'selected' => $selected,
            'messages' => $selected ? $selected->messages()->latest('id')->limit(100)->get()->reverse() : collect(),
            'knowledge' => Knowledge::where('user_id', $user->id)->latest()->get(), 'templates' => Template::where('user_id', $user->id)->get(),
            'metrics' => $metrics, 'daily' => $daily, 'analytics' => $analytics, 'products' => Product::where('user_id', $user->id)->where('is_active', true)->get(),
            'simulatorEnabled' => app(Access::class)->simulatorEnabled(), 'usageLimit' => app(Access::class)->limit($user, 'responses'),
            'cart' => $selected ? Cart::where('conversation_id', $selected->id)->latest('id')->first() : null,
            'followups' => $selected ? Followup::where('conversation_id', $selected->id)->latest()->limit(10)->get() : collect(),
            'usagePackages' => app(UsagePurchases::class)->packages(),
            'usagePurchases' => UsagePurchase::where('user_id', $user->id)->latest()->limit(10)->get(),
            'canPurchaseUsage' => app(Access::class)->entitled($user, 'whatsapp_ai') && app(UsagePurchases::class)->mode() !== null,
        ]);
    }

    public function buyUsage(Request $r, UsagePurchases $service)
    {
        $user = $this->merchant($r);
        $data = $r->validate(['package' => 'required|string|max:40', 'request_key' => 'required|uuid']);
        $purchase = $service->initialize($user, $data['package'], $data['request_key']);
        if ($purchase->status === 'pending' && $purchase->payment_url) {
            return redirect()->away($purchase->payment_url);
        }

        return back()->with('status', $purchase->status === 'paid' ? 'Usage credits are already active.' : 'Payment initialization needs reconciliation. Use Verify on the existing reference before creating another purchase.');
    }

    public function verifyUsage(Request $r, int $id, UsagePurchases $service)
    {
        $purchase = UsagePurchase::where('user_id', $this->merchant($r)->id)->findOrFail($id);
        $service->requestVerification($purchase);

        return back()->with('status', 'Usage purchase verification queued.');
    }

    public function connect(Request $r, Connections $service)
    {
        $user = $this->merchant($r);
        $data = $r->validate(['provider' => 'required|in:mock,meta', 'display_phone' => 'nullable|string|max:64', 'code' => 'required_if:provider,meta|string|max:2000',
            'waba_id' => 'required_if:provider,meta|regex:/^\d{1,100}$/', 'phone_number_id' => 'required_if:provider,meta|regex:/^\d{1,100}$/', 'pin' => 'nullable|digits:6', 'nonce' => 'required_if:provider,meta|string|max:100']);
        if ($data['provider'] === 'mock') {
            $service->mock($user, $data['display_phone'] ?? null);
        } else {
            $nonce = $r->session()->pull('sales.signup.nonce');
            $expiry = $r->session()->pull('sales.signup.expiry');
            abort_unless($nonce && $expiry > now()->timestamp && hash_equals($nonce, $data['nonce']), 419);
            try {
                $service->exchange($user, $data);
            } catch (ProviderFailure $e) {
                return response()->json(['error' => $e->reason], 422);
            }
        }

        return $r->expectsJson() ? response()->json(['status' => 'Connection setup queued.']) : back()->with('status', 'Mock WhatsApp connected. Enable the assistant in AI settings, then open Simulator.');
    }

    public function signup(Request $r)
    {
        $this->merchant($r);
        abort_unless(config('sales_assistant.whatsapp_provider') === 'meta', 403);
        $nonce = bin2hex(random_bytes(24));
        $r->session()->put(['sales.signup.nonce' => $nonce, 'sales.signup.expiry' => now()->addMinutes(10)->timestamp]);

        return response()->json(['nonce' => $nonce]);
    }

    public function disconnect(Request $r, Connections $service)
    {
        $service->disconnect($this->connection($r));

        return back()->with('status', 'WhatsApp disconnected. Reconnect through Meta to authorize it again.');
    }

    public function health(Request $r, Transport $transport)
    {
        $c = $this->connection($r);
        try {
            $data = $transport->provider($c)->health($c);
            $c->update($data + ['last_checked_at' => now(), 'error_code' => null]);
        } catch (\Throwable) {
            $c->update(['status' => 'error', 'error_code' => 'health_check_failed', 'last_checked_at' => now()]);
        }

        return back()->with('status', 'Connection health checked.');
    }

    public function settings(Request $r)
    {
        $user = $this->merchant($r);
        $rules = ['name' => 'required|string|max:80', 'tone' => 'required|in:professional,friendly,casual,luxury,pidgin', 'response_length' => 'required|in:short,medium,long',
            'language_preference' => 'sometimes|required|string|in:en,pcm,auto',
            'instructions' => 'nullable|string|max:3000', 'greeting' => 'nullable|string|max:1000', 'away_message' => 'nullable|string|max:1000', 'escalation' => 'nullable|string|max:1000', 'resume_minutes' => 'required|integer|min:0|max:10080',
            'business_address' => 'nullable|string|max:600', 'hours_timezone' => 'nullable|timezone', 'hours_open' => 'nullable|date_format:H:i', 'hours_close' => 'nullable|date_format:H:i', 'hours_days' => 'nullable|array', 'hours_days.*' => 'integer|between:0,6',
            'delivery_rates' => 'nullable|array|max:20', 'delivery_rates.*.zone' => 'nullable|string|max:120', 'delivery_rates.*.fee' => 'nullable|integer|min:0|max:1000000'];
        foreach (['enabled', 'emojis', 'voice_enabled', 'images_enabled', 'auto_orders', 'auto_payments', 'pickup_enabled'] as $flag) {
            $rules[$flag] = 'required|boolean';
        }
        $rules['followup_rules'] = 'nullable|array';
        foreach (['abandoned_cart', 'pending_payment', 'order_confirmation', 'delivery_update', 'completion', 'feedback', 'restock'] as $kind) {
            $rules['followup_rules.'.$kind.'.enabled'] = 'nullable|boolean';
            $rules['followup_rules.'.$kind.'.template_id'] = 'nullable|integer|min:1';
            $rules['followup_rules.'.$kind.'.delay_hours'] = 'nullable|integer|min:1|max:720';
        }
        $data = $r->validate($rules);
        foreach ($data['followup_rules'] ?? [] as $rule) {
            if (data_get($rule, 'enabled')) {
                $template = Template::where('user_id', $user->id)->where('status', 'APPROVED')->whereKey(data_get($rule, 'template_id'))->first();
                abort_unless($template?->supportsStaticText(), 422, 'Select an approved static text template for each enabled follow-up.');
            }
        }
        $rates = collect($data['delivery_rates'] ?? [])->filter(fn ($rate) => filled($rate['zone'] ?? null))->values()->all();
        foreach ($rates as $rate) {
            abort_unless(isset($rate['fee']), 422, 'Each delivery location needs a fee.');
        }
        $data['delivery_rates'] = $rates;
        $data['business_hours'] = ($data['hours_open'] ?? null) && ($data['hours_close'] ?? null) ? ['timezone' => $data['hours_timezone'] ?? 'Africa/Lagos', 'days' => array_map('intval', $data['hours_days'] ?? []), 'open' => $data['hours_open'], 'close' => $data['hours_close']] : null;
        foreach (['hours_timezone', 'hours_open', 'hours_close', 'hours_days'] as $key) {
            unset($data[$key]);
        }
        Settings::updateOrCreate(['user_id' => $user->id], $data);
        if (! $data['enabled']) {
            Conversation::where('user_id', $user->id)->increment('generation');
            Message::where('user_id', $user->id)->where('actor', 'ai')->where('status', 'queued')->update(['status' => 'cancelled', 'error_code' => 'assistant_disabled']);
        }

        return back()->with('status', 'Assistant settings saved.');
    }

    public function knowledge(Request $r)
    {
        $user = $this->merchant($r);
        $data = $r->validate(['kind' => 'required|in:faq,policy,delivery,hours,instruction,document', 'title' => 'required|string|max:160', 'content' => 'nullable|string|max:20000', 'file' => 'nullable|file|mimetypes:text/plain|max:64']);
        $file = $r->file('file');
        unset($data['file']);
        if ($file) {
            abort_unless(strtolower($file->getClientOriginalExtension()) === 'txt', 422, 'Upload a plain text .txt document.');
            $content = file_get_contents($file->getRealPath());
            abort_unless(mb_check_encoding($content, 'UTF-8') && ! str_contains($content, "\0"), 422, 'Use UTF-8 plain text.');
            $data['content'] = $content;
            $data['document_path'] = $file->store('sales/'.$user->id.'/knowledge', 'local');
            $data['mime'] = 'text/plain';
        }
        abort_unless(filled($data['content'] ?? null), 422, 'Add content or upload a text document.');
        Knowledge::create($data + ['user_id' => $user->id]);

        return back()->with('status', 'Business knowledge added.');
    }

    public function deleteKnowledge(Request $r, int $id)
    {
        $k = Knowledge::where('user_id', $this->merchant($r)->id)->findOrFail($id);
        if ($k->document_path) {
            Storage::disk('local')->delete($k->document_path);
        }$k->delete();

        return back()->with('status', 'Knowledge entry removed.');
    }

    public function reply(Request $r, int $id, Transport $transport)
    {
        $c = $this->conversation($r, $id);
        app(Access::class)->conversation($c);
        $data = $r->validate(['content' => 'required|string|max:4000', 'reply_key' => 'required|uuid']);
        abort_unless($c->windowOpen() && ! $c->opted_out, 422, 'The messaging window is closed or the customer opted out.');
        app(ConversationControl::class)->pause($c, 'manual_reply', $r->user()->id);
        $c->refresh();
        $transport->enqueue($c, $data['content'], 'manual:'.$c->id.':'.$data['reply_key'], 'human');
        $this->dispatch($c);

        return back()->with('status', 'Reply queued; AI is paused.');
    }

    public function takeover(Request $r, int $id)
    {
        $c = $this->conversation($r, $id);
        $data = $r->validate(['mode' => 'required|in:ai,human']);
        if ($data['mode'] === 'human') {
            app(ConversationControl::class)->pause($c, 'manual', $r->user()->id);
        } else {
            app(ConversationControl::class)->resume($c);
        }

        return back()->with('status', $data['mode'] === 'human' ? 'AI paused for this conversation.' : 'AI resumes for future customer messages.');
    }

    public function simulate(Request $r, Connections $connections, Inbox $inbox)
    {
        $user = $this->merchant($r);
        abort_unless(app(Access::class)->simulatorEnabled(), 404);
        $data = $r->validate(['content' => 'required|string|max:4000', 'customer_key' => 'required|regex:/^[A-Za-z0-9._:+-]{3,128}$/',
            'scenario' => 'required|in:message,duplicate,failure,expired,payment,image,audio', 'conversation_id' => 'nullable|integer']);
        $conn = $connections->mock($user);
        $scenario = $data['scenario'];
        if (! empty($data['conversation_id'])) {
            $c = $this->conversation($r, $data['conversation_id']);
            abort_unless($c->connection_id === $conn->id, 403);
            $data['customer_key'] = $c->customer_key;
        }
        $c = Conversation::firstOrCreate(['connection_id' => $conn->id, 'customer_key' => $data['customer_key']], ['user_id' => $user->id]);
        if ($scenario === 'payment') {
            app(Payments::class)->simulatePaid($c);
            $this->dispatch($c);
        } elseif ($scenario === 'expired') {
            $c->update(['last_customer_at' => now()->subHours(25)]);
            $out = app(Transport::class)->enqueue($c, $data['content'], 'expired:'.str()->uuid(), 'human');
            $this->dispatch($c);
        } else {
            $message = ['id' => 'sim.'.str()->uuid(), 'from' => $data['customer_key'], 'timestamp' => now()->timestamp, 'type' => 'text', 'text' => ['body' => $scenario === 'failure' ? '[simulate-failure]' : $data['content']]];
            if (in_array($scenario, ['image', 'audio'])) {
                $message['type'] = $scenario;
                $message[$scenario] = ['fixture' => $scenario === 'audio' ? 'voice-enquiry' : 'image-enquiry'];
            }
            $value = ['metadata' => ['phone_number_id' => $conn->phone_number_id], 'messages' => [$message]];
            $event = $inbox->store($conn, $value);
            if ($scenario === 'duplicate') {
                $inbox->store($conn, $value);
            }
            if ($scenario === 'failure') {
                $out = app(Transport::class)->enqueue($c, '[simulate-failure]', 'failure:'.$event->id, 'human');
                $this->dispatch($c);
            }
        }

        return redirect()->route('sales.index', ['section' => 'conversations', 'conversation' => $c->id])->with('status', 'Simulation queued. Run the short worker or wait for staging cron, then refresh the inbox.');
    }

    public function syncTemplates(Request $r, Transport $transport)
    {
        $c = $this->connection($r);
        app(Access::class)->connection($c);
        try {
            foreach ($transport->provider($c)->templates($c) as $t) {
                Template::updateOrCreate(['connection_id' => $c->id, 'name' => $t['name'], 'language' => $t['language']],
                    ['user_id' => $c->user_id, 'provider_id' => $t['id'] ?? null, 'category' => $t['category'] ?? 'UNKNOWN', 'status' => $t['status'], 'components' => $t['components'] ?? []]);
            }
        } catch (\Throwable) {
            return back()->withErrors(['templates' => 'Template sync failed. Check connection health.']);
        }

        return back()->with('status', 'Templates synchronized from Meta. Create and edit templates in WhatsApp Manager.');
    }

    public function followup(Request $r, int $id)
    {
        $c = $this->conversation($r, $id);
        app(Access::class)->conversation($c);
        $data = $r->validate(['template_id' => 'required|integer', 'kind' => 'required|in:abandoned_cart,pending_payment,order_confirmation,delivery_update,completion,feedback,restock', 'due_at' => 'required|date|after:now']);
        $template = Template::where('user_id', $c->user_id)->where('connection_id', $c->connection_id)->where('status', 'APPROVED')->findOrFail($data['template_id']);
        abort_unless($c->followup_consent && ! $c->opted_out, 422, 'Customer must explicitly opt in before follow-ups.');
        abort_unless($template->supportsStaticText(), 422, 'Use an approved text template without variable fields or dynamic buttons.');
        Followup::create($data + ['user_id' => $c->user_id, 'conversation_id' => $c->id, 'dedup_key' => 'followup:'.$c->id.':'.$data['kind'].':'.now()->toDateString()]);

        return back()->with('status', 'Follow-up scheduled; consent and frequency will be checked again before sending.');
    }

    public function export(Request $r, int $id)
    {
        $c = $this->conversation($r, $id);

        return response()->streamDownload(function () use ($c) {
            echo json_encode(['customer' => $c->customer_key, 'consent' => $c->followup_consent, 'messages' => $c->messages()->orderBy('id')->get(['direction', 'actor', 'body', 'status', 'created_at'])], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        }, 'mygee-conversation-'.$c->id.'.json', ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store']);
    }

    public function delete(Request $r, int $id)
    {
        $c = $this->conversation($r, $id);
        app(ConversationControl::class)->pause($c, 'deletion');
        foreach ($c->messages()->get() as $m) {
            if ($path = data_get($m->metadata, 'private_path')) {
                Storage::disk(config('sales_assistant.media_disk'))->delete($path);
            }
        }
        // Keep the minimal order binding for late payment reconciliation; erase customer content.
        $aliasHashes = DB::table('sales_customer_aliases')->where('conversation_id', $c->id)->pluck('alias_hash')->all();
        $aliasHashes[] = hash_hmac('sha256', $c->customer_key, (string) config('app.key'));
        DB::transaction(function () use ($c) {
            $c->messages()->delete();
            ToolExecution::where('conversation_id', $c->id)->delete();
            Followup::where('conversation_id', $c->id)->delete();
            DB::table('sales_customer_aliases')->where('conversation_id', $c->id)->delete();
            RestockSubscription::where('conversation_id', $c->id)->delete();
            Cart::where('conversation_id', $c->id)->get()->each(fn ($cart) => $cart->update(['details' => null, 'quote' => null]));
            $c->update(['customer_key' => 'deleted:'.str()->uuid(), 'customer_name' => 'Deleted customer', 'last_customer_at' => null, 'opted_out' => true, 'followup_consent' => false]);
        });
        WebhookEvent::where('connection_id', $c->connection_id)->chunkById(100, function ($events) use ($aliasHashes) {
            foreach ($events as $event) {
                $payload = $event->payload;
                $matches = function ($entry) use ($aliasHashes) {
                    $keys = array_filter([$entry['from'] ?? null, $entry['from_user_id'] ?? null, $entry['to'] ?? null, $entry['to_user_id'] ?? null, $entry['wa_id'] ?? null, $entry['user_id'] ?? null, data_get($entry, 'context.user_id'), data_get($entry, 'context.wa_id')]);
                    foreach ($keys as $key) {
                        if (is_scalar($key) && in_array(hash_hmac('sha256', (string) $key, (string) config('app.key')), $aliasHashes, true)) {
                            return true;
                        }
                    }

                    return false;
                };
                foreach (['messages', 'message_echoes', 'contacts'] as $key) {
                    if (isset($payload[$key])) {
                        $payload[$key] = array_values(array_filter($payload[$key], fn ($entry) => ! $matches($entry)));
                    }
                }
                foreach ($payload['history'] ?? [] as $index => $chunk) {
                    $payload['history'][$index]['threads'] = array_values(array_filter($chunk['threads'] ?? [], fn ($thread) => ! $matches($thread)));
                }
                $event->update(['payload' => $payload]);
            }
        });

        return redirect()->route('sales.index', ['section' => 'conversations'])->with('status', 'Conversation content and stored media erased. Minimal financial associations remain for payment reconciliation.');
    }
}
