@extends('layouts.dashboard')
@section('title','Audience') @section('heading','Audience')
@section('actions')<a class="ghost-btn" href="{{ route('audience.export') }}">Export CSV</a>@endsection
@section('content')
<div class="page-heading"><div><h2>The people behind the clicks.</h2><p>Search, classify, export, and remove subscriber records.</p></div></div>
<article class="card"><div class="card-head"><h3>Subscribers ({{ $subscribers->total() }})</h3><form method="GET"><input class="admin-search" name="search" value="{{ $search }}" placeholder="Search name or email"><button class="ghost-btn">Search</button></form></div><div class="admin-table-wrap"><table class="table"><thead><tr><th>Person</th><th>Source</th><th>Joined</th><th>Status</th><th>Actions</th></tr></thead><tbody>
@forelse($subscribers as $subscriber)<tr><td><b>{{ $subscriber->name ?: 'Subscriber' }}</b><br><small>{{ $subscriber->email }}</small></td><td>{{ ucfirst($subscriber->source ?: 'Direct') }}</td><td>{{ $subscriber->subscribed_at?->format('M j, Y') ?: $subscriber->created_at->format('M j, Y') }}</td><td><form method="POST" action="{{ route('subscribers.update',$subscriber) }}">@csrf @method('PATCH')<select name="status" onchange="this.form.submit()">@foreach(['subscribed','customer','unsubscribed'] as $status)<option @selected($subscriber->status===$status)>{{ $status }}</option>@endforeach</select></form></td><td><form method="POST" action="{{ route('subscribers.destroy',$subscriber) }}" onsubmit="return confirm('Remove this subscriber?')">@csrf @method('DELETE')<button class="icon-btn">×</button></form></td></tr>
@empty<tr><td colspan="5">No subscribers found.</td></tr>@endforelse
</tbody></table></div>{{ $subscribers->links() }}</article>
@endsection
