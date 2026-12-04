@extends('layouts.marketing')
@section('title', 'Let’s talk about your business — MyGee')
@section('description', 'Talk to MyGee about WhatsApp AI setup, your business page, plans, payments or Contactless support.')
@section('content')
<section class="mg-page-hero"><div class="mg-container mg-contact-intro"><div><p class="mg-eyebrow">A good place to start</p><h1>Tell us about<br><span>your next chapter.</span></h1><p class="mg-lede">WhatsApp AI, a business page, a question about your account—let’s find the right next step together.</p></div><span class="mg-contact-symbol" aria-hidden="true">✳</span></div></section>
<section class="mg-section mg-container mg-contact-layout">
    <div>
        @if(session('status'))<div class="mg-notice" role="status">{{ session('status') }}</div>@endif
        @if($errors->any())<div class="mg-notice mg-notice-error" role="alert"><b>Please check the following:</b><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form class="mg-contact-form" method="POST" action="{{ route('contact.store') }}">@csrf
            <h2>Let’s talk.</h2>
            <div class="mg-form-row"><div class="mg-field"><label for="contact-name">Your name</label><input id="contact-name" name="name" autocomplete="name" maxlength="120" value="{{ old('name', auth()->user()?->name) }}" required></div><div class="mg-field"><label for="contact-email">Email address</label><input id="contact-email" name="email" type="email" autocomplete="email" maxlength="255" value="{{ old('email', auth()->user()?->email) }}" required></div></div>
            <div class="mg-field"><label for="contact-category">What’s on your mind?</label><select id="contact-category" name="category" required>@foreach(['general'=>'A general question','sales'=>'WhatsApp AI, plans and sales','contactless'=>'Contactless cards','billing'=>'Billing','technical'=>'Technical support','partnership'=>'A partnership'] as $value => $label)<option value="{{ $value }}" @selected(old('category', request('topic') === 'whatsapp' ? 'sales' : 'general') === $value)>{{ $label }}</option>@endforeach</select></div>
            <div class="mg-field"><label for="contact-subject">A short subject</label><input id="contact-subject" name="subject" maxlength="180" value="{{ old('subject', request('topic') === 'whatsapp' ? 'Help me set up WhatsApp AI' : '') }}" required></div>
            <div class="mg-field"><label for="contact-message">Tell us a little more</label><textarea id="contact-message" name="description" rows="7" minlength="20" maxlength="5000" aria-describedby="contact-message-help" required>{{ old('description') }}</textarea><small id="contact-message-help">For WhatsApp setup, tell us what you sell and what you’d like help with.</small></div>
            <button class="mg-button mg-button-forest" type="submit">Send your message</button>
        </form>
    </div>
    <aside class="mg-contact-aside"><figure><img src="/assets/brand/nextgen/mygee-tote-brand-v1.webp" alt="MyGee campaign artwork in lime and forest green" width="1024" height="1024" loading="lazy" decoding="async"></figure><h3>Big ideas.<br>Small beginnings.<br>We’re here for both.</h3><p>Ask about getting connected, choosing a plan, or making more of your MyGee workspace.</p>@guest<a class="mg-text-link" href="{{ route('login') }}">Already have an account? Log in</a>@endguest</aside>
</section>
@endsection
