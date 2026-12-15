@extends('layouts.workspace')
@section('content')
@include('partials.dashboard-assistant')
<section class="workspace-metrics" aria-label="Your account at a glance">
    @foreach([
        ['Total views', number_format($views), 'Public profile views', 'views'],
        ['Link clicks', number_format($clicks), 'Across your page', 'clicks'],
        ['Click rate', $clickRate.'%', 'Clicks per page view', 'analytics'],
        ['Subscribers', number_format($subscriberCount), 'Audience contacts', 'audience'],
    ] as [$label, $value, $description, $glyph])
        <article class="workspace-metric"><div><span>{{ $label }}</span>@include('partials.workspace-icon', ['icon' => $glyph])</div><strong>{{ $value }}</strong><small>{{ $description }}</small></article>
    @endforeach
</section>
<div class="workspace-section-heading"><h2>Your world, at a glance.</h2><a href="{{ route('appearance') }}">Make it yours @include('partials.workspace-icon', ['icon' => 'external'])</a></div>
<section class="workspace-cards" aria-label="Your MyGee workspace">
    <article class="workspace-card workspace-profile-card">
        <div class="workspace-card-heading"><h3>Your MyGee link</h3><span class="workspace-status {{ $user->profile->is_published ? 'is-live' : '' }}">{{ $user->profile->is_published ? 'Live' : 'Not published' }}</span></div>
        <div class="workspace-profile-preview" aria-hidden="true">
            <div class="workspace-preview-orbit"></div>
            <div class="workspace-mini-page">
                <span class="workspace-preview-avatar">@if($user->profile->avatar_path)<img src="{{ Storage::url($user->profile->avatar_path) }}" alt="">@else{{ mb_strtoupper(mb_substr($user->profile->display_name, 0, 1)) }}@endif</span>
                <b>{{ $user->profile->display_name }}</b>
                <p>{{ Str::limit($user->profile->bio ?: 'Your next connection starts here.', 85) }}</p>
                @forelse($user->profile->links->where('is_active', true)->take(2) as $link)<span class="workspace-preview-link">{{ $link->title }} <span>↗</span></span>@empty<span class="workspace-preview-link">A home for everything you do <span>↗</span></span>@endforelse
                <small>MyGee by Contactless</small>
            </div>
        </div>
        <div class="workspace-profile-url"><a href="{{ $user->profile->is_published ? route('profile.show', $user->profile->slug) : route('review') }}" @if($user->profile->is_published) target="_blank" rel="noopener" @endif>{{ route('profile.show', $user->profile->slug) }}</a><button type="button" data-copy-url="{{ route('profile.show', $user->profile->slug) }}" aria-label="Copy your MyGee link" title="Copy link">@include('partials.workspace-icon', ['icon' => 'copy'])</button></div>
        <a class="workspace-button workspace-button-white" href="{{ $user->profile->is_published ? route('profile.show', $user->profile->slug) : route('review') }}" @if($user->profile->is_published) target="_blank" rel="noopener" @endif>{{ $user->profile->is_published ? 'View MyGee' : 'Review and publish' }} @include('partials.workspace-icon', ['icon' => 'external'])</a>
    </article>
    <article class="workspace-card workspace-create-card">
        <div class="workspace-card-heading"><h3>Make your next move</h3>@include('partials.workspace-icon', ['icon' => 'ai'])</div>
        <h2>A little idea.<br>A whole new possibility.</h2>
        <p>Your page and business are always a work in progress. Make something good today.</p>
        <div class="workspace-content-counts"><div><strong>{{ $user->profile->links->count() }}</strong><span>links<span>{{ $user->profile->links->where('is_active', true)->count() }} active</span></span></div><div><strong>{{ $user->products->count() }}</strong><span>products<span>{{ $user->products->where('is_active', true)->count() }} available</span></span></div></div>
        <div class="workspace-shortcuts">
            @if($canUseAI)<button type="button" data-focus-ai="create">@include('partials.workspace-icon', ['icon' => 'ai'])<span>Create with MyGee</span>@include('partials.workspace-icon', ['icon' => 'arrow'])</button>@endif
            @if($user->hasPlanFeature('link_pages'))<a href="{{ route('links') }}">@include('partials.workspace-icon', ['icon' => 'links'])<span>Manage links</span>@include('partials.workspace-icon', ['icon' => 'arrow'])</a>@endif
            @if($user->hasPlanFeature('commerce'))<a href="{{ route('commerce') }}">@include('partials.workspace-icon', ['icon' => 'commerce'])<span>Manage products</span>@include('partials.workspace-icon', ['icon' => 'arrow'])</a>@endif
        </div>
    </article>
    <article class="workspace-card workspace-contactless-card">
        <div class="workspace-card-heading"><h3>Out in the world</h3>@include('partials.workspace-icon', ['icon' => 'card'])</div>
        <div class="workspace-nfc" aria-hidden="true"><span>@include('partials.brand-mark', ['variant' => 'light'])<b>MyGee</b></span>@include('partials.workspace-icon', ['icon' => 'card'])<strong>{{ $user->cards->first()?->printed_name ?: $user->name }}</strong><small>by Contactless</small></div>
        @if($contactlessCard = $user->cards->first())
            <h2>Every tap.<br>A new hello.</h2><p class="workspace-card-state">Contactless card: {{ ucfirst($contactlessCard->status) }}</p>
            <div class="workspace-tap-count"><strong>{{ number_format($contactlessCard->tap_count) }}</strong><span>lifetime taps</span></div>
            @if($contactlessCard->order_number)<small class="workspace-card-order">{{ $contactlessCard->order_number }}</small>@endif
            @if($user->hasPlanFeature('contactless'))<a class="workspace-button" href="{{ route('card.manage') }}">Manage card @include('partials.workspace-icon', ['icon' => 'arrow'])</a>@else<a class="workspace-button" href="{{ route('pricing') }}">Explore card plans @include('partials.workspace-icon', ['icon' => 'arrow'])</a>@endif
        @else
            <h2>Take your<br>MyGee with you.</h2><p>A tap of your Contactless card opens your world. Your details stay current, wherever you go.</p><a class="workspace-button" href="{{ route('contactless') }}">Explore Contactless @include('partials.workspace-icon', ['icon' => 'arrow'])</a>
        @endif
    </article>
</section>
<section class="workspace-orders" aria-labelledby="workspace-orders-title">
    <div class="workspace-section-heading"><div><span class="workspace-eyebrow">THE LATEST FROM YOUR BUSINESS</span><h2 id="workspace-orders-title">Recent orders</h2></div>@if($user->hasPlanFeature('commerce'))<a href="{{ route('commerce') }}">See all @include('partials.workspace-icon', ['icon' => 'external'])</a>@endif</div>
    @forelse($recentOrders as $order)
        <div class="workspace-order"><span class="workspace-order-icon">@include('partials.workspace-icon', ['icon' => 'commerce'])</span><div><b>{{ $order->number }}</b><span>{{ $order->email }}</span></div><span class="workspace-order-status">{{ ucfirst($order->payment_status) }}</span><strong>₦{{ number_format($order->total) }}</strong></div>
    @empty
        <div class="workspace-orders-empty">@include('partials.workspace-icon', ['icon' => 'commerce'])<div><h3>Your next sale starts here.</h3><p>No orders yet. Your latest orders will appear here as they arrive.</p></div>@if($user->hasPlanFeature('commerce'))<a class="workspace-button" href="{{ route('commerce') }}">Open your store @include('partials.workspace-icon', ['icon' => 'arrow'])</a>@endif</div>
    @endforelse
</section>
@endsection
