@extends('emails.layout')
@section('content')
<h1>WhatsApp AI needs attention</h1>
<p>The latest operations check found the following unresolved items.</p>
<table width="100%">@foreach($summary as $label=>$count)<tr><td>{{ $label }}</td><td>{{ $count }}</td></tr>@endforeach</table>
<p><a href="{{ route('admin.sales.index') }}">Review WhatsApp AI operations</a></p>
<p>This digest is limited to once per administrator per day. It contains counts only; review the authenticated dashboard before taking recovery action.</p>
@endsection
