@extends('layouts.dashboard')
@section('title','Your page is live')
@section('heading','Ready for your next hello.')
@section('content')
<section class="card workspace-published">
    <span class="workspace-published-mark" aria-hidden="true">✓</span>
    <span class="workspace-eyebrow">A WORLD OF POSSIBILITIES.</span>
    <h2>{{ $profile->display_name }}, your MyGee is live.</h2>
    <p>Your saved profile and {{ $profile->links->where('is_active',true)->count() }} active {{ Str::plural('link',$profile->links->where('is_active',true)->count()) }} are now available publicly.</p>
    <div class="url-box"><span>{{ route('profile.show',$profile->slug) }}</span><button class="ghost-btn" type="button" data-copy-url="{{ route('profile.show',$profile->slug) }}">Copy link</button></div>
    <div class="publish-actions"><a class="primary-btn purple" target="_blank" rel="noopener" href="{{ route('profile.show',$profile->slug) }}">View live page ↗</a><a class="ghost-btn" href="{{ route('dashboard') }}">Go to dashboard</a><a class="ghost-btn" href="{{ route('links') }}">Edit links</a></div>
</section>
@endsection
