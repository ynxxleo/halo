<section class="metric-grid" aria-label="Live WhatsApp activity">
@foreach(['conversations'=>'Conversations','enquiries'=>'Customer messages','orders'=>'Orders created','attention'=>'Need attention'] as $key=>$label)
<article class="card metric"><b>{{ $label }}</b><strong>{{ number_format($metrics[$key]) }}</strong><small>Live WhatsApp activity</small></article>
@endforeach
</section>
<div class="wa-columns">
    <section class="card"><div class="wa-card-head"><h3>Your sales assistant</h3><span class="status-pill">{{ $settings->enabled?'Enabled':'Paused' }}</span></div>
        <dl class="wa-details"><div><dt>Name</dt><dd>{{ $settings->name }}</dd></div><div><dt>Connection</dt><dd>{{ $connection?->display_phone ?: 'Not connected' }} · {{ $connection?->status ?: 'offline' }}</dd></div><div><dt>Catalogue</dt><dd>{{ $products->count() }} active products</dd></div><div><dt>Knowledge library</dt><dd>{{ $knowledge->count() }} entries</dd></div></dl>
        <p>Start with your business information, choose how MyGee should respond, and test a conversation before turning on live messaging.</p>
        <div class="wa-actions"><a class="primary-btn" href="{{ route('sales.index',['section'=>'conversations']) }}">Open inbox</a><a class="ghost-btn" href="{{ route('sales.index',['section'=>'settings']) }}">Configure assistant</a></div>
    </section>
    <section class="card"><h3>This month’s AI usage</h3><div class="wa-usage"><strong>{{ number_format($metrics['responses']) }}</strong><span>of {{ number_format($usageLimit) }} responses</span></div><progress max="{{ max(1,$usageLimit) }}" value="{{ min($usageLimit,$metrics['responses']) }}" aria-label="Monthly response usage"></progress>
        @if($usageLimit > 0 && $metrics['responses'] >= $usageLimit * 0.8)<p class="wa-notice" role="status">You have used {{ round($metrics['responses'] / $usageLimit * 100) }}% of this month’s AI response allowance.</p>@endif
        <dl class="wa-details"><div><dt>Input / output tokens</dt><dd>{{ number_format($metrics['input_tokens']) }} / {{ number_format($metrics['output_tokens']) }}</dd></div><div><dt>Pending payments</dt><dd>{{ $metrics['pending'] }}</dd></div><div><dt>Verified sales revenue</dt><dd>₦{{ number_format($metrics['revenue']) }}</dd></div></dl>
        <small>Usage includes test requests. Sales metrics include live connections only. Test purchases never affect merchant balances.</small>
    </section>
</div>

@if($canPurchaseUsage && $usagePackages)
<section class="card"><h3>Additional monthly usage</h3><p>Credits expire at the start of the next calendar month after payment verification. Your plan access and platform spending controls still apply.</p><div class="wa-columns">@foreach($usagePackages as $key=>$package)<form method="POST" action="{{ route('sales.usage.buy') }}">@csrf<input type="hidden" name="package" value="{{ $key }}"><input type="hidden" name="request_key" value="{{ str()->uuid() }}"><h4>{{ $package['name'] }} · ₦{{ number_format($package['amount']) }}</h4><p>@foreach($package['credits'] as $kind=>$amount)@if($amount){{ number_format($amount) }} {{ $kind }}{{ !$loop->last?' · ':'' }}@endif @endforeach</p><button class="ghost-btn">Buy usage</button></form>@endforeach</div></section>
@endif
@if($usagePurchases->isNotEmpty())<section class="card"><h3>Usage purchases</h3><table class="table"><thead><tr><th>Package</th><th>Status</th><th>Expires</th><th>Verification</th></tr></thead><tbody>@foreach($usagePurchases as $purchase)<tr><td>{{ $purchase->name }} · ₦{{ number_format($purchase->amount) }}<small>{{ $purchase->provider_mode }} mode</small></td><td>{{ $purchase->status }}{{ $purchase->held_at?' · credits held for review':'' }}<small>{{ $purchase->error_code }}</small></td><td>{{ $purchase->expires_at?->format('j M Y H:i') ?: '—' }}</td><td>@if($purchase->status!=='paid')<form method="POST" action="{{ route('sales.usage.verify',$purchase->id) }}">@csrf<button class="ghost-btn">Verify existing reference</button></form>@else Verified @endif</td></tr>@endforeach</tbody></table></section>@endif
