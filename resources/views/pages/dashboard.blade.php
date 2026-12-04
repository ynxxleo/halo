@extends('layouts.dashboard')
@section('title','Dashboard') @section('heading','Overview')
@section('actions')
@if($user->profile->is_published)<span class="status-dot"></span><small>Live</small><a class="ghost-btn" target="_blank" href="{{ route('profile.show',$user->profile->slug) }}">View page ↗</a>@endif
<a class="primary-btn purple" href="{{ route('halo-ai') }}">✦ Ask MyGee AI</a>
@endsection
@section('content')
<div class="page-heading"><div><h2>Welcome back, {{ strtok($user->name,' ') }}.</h2><p>Live performance data from your MyGee workspace.</p></div><a class="primary-btn" href="{{ route('links') }}">Manage links</a></div>
<article class="card dashboard-halo-link"><div class="dashboard-halo-link-copy"><span class="activity-icon">↗</span><div><div class="dashboard-halo-link-label"><b>Your MyGee link</b><span class="status-pill {{ $user->profile->is_published?'':'draft-pill' }}">{{ $user->profile->is_published?'Live':'Not published' }}</span></div><a href="{{ $user->profile->is_published?route('profile.show',$user->profile->slug):route('review') }}" {{ $user->profile->is_published?'target=_blank':'' }}>{{ route('profile.show',$user->profile->slug) }}</a><small>This address stays with your account and updates whenever you change your page.</small></div></div><div class="dashboard-halo-link-actions"><button class="ghost-btn" type="button" data-copy-url="{{ route('profile.show',$user->profile->slug) }}">Copy link</button>@if($user->profile->is_published)<a class="primary-btn purple" target="_blank" href="{{ route('profile.show',$user->profile->slug) }}">View MyGee ↗</a>@else<a class="primary-btn purple" href="{{ route('review') }}">Review and publish ↗</a>@endif</div></article>
<section class="metric-grid">
<article class="card metric"><b>Total views</b><strong>{{ number_format($views) }}</strong><span>Public profile views</span></article>
<article class="card metric"><b>Link clicks</b><strong>{{ number_format($clicks) }}</strong><span>Across all links</span></article>
<article class="card metric"><b>Click rate</b><strong>{{ $clickRate }}%</strong><span>Clicks per page view</span></article>
<article class="card metric"><b>Subscribers</b><strong>{{ number_format($subscriberCount) }}</strong><span>Active audience records</span></article>
</section>
@if($card=$user->cards->first())
<article class="card" style="margin-top:18px;display:flex;align-items:center;gap:20px"><span class="activity-icon">)))</span><div><b>Contactless card: {{ ucfirst($card->status) }}</b><p>{{ number_format($card->tap_count) }} lifetime taps · {{ $card->order_number }}</p></div><a class="ghost-btn" style="margin-left:auto" href="{{ route('card.manage') }}">Manage card ↗</a></article>
@endif
<section class="dash-grid">
<article class="card"><div class="card-head"><h3>Your content</h3></div><div class="activity-list">
<div class="activity"><span class="activity-icon">↗</span><div><p><b>{{ $user->profile->links->count() }} links</b></p><small>{{ $user->profile->links->where('is_active',true)->count() }} currently active</small></div></div>
<div class="activity"><span class="activity-icon">▣</span><div><p><b>{{ $user->products->count() }} products</b></p><small>{{ $user->products->where('is_active',true)->count() }} available in your store</small></div></div>
</div></article>
<article class="card"><div class="card-head"><h3>Recent orders</h3><a href="{{ route('commerce') }}">See all</a></div>
@forelse($recentOrders as $order)<div class="activity"><div><p><b>{{ $order->number }}</b> · ₦{{ number_format($order->total) }}</p><small>{{ $order->email }} · {{ ucfirst($order->payment_status) }}</small></div></div>@empty<div class="empty-state"><p>No orders yet.</p></div>@endforelse
</article></section>
@endsection
