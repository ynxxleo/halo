<?php

namespace App\Services\SalesAssistant;

use App\Models\SalesAssistant\Conversation;
use App\Models\SalesAssistant\Message;

/** Backend text only. Tool results, stored fields and provider replies are never translated here. */
class CustomerMessages
{
    private const TEXT = [
        'details_saved' => ['Checkout details saved privately. Send CHECKOUT to review your order.', 'We don save your checkout details privately. Send CHECKOUT to check your order.'],
        'already_ordered' => ['This cart has already been ordered.', 'You don already place this order.'],
        'order_created' => ['Order :number created. Total: NGN :total. Payment is pending.', 'We don create order :number. Total: NGN :total. Payment never complete.'],
        'sim_order' => ['Simulated order :reference created. No real stock or balance changed.', 'We don create test order :reference. No real stock or balance change.'],
        'payment_verified' => ['Payment verified for :number. Total: NGN :total. Thank you.', 'We don verify payment for :number. Total: NGN :total. Thank you.'],
        'payment_review' => [' The merchant must review fulfilment because the original stock reservation expired.', ' The seller need check how to fulfil this order because the stock reservation don expire.'],
        'receipt' => ["\nReceipt (expires in 30 minutes): :url", "\nReceipt (e go expire in 30 minutes): :url"],
        'sim_paid' => ['Simulated payment verified for :reference. No real transaction or balance was changed.', 'We don verify test payment for :reference. No real transaction or balance change.'],
        'sim_payment' => ['Use the simulator Verified payment scenario. This is not a real payment request.', 'Use the Verified payment option for this test. This no be real payment request.'],
        'handoff_requested' => ['I’ve asked the merchant to help. I’m an AI assistant, and automated replies are paused.', 'I don ask the seller to help. Na AI assistant I be, and automatic replies don pause.'],
        'handoff' => ['The merchant has been asked to help. Automated responses are paused.', 'We don ask the seller to help. Automatic replies don pause.'],
        'handoff_inbox' => ['The merchant has been asked to help. Automated replies are paused.', 'We don ask the seller to help. Automatic replies don pause.'],
        'handoff_tool' => ['I’ve asked the merchant to help. Automated replies are paused for this conversation.', 'I don ask the seller to help. Automatic replies don pause for this conversation.'],
        'handoff_next' => ['The merchant will help with the next step. Automated responses are paused.', 'The seller go help with the next step. Automatic replies don pause.'],
        'unsafe' => ['I couldn’t process this request safely. The merchant has been asked to help.', 'I no fit process this request safely. We don ask the seller to help.'],
        'merchant_help' => [' The merchant can help.', ' The seller fit help.'],
        'payment_pending' => ['Payment is pending.', 'Payment never complete.'],
    ];

    private const ERRORS = [
        'This product price needs merchant assistance.' => 'The seller need help with this product price.',
        'This checkout currently supports NGN only. Ask the merchant for assistance.' => 'This checkout dey accept only NGN for now. Ask the seller to help.',
        'The requested quantity is unavailable.' => 'The quantity wey you ask for no dey available.',
        'A cart can contain up to 20 products.' => 'One cart fit hold up to 20 products.',
        'This order is already confirmed. Ask the merchant about changes.' => 'This order don confirm already. Ask the seller about any change.',
        'Automatic order processing is disabled. Ask the merchant to help.' => 'Automatic order processing no dey on. Ask the seller to help.',
        'Your cart is empty. Choose a product first.' => 'Your cart empty. Choose a product first.',
        'Provide your name and a valid email for the order receipt.' => 'Send your name and correct email address for the order receipt.',
        'Pickup is not configured. Ask the merchant for assistance.' => 'Pickup never ready for this store. Ask the seller to help.',
        'Provide a delivery address and select delivery or pickup.' => 'Send your delivery address and choose delivery or pickup.',
        'This delivery location needs a merchant quote. No fee has been assumed.' => 'The seller need give you delivery price for this location. We never add any fee.',
        'A current text or button confirmation is required.' => 'Send a new confirmation message or use the confirmation button.',
        'A matching customer confirmation event is required.' => 'The confirmation need match the one we send for this order.',
        'Order confirmation is unavailable.' => 'We no fit confirm this order now.',
        'That confirmation has expired or the cart changed. Request a new summary.' => 'That confirmation don expire or your cart don change. Ask for a new order summary.',
        'Request a new delivered order summary before confirming.' => 'Ask for a new order summary before you confirm.',
        'Order automation is disabled.' => 'Automatic orders no dey on.',
        'Monthly automated order allowance reached.' => 'Automatic orders don reach the limit for this month.',
        'Availability or price changed. Request a new order summary.' => 'The stock or price don change. Ask for a new order summary.',
        'Delivery pricing changed. Request a new summary.' => 'Delivery price don change. Ask for a new summary.',
        'Live payment integration is not enabled.' => 'Live payment no dey on for now.',
        'Automatic payment generation is disabled.' => 'Automatic payment links no dey on.',
        'Payment request is awaiting reconciliation. A second request has not been created.' => 'We still dey check the first payment request. We never create another one.',
        'Payment service could not provide a link. The merchant will check the existing reference before retrying.' => 'The payment service no fit provide a link. The seller go check the existing reference before trying again.',
    ];

    public function text(Conversation $conversation, string $key, array $values = [], ?Message $source = null): string
    {
        $locale = app(LanguagePolicy::class)->localeFor($conversation, $source);
        $template = self::TEXT[$key][$locale === 'pcm' ? 1 : 0] ?? throw new \InvalidArgumentException('Unknown customer message.');

        // strtr replaces the template placeholders once, never text inside inserted values.
        return strtr($template, collect($values)->mapWithKeys(fn ($value, $name) => [':'.$name => (string) $value])->all());
    }

    public function error(Conversation $conversation, string $english, ?Message $source = null): string
    {
        return app(LanguagePolicy::class)->localeFor($conversation, $source) === 'pcm'
            ? (self::ERRORS[$english] ?? 'Some details no correct. Check the request or ask the seller to help.')
            : $english;
    }

    public static function isCheckoutSummary(string $body): bool
    {
        return str_starts_with($body, 'Please review your order:') || str_starts_with($body, 'Abeg check your order:');
    }

    public function checkout(Conversation $conversation, array $summary, array $quote, array $details, ?Message $source = null): string
    {
        $pidgin = app(LanguagePolicy::class)->localeFor($conversation, $source) === 'pcm';
        $lines = collect($summary['items'])->map(fn ($item) => $item['name'].' × '.$item['quantity'].' — NGN '.number_format($item['total']))->join("\n");
        $subtotal = number_format($summary['subtotal']);
        $fee = number_format($quote['shipping']);
        $total = number_format($quote['total']);
        $method = $details['method'] ?? 'digital/service';
        $address = $details['address'] ?? ($pidgin ? 'No need' : 'Not required');

        return $pidgin
            ? "Abeg check your order:\n{$lines}\nSubtotal: NGN {$subtotal}\nDelivery: NGN {$fee}\nTotal: NGN {$total}\nCustomer: {$details['name']}\nReceipt email: {$details['email']}\nFulfilment: {$method}\nAddress: {$address}\n\nTo place this order, send this exact message:\nCONFIRM {$quote['code']}\nThis quote go expire in 15 minutes. We never confirm any payment."
            : "Please review your order:\n{$lines}\nSubtotal: NGN {$subtotal}\nDelivery: NGN {$fee}\nTotal: NGN {$total}\nCustomer: {$details['name']}\nReceipt email: {$details['email']}\nFulfilment: {$method}\nAddress: {$address}\n\nTo place this order, send exactly:\nCONFIRM {$quote['code']}\nThis quote expires in 15 minutes. No payment has been confirmed.";
    }
}
