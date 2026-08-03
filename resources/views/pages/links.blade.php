@extends('layouts.dashboard')
@section('title','Links') @section('heading','Links')
@section('actions')<a class="ghost-btn" target="_blank" href="{{ route('profile.show',$profile->slug) }}">Preview ↗</a>@endsection
@section('content')
<div class="page-heading"><div><h2>Everything you want to share.</h2><p>Add, edit, reorder, activate, or remove your live links.</p></div></div>
<article class="card" style="margin-bottom:18px"><div class="card-head"><div><h3>Phone & social accounts</h3><small>Your phone link is created automatically and updates whenever this number changes.</small></div></div>
<form method="POST" action="{{ route('links.contact.update') }}">@csrf @method('PATCH')
<div class="form-field"><label>Phone number</label><input name="phone" type="tel" value="{{ old('phone',$profile->phone) }}" placeholder="+234 801 234 5678" autocomplete="tel"><small>Use an international number so visitors can call from any country.</small></div>
<div class="form-row">
@foreach(['instagram'=>'Instagram','x'=>'X / Twitter','tiktok'=>'TikTok','linkedin'=>'LinkedIn','youtube'=>'YouTube','facebook'=>'Facebook'] as $platform=>$label)
<div class="form-field"><label>{{ $label }} profile URL</label><input name="socials[{{ $platform }}]" type="url" value="{{ old('socials.'.$platform,$profile->socials[$platform] ?? '') }}" placeholder="https://…"></div>
@endforeach
</div><button class="primary-btn purple" type="submit">Save contact links</button></form></article>
<article class="card" style="margin-bottom:18px"><h3>Add a link</h3><form method="POST" action="{{ route('links.store') }}">@csrf<div class="form-row"><div class="form-field"><label>Title</label><input name="title" value="{{ old('title') }}" required maxlength="120"></div><div class="form-field"><label>Destination URL</label><input name="url" type="url" placeholder="https://…" value="{{ old('url') }}" required></div></div><button class="primary-btn purple" type="submit">Add link</button></form></article>
@forelse($profile->links->where('type','!=','phone') as $link)
<article class="link-row"><span class="drag">{{ $link->position+1 }}</span><span class="link-icon">↗</span>
<form class="link-copy" method="POST" action="{{ route('links.update',$link) }}">@csrf @method('PATCH')
<div class="form-row"><div class="form-field"><label>Title</label><input name="title" value="{{ $link->title }}" required></div><div class="form-field"><label>URL</label><input name="url" type="url" value="{{ $link->url }}" required></div></div>
<input type="hidden" name="is_active" value="0"><label><input type="checkbox" name="is_active" value="1" @checked($link->is_active)> Active</label>
<input name="position" type="number" min="0" value="{{ $link->position }}" style="width:75px;padding:8px"><button class="ghost-btn" type="submit">Save</button>
</form><div class="row-actions"><form method="POST" action="{{ route('links.destroy',$link) }}" onsubmit="return confirm('Remove this link?')">@csrf @method('DELETE')<button class="icon-btn" title="Delete">×</button></form></div></article>
@empty<div class="card empty-state"><h3>No links yet</h3><p>Add your first destination above.</p></div>@endforelse
@endsection
