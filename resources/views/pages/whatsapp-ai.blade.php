@extends('layouts.dashboard')
@section('title','WhatsApp AI')
@section('heading','WhatsApp AI')
@push('styles')<link rel="stylesheet" href="{{ asset('css/whatsapp-ai.css') }}">@endpush
@section('content')
<div class="wa">
    <header class="wa-heading"><div><span class="wa-eyebrow">MyGee SALES ASSISTANT</span><h2>Good conversations. Growing business.</h2><p>Your WhatsApp inbox, business knowledge, and AI sales assistant, together.</p></div><a class="primary-btn purple" href="{{ route('sales.index',['section'=>'connection']) }}">Manage connection</a></header>
    <nav class="wa-tabs" aria-label="WhatsApp AI sections">
        @foreach(['overview'=>'Overview','connection'=>'Connection','conversations'=>'Inbox','settings'=>'AI settings','knowledge'=>'Business knowledge','analytics'=>'Analytics','simulator'=>'Simulator'] as $key=>$label)
            @continue($key==='simulator'&&!$simulatorEnabled)
            <a href="{{ route('sales.index',['section'=>$key]) }}" class="{{ $section===$key?'active':'' }}" @if($section===$key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @if($settings->suspended)<div class="card error-message">This integration is suspended. Contact your MyGee administrator.</div>@endif
    @if($usageLimit && $metrics['requests']>=$usageLimit*.8)<p class="wa-notice">You have used {{ number_format($metrics['requests']) }} of {{ number_format($usageLimit) }} monthly AI requests. Review your allowance before reaching the limit.</p>@endif
    @include('sales-assistant.'.$section)
</div>
@endsection
