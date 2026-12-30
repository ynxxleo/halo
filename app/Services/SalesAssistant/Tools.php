<?php

namespace App\Services\SalesAssistant;

use App\Models\Product;
use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\Knowledge;
use App\Models\SalesAssistant\Message;
use App\Models\SalesAssistant\Settings;
use App\Models\SalesAssistant\ToolExecution;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class Tools
{
    public function rules(): array
    {
        $product = ['product_id' => ['required', 'integer', 'min:1']];
        $order = ['order_id' => ['required', 'integer', 'min:1']];

        return [
            'get_business_information' => [], 'get_business_policies' => ['query' => ['required', 'string', 'max:200']],
            'search_products' => ['query' => ['required', 'string', 'max:200']], 'recommend_products' => ['query' => ['required', 'string', 'max:200']],
            'get_product_details' => $product, 'get_product_images' => $product, 'check_inventory' => $product, 'get_product_variants' => $product, 'get_product_price' => $product,
            'request_restock_notification' => $product,
            'create_cart' => [], 'get_cart' => [], 'add_to_cart' => array_merge($product, ['quantity' => ['required', 'integer', 'min:1', 'max:20']]),
            'remove_from_cart' => $product,
            'update_cart' => ['name' => ['nullable', 'string', 'max:120'], 'email' => ['nullable', 'email', 'max:200'], 'address' => ['nullable', 'string', 'max:600'],
                'method' => ['nullable', 'in:delivery,pickup,digital'], 'zone' => ['nullable', 'string', 'max:120']],
            'calculate_delivery_fee' => [], 'validate_delivery_address' => [], 'create_order' => [],
            'get_order_details' => $order, 'get_order_status' => $order, 'generate_payment_link' => $order, 'verify_payment' => $order,
            'generate_virtual_account' => [], 'request_human_assistance' => [], 'transfer_conversation_to_human' => [],
        ];
    }

    public function schemas(): array
    {
        $schemas = [];
        foreach ($this->rules() as $name => $rules) {
            $properties = [];
            foreach ($rules as $field => $checks) {
                $type = in_array('integer', $checks, true) ? 'integer' : 'string';
                $properties[$field] = ['type' => in_array('nullable', $checks, true) ? [$type, 'null'] : $type];
            }
            $schemas[] = ['type' => 'function', 'name' => $name, 'strict' => true, 'description' => match ($name) {
                'create_order' => 'Prepare an exact order summary and confirmation code. This does not create an order; only a later exact customer confirmation can do that.',
                'add_to_cart' => 'Set the total quantity for this product in the cart (not additive).',
                'generate_virtual_account' => 'Report virtual account capability; currently requires human assistance.',
                default => str_replace('_', ' ', $name),
            }, 'parameters' => ['type' => 'object', 'properties' => (object) $properties, 'required' => array_keys($properties), 'additionalProperties' => false]];
        }

        return $schemas;
    }

    public function execute(Conversation $c, Message $source, string $name, array $arguments): array
    {
        app(Access::class)->conversation($c);
        $rules = $this->rules();
        if (! isset($rules[$name]) || array_diff(array_keys($arguments), array_keys($rules[$name]))) {
            return ['error' => 'Tool or parameter is not permitted.'];
        }
        try {
            $arguments = Validator::make($arguments, $rules[$name])->validate();
        } catch (ValidationException) {
            return ['error' => 'Invalid tool parameters.'];
        }
        if ($source->conversation_id !== $c->id || $source->user_id !== $c->user_id) {
            return ['error' => 'Conversation context is invalid.'];
        }
        $key = hash('sha256', $source->id.':'.$name.':'.json_encode($arguments));
        $mutations = ['create_cart', 'add_to_cart', 'remove_from_cart', 'update_cart', 'create_order', 'generate_payment_link', 'request_restock_notification', 'request_human_assistance', 'transfer_conversation_to_human'];
        if (in_array($name, $mutations, true) && $log = ToolExecution::where('operation_key', $key)->where('user_id', $c->user_id)->first()) {
            return $log->result;
        }
        $commerce = app(Commerce::class);
        try {
            $fresh = $c->fresh();
            if ($fresh->mode !== 'ai' || $fresh->generation !== $c->generation || $fresh->worker_fence !== $c->worker_fence) {
                return ['error' => 'Human takeover or a newer worker is active.'];
            }
            if (in_array($name, ['generate_payment_link', 'verify_payment'])) {
                if ($name === 'generate_payment_link') {
                    $result = app(Payments::class)->generate($c, $arguments['order_id'], $source);
                } else {
                    $order = $commerce->order($c, $arguments['order_id']);
                    app(Inbox::class)->store($c->connection, ['sales_payment_reference' => $order->payment_reference, 'verification_trigger' => 'customer:'.$source->id]);
                    $result = ['status' => 'verification_queued', 'message' => 'Only a successful provider check can confirm payment. Watch for the backend confirmation.'];
                }
            } else {
                $result = DB::transaction(function () use ($c, $source, $name, $arguments, $commerce) {
                    $fresh = Conversation::whereKey($c->id)->lockForUpdate()->firstOrFail();
                    if ($fresh->mode !== 'ai' || $fresh->generation !== $c->generation || $fresh->worker_fence !== $c->worker_fence) {
                        return ['error' => 'Human takeover or a newer worker is active.'];
                    }
                    $productId = (int) ($arguments['product_id'] ?? 0);

                    return match ($name) {
                        'get_business_information' => $this->business($c),
                        'get_business_policies' => ($this->knowledge($c, $arguments['query']) ?: $this->human($c, $source)),
                        'search_products','recommend_products' => ['products' => $commerce->search($c, $arguments['query'])],
                        'get_product_images' => $this->images($c, $source, $commerce->product($c, $productId)),
                        'request_restock_notification' => app(Followups::class)->restock($c, $commerce->product($c, $productId), $source),
                        'get_product_details','check_inventory','get_product_variants','get_product_price' => $commerce->describe($commerce->product($c, $productId)),
                        'create_cart' => $commerce->startCart($c),'get_cart' => $commerce->summary($c),
                        'add_to_cart' => $commerce->setItem($c, $productId, $arguments['quantity']),
                        'remove_from_cart' => $commerce->setItem($c, $productId, 0),
                        'update_cart' => $commerce->updateDetails($c, array_filter($arguments, fn ($v) => $v !== null)),
                        'calculate_delivery_fee','validate_delivery_address' => $this->delivery($c),
                        'create_order' => $commerce->prepare($c, $source),
                        'get_order_details','get_order_status' => $this->order($c, $arguments['order_id']),
                        'generate_virtual_account' => ['available' => false, 'reason' => 'Dedicated virtual accounts are not configured in the existing payment infrastructure. Request merchant assistance.'],
                        'request_human_assistance','transfer_conversation_to_human' => $this->human($c, $source),
                        default => ['error' => 'Tool is unavailable.'],
                    };
                });
            }
        } catch (ValidationException $e) {
            $result = ['error' => collect($e->errors())->flatten()->first()];
        } catch (ModelNotFoundException) {
            $result = ['error' => 'The requested record is unavailable for this conversation.'];
        }
        ToolExecution::firstOrCreate(['operation_key' => $key], ['user_id' => $c->user_id, 'conversation_id' => $c->id, 'name' => $name, 'arguments_hash' => hash('sha256', json_encode($arguments)),
            'product_id' => ! isset($result['error']) && isset($arguments['product_id']) ? $arguments['product_id'] : null, 'result' => $result]);

        return $result;
    }

    public function business(Conversation $c): array
    {
        $profile = $c->merchant->profile;
        $settings = Settings::where('user_id', $c->user_id)->first();
        $hours = $settings?->business_hours;
        $open = null;
        if ($hours) {
            $time = now()->timezone($hours['timezone']);
            $clock = $time->format('H:i');
            $overnight = $hours['close'] < $hours['open'];
            $day = $overnight && $clock < $hours['close'] ? $time->copy()->subDay()->dayOfWeek : $time->dayOfWeek;
            $open = in_array($day, $hours['days'], true) && ($overnight ? ($clock >= $hours['open'] || $clock < $hours['close']) : ($clock >= $hours['open'] && $clock < $hours['close']));
        }

        return ['name' => $profile?->display_name ?? $c->merchant->name, 'description' => mb_substr((string) $profile?->bio, 0, 1500),
            'storefront' => $profile?->is_published ? route('shop', $profile->slug) : null,
            'business_hours' => $hours, 'team_open_now' => $open, 'business_address' => $settings?->business_address,
            'pickup_enabled' => $settings?->pickup_enabled, 'delivery_locations' => $settings?->delivery_rates,
            'knowledge' => $this->knowledge($c, '')];
    }

    public function knowledge(Conversation $c, string $query): array
    {
        $terms = collect(preg_split('/\s+/', trim($query)))->filter()->take(5);

        return Knowledge::where('user_id', $c->user_id)->when($terms->isNotEmpty(), fn ($q) => $q->where(function ($q) use ($terms) {
            foreach ($terms as $t) {
                $q->orWhere('title', 'like', '%'.addcslashes($t, '%_\\').'%')->orWhere('content', 'like', '%'.addcslashes($t, '%_\\').'%');
            }
        }))
            ->latest()->limit(5)->get()->map(fn ($k) => ['type' => $k->kind, 'title' => $k->title, 'content' => mb_substr((string) $k->content, 0, 1200)])->all();
    }

    private function delivery(Conversation $c): array
    {
        $cart = app(Commerce::class)->cart($c);
        $products = Product::where('user_id', $c->user_id)->whereIn('id', array_keys($cart->items ?? []))->get()->all();

        return ['shipping' => app(Commerce::class)->delivery($c, $products, $cart->details ?? []), 'currency' => 'NGN', 'address_validation' => 'Customer supplied address; geographic deliverability is not independently verified.'];
    }

    private function order(Conversation $c, int $id): array
    {
        $o = app(Commerce::class)->order($c, $id);

        return ['id' => $o->id, 'number' => $o->number, 'total' => (int) $o->total, 'currency' => $o->currency, 'payment_status' => $o->payment_status, 'status' => $o->status, 'fulfillment_status' => $o->fulfillment_status];
    }

    private function human(Conversation $c, Message $source): array
    {
        app(ConversationControl::class)->pause($c, 'assistant_escalation');

        return ['backend_reply' => app(CustomerMessages::class)->text($c, 'handoff_tool', source: $source)];
    }

    private function images(Conversation $c, Message $source, Product $product): array
    {
        $result = app(Commerce::class)->describe($product);
        if (! $result['image']) {
            return $result + ['image_sent' => false];
        }
        $url = url($result['image']);
        // Only an authoritative catalogue URL is used; the AI cannot supply a media URL.
        $metadata = ['product_image' => $url];
        if (parse_url($url, PHP_URL_SCHEME) !== 'https') {
            $metadata = [];
        }
        $message = app(Transport::class)->enqueue($c, $product->name."\n".$url, 'product-image:'.$source->id.':'.$product->id, 'ai', $metadata);
        $message->update(['type' => $metadata ? 'image' : 'text']);

        return $result + ['image_sent' => 'queued', 'text_fallback' => $url];
    }
}
