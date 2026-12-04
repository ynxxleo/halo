@extends('layouts.marketing')

@section('content')
<section class="mg-hero">
    <div class="mg-container mg-hero-grid">
        <div class="mg-hero-copy">
            <p class="mg-eyebrow"><span class="mg-asterisk" aria-hidden="true">✳</span> Meet your WhatsApp AI sales assistant</p>
            <h1>Your next sale<br>starts with<br><span>a chat.</span></h1>
            <p class="mg-lede">Big business energy. A little less back-and-forth. MyGee helps shoppers find your products, get answers and move towards checkout—with you in control.</p>
            <div class="mg-actions"><a class="mg-button mg-button-lime" href="{{ auth()->check() ? route('dashboard') : route('register') }}">{{ auth()->check() ? 'Open dashboard' : 'Get started with MyGee' }}</a><a class="mg-text-link mg-text-link-light" href="#chat-demo">See a conversation</a></div>
            <p class="mg-setup-note">Create your account, then connect WhatsApp. Setup, approval and plan availability apply.</p>
        </div>
        <div class="mg-hero-visual">
            <figure class="mg-merchant-image"><img src="/assets/brand/nextgen/mygee-merchant-hero-v1.webp" alt="A boutique owner preparing a customer’s order while checking her phone" width="1024" height="1280" fetchpriority="high"><figcaption>For the business you’re building.</figcaption></figure>
            <div class="mg-hero-note"><span class="mg-note-icon" aria-hidden="true">@include('partials.brand-mark', ['variant' => 'dark'])</span><div><b>Your products. Your personality.</b><p>A helpful conversation, from the first question.</p></div></div>
        </div>
    </div>
</section>
<section class="mg-capability-strip" aria-label="What MyGee helps with"><div class="mg-container"><span>Product questions</span><span aria-hidden="true">✳</span><span>Confirmed orders</span><span aria-hidden="true">✳</span><span>Verified payments</span><span aria-hidden="true">✳</span><span>Your human touch</span></div></section>
<section class="mg-section mg-container" id="features">
    <div class="mg-section-heading"><p class="mg-eyebrow">Made for the way you sell</p><h2>Less “hold on”.<br>More “let’s do this”.</h2><p>Your catalogue becomes part of the conversation. Your customers get a clearer next step.</p></div>
    <div class="mg-benefits">
        <article class="mg-benefit"><span class="mg-benefit-icon" aria-hidden="true">“</span><h3>Your products.<br>Clear answers.</h3><p>Help shoppers explore your catalogue with the product details, prices and stock you maintain.</p></article>
        <article class="mg-benefit"><span class="mg-benefit-icon" aria-hidden="true">✓</span><h3>A conversation<br>with a next step.</h3><p>Build an order summary, get the customer’s confirmation, then share a Paystack payment link.</p></article>
        <article class="mg-benefit"><span class="mg-benefit-icon" aria-hidden="true">↔</span><h3>Know when<br>to make it personal.</h3><p>Follow conversations in your inbox. Take over and pause automated replies when someone needs you.</p></article>
    </div>
</section>
<section class="mg-demo-section" id="chat-demo">
    <div class="mg-container mg-demo-grid">
        <div class="mg-demo-copy"><p class="mg-eyebrow">A little hello. A lot of possibility.</p><h2>From “do you have…”<br>to “that’s the one”.</h2><p>See how MyGee can guide a product question, explain the next step at checkout, or hand the conversation back to you.</p><div class="mg-demo-controls" role="group" aria-label="Choose an example conversation"><button type="button" data-chat-scenario="products" aria-pressed="true">Product question</button><button type="button" data-chat-scenario="checkout" aria-pressed="false">Checkout</button><button type="button" data-chat-scenario="handoff" aria-pressed="false">Human handoff</button></div><p class="mg-demo-explainer" data-chat-explainer>Answers start with your catalogue, rather than guesswork.</p><a class="mg-text-link" href="{{ route('product') }}">Meet the assistant</a></div>
        @include('partials.marketing-chat')
    </div>
</section>
<section class="mg-section mg-container mg-image-feature">
    <figure class="mg-sculpture"><img src="/assets/brand/nextgen/mygee-conversation-sculpture-v1.webp" alt="" width="1536" height="1024" loading="lazy" decoding="async"></figure>
    <div><p class="mg-eyebrow">More than a text box</p><h2>Voice notes.<br>Pictures.<br>Good questions.</h2><p>Customers don’t always type what they need. Voice and image options help make more of the conversation, depending on your plan and completed setup.</p><a class="mg-button mg-button-forest" href="{{ route('pricing') }}">Find your fit</a></div>
</section>
<section class="mg-how" id="how-it-works"><div class="mg-container"><div class="mg-section-heading"><p class="mg-eyebrow">Make room for your next chapter</p><h2>Your business.<br>Now in conversation.</h2></div><div class="mg-steps"><article><span>01</span><h3>Start with what you sell.</h3><p>Add your products, photos, prices and stock. Bring in the answers your customers ask for most.</p></article><article><span>02</span><h3>Connect the dots.</h3><p>Complete WhatsApp setup and the required approvals. Configure payments and choose the options that fit your plan.</p></article><article><span>03</span><h3>Make it yours.</h3><p>Review your assistant’s tone and preferences, then activate when setup is complete. Your inbox keeps you close to the conversation.</p></article></div></div></section>
<section class="mg-section mg-container mg-owner-section"><div><p class="mg-eyebrow">You’re still the boss</p><h2>AI that helps.<br>A business that’s yours.</h2><p>Orders need a customer’s confirmation. Payment status comes from Paystack. And when a conversation needs a human, you can step in.</p><div class="mg-owner-points"><span>Customer-confirmed orders</span><span>Provider-verified payments</span><span>Human takeover from your inbox</span></div><a class="mg-text-link" href="{{ route('product') }}#your-control">See how you stay in control</a></div><figure class="mg-brand-photo"><img src="/assets/brand/nextgen/mygee-tote-brand-v1.webp" alt="MyGee campaign artwork: a lime canvas bag on a sage chair" width="1024" height="1024" loading="lazy" decoding="async"></figure></section>
<section class="mg-section mg-container mg-faq"><div><p class="mg-eyebrow">Before you say hello</p><h2>A few good<br>questions.</h2><a class="mg-text-link" href="{{ route('contact', ['topic' => 'whatsapp']) }}">Ask us something else</a></div><div class="mg-faq-list"><details><summary>How does MyGee know what I sell?</summary><p>It uses the products, prices, stock and business information you maintain. Keeping your catalogue current helps shoppers get useful answers.</p></details><details><summary>Can MyGee create an order without confirmation?</summary><p>A customer must review the order summary and explicitly confirm before the order is created.</p></details><details><summary>How do customers pay?</summary><p>After confirmation, customers can receive a Paystack payment link. Payment is checked with Paystack before the order is marked paid.</p></details><details><summary>Can I reply to a customer myself?</summary><p>Yes. Take over from your merchant inbox. Automated replies pause for that conversation while you handle it.</p></details><details><summary>When will automated replies start?</summary><p>After the required connection, approval, configuration and activation steps. Messages are processed at intervals, so replies may take a minute or longer.</p></details><details><summary>Do I still get my storefront and business page?</summary><p>Your MyGee business page and storefront remain available alongside the assistant, according to your plan.</p></details></div></section>
<section class="mg-final-cta"><div class="mg-container"><p class="mg-eyebrow">Good conversations. Great business.</p><h2>Say hello to<br>your next chapter.</h2><div class="mg-actions"><a class="mg-button mg-button-forest" href="{{ auth()->check() ? route('dashboard') : route('register') }}">{{ auth()->check() ? 'Open your dashboard' : 'Create your MyGee' }}</a><a class="mg-text-link" href="{{ route('contact', ['topic' => 'whatsapp']) }}">Let’s talk about your setup</a></div><p class="mg-cta-note">WhatsApp AI features require an eligible plan and completed setup.</p></div></section>
@endsection
