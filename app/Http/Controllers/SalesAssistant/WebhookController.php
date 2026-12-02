<?php

namespace App\Http\Controllers\SalesAssistant;

use App\Http\Controllers\Controller;
use App\Models\SalesAssistant\Connection;
use App\Services\SalesAssistant\Inbox;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function verify(Request $request)
    {
        $token = (string) config('sales_assistant.meta.verify_token');
        abort_unless(config('sales_assistant.enabled') && $token && $request->query('hub_mode') === 'subscribe'
            && hash_equals($token, (string) $request->query('hub_verify_token')), 403);

        return response((string) $request->query('hub_challenge'))->header('Content-Type', 'text/plain');
    }

    public function receive(Request $request, Inbox $inbox)
    {
        abort_unless(config('sales_assistant.enabled'), 404);
        abort_if(strlen($request->getContent()) > 1024 * 1024, 413);
        $secret = (string) config('sales_assistant.meta.app_secret');
        $signature = (string) $request->header('X-Hub-Signature-256');
        abort_unless($secret && hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), $signature), 403);
        $payload = json_decode($request->getContent(), true);
        abort_unless(is_array($payload) && ($payload['object'] ?? '') === 'whatsapp_business_account', 422);
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = (array) ($change['value'] ?? []);
                $value['_field'] = $change['field'] ?? 'messages';
                if (in_array($value['_field'], ['account_update', 'message_template_status_update', 'message_template_quality_update'], true)) {
                    $waba = (string) data_get($value, 'waba_info.waba_id', $entry['id'] ?? '');
                    foreach (Connection::where('provider', 'meta')->where('waba_id', $waba)->get() as $known) {
                        $inbox->store($known, $value);
                    }

                    continue;
                }
                $phone = data_get($value, 'metadata.phone_number_id');
                $connection = Connection::where('provider', 'meta')->where('phone_number_id', $phone)->where('waba_id', (string) ($entry['id'] ?? ''))->where('status', 'connected')->first();
                if ($connection) {
                    $inbox->store($connection, $value);
                }
            }
        }

        return response('EVENT_RECEIVED');
    }
}
