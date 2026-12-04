@extends('layouts.dashboard')
@section('title','Analytics') @section('heading','Analytics')
@section('actions')<a class="ghost-btn" href="{{ route('audience.export') }}">Export audience CSV</a>@endsection
@section('content')
<div class="page-heading"><div><h2>Know what connects.</h2><p>Lifetime performance derived from real interactions.</p></div></div>
<section class="metric-grid">
<article class="card metric"><b>Total views</b><strong>{{ number_format($profile->view_count) }}</strong></article>
<article class="card metric"><b>Link clicks</b><strong>{{ number_format($clicks) }}</strong></article>
<article class="card metric"><b>Click rate</b><strong>{{ $clickRate }}%</strong></article>
<article class="card metric"><b>Card taps</b><strong>{{ number_format($cardsTaps) }}</strong></article>
</section>
<article class="card" style="margin-top:18px"><div class="card-head"><h3>Link performance</h3><a href="{{ route('links') }}">Manage links</a></div><div class="admin-table-wrap"><table class="table"><thead><tr><th>Link</th><th>Destination</th><th>Clicks</th><th>Status</th></tr></thead><tbody>
@forelse($profile->links->sortByDesc('click_count') as $link)<tr><td><b>{{ $link->title }}</b></td><td>{{ Str::limit($link->url,55) }}</td><td>{{ number_format($link->click_count) }}</td><td><span class="status-pill">{{ $link->is_active?'Active':'Hidden' }}</span></td></tr>@empty<tr><td colspan="4">No link data yet.</td></tr>@endforelse
<tr><td><b>MyGee bio link</b></td><td>{{ route('profile.show',$profile->slug) }}</td><td>{{ number_format($profile->bio_click_count) }}</td><td><span class="status-pill">Active</span></td></tr>
</tbody></table></div></article>
@endsection
