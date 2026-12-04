@extends('layouts.dashboard')
@section('title','Review your MyGee') @section('heading','AI draft')
@section('actions')<a class="ghost-btn" href="{{ route('onboarding') }}">Keep editing</a><form method="POST" action="{{ route('profile.publish') }}">@csrf<button class="primary-btn purple" type="submit">Publish my MyGee ↗</button></form>@endsection
@section('content')
<div class="page-heading"><div><h2>MyGee made this for {{ $profile->display_name }}.</h2><p>This preview is built from your saved conversation and MySQL profile.</p></div></div>
<div class="appearance-layout"><div class="editor-stack">
<article class="card"><div class="card-head"><h3>AI summary</h3><span class="up">Saved ✓</span></div><h2>{{ $profile->display_name }}</h2><p>{{ $profile->bio ?: 'Your bio has not been added yet.' }}</p>@if($goals)<small><b>Your goals:</b> {{ $goals }}</small>@endif</article>
<article class="card"><div class="card-head"><h3>Your links ({{ $profile->links->count() }})</h3><a href="{{ route('links') }}">Edit all</a></div>
@forelse($profile->links as $link)<div class="link-row"><span class="drag">{{ $link->position+1 }}</span><span class="link-icon">{{ $link->type==='phone'?'☎':'↗' }}</span><div class="link-copy"><b>{{ $link->title }}</b><small>{{ $link->url }}</small></div><span class="status-pill">{{ $link->is_active?'Active':'Hidden' }}</span></div>@empty<div class="empty-state"><p>No links were detected. <a href="{{ route('links') }}">Add one now.</a></p></div>@endforelse
</article><article class="card publish-review-card"><h3>Ready to go live?</h3><p>Everything remains editable after publishing. Your public address will be <b>{{ route('profile.show',$profile->slug) }}</b>.</p><form method="POST" action="{{ route('profile.publish') }}">@csrf<button class="primary-btn purple wide" type="submit">Publish my MyGee ↗</button></form></article>
</div><div><div class="phone-preview"><div class="phone-screen"><div class="user-avatar">{{ strtoupper(substr($profile->display_name,0,2)) }}</div><h3>{{ $profile->display_name }} ✓</h3><p>{{ $profile->bio }}</p>@forelse($profile->links->where('is_active',true)->take(5) as $link)<div class="preview-link">{{ $link->title }} ↗</div>@empty<div class="preview-link">Add your first link</div>@endforelse<div class="preview-credit">Made with MyGee</div></div></div></div></div>
@endsection
