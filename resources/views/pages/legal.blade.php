<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ $title }} — MyGee</title>
    <link rel="stylesheet" href="/css/app.css">
@include('partials.brand-head')</head>
<body>
<div class="page-preloader" aria-hidden="true"><div class="preloader-inner"><span class="preloader-brand">@include('partials.brand-mark') MyGee</span><span class="preloader-line"></span></div></div>
<main class="legal-shell">
    <nav class="legal-nav"><a class="app-brand" href="{{ route('home') }}">@include('partials.brand-mark') MyGee</a><a class="ghost-btn" href="{{ route('contact') }}">Contact us</a></nav>
    <article class="legal-document">
        <span class="kicker">MyGee policies</span>
        <h1>{{ $title }}</h1>
        <p class="legal-updated">Last updated: 31 July 2026</p>

        @if($document === 'terms')
            <h2>Using MyGee</h2>
            <p>By creating an account or using MyGee, you agree to use the platform lawfully, provide accurate account information, and keep your login credentials secure. You remain responsible for the links, products, files, descriptions, and other content you publish.</p>
            <h2>Commerce and payments</h2>
            <p>Creators are responsible for their products, fulfilment, refunds, taxes, and compliance with applicable consumer laws. Prices are displayed in Nigerian naira. Payment-provider terms may also apply when live payment processing is enabled.</p>
            <h2>MyGee AI</h2>
            <p>MyGee AI can help draft content and interpret account activity, but its responses may be incomplete or incorrect. Review generated content and verify important business, financial, or legal decisions independently.</p>
            <h2>Account access</h2>
            <p>We may restrict accounts that misuse the service, compromise platform security, infringe rights, or violate applicable law. You can update or delete your account from account settings, subject to lawful retention requirements.</p>
        @elseif($document === 'legal')
            <h2>Platform information</h2>
            <p>MyGee provides profile publishing, creator commerce, analytics, Contactless card management, and AI-assisted account tools. Availability may change as the service develops.</p>
            <h2>Privacy and account data</h2>
            <p>We process information needed to operate accounts, publish creator pages, record commerce activity, deliver Contactless services, prevent abuse, and provide support. MyGee AI receives only the account context required to answer the user’s question.</p>
            <h2>Acceptable use</h2>
            <p>You may not use MyGee for fraud, unlawful products, impersonation, malware, harassment, rights infringement, or attempts to bypass platform security. Contact us to report suspected misuse.</p>
            <h2>Notices</h2>
            <p>Questions, legal notices, and data requests can be submitted through the MyGee contact page. Include enough information for us to identify the account and respond securely.</p>
        @else
            <h2>MyGee materials</h2>
            <p>The MyGee name, interface, visual system, software, documentation, and original platform materials are protected by applicable intellectual-property laws. Unless permission is granted, they may not be copied or presented as another service.</p>
            <h2>Creator ownership</h2>
            <p>Creators retain ownership of content they upload. By publishing it through MyGee, they grant MyGee the limited permission needed to host, display, process, and deliver that content as part of the service.</p>
            <h2>Copyright reports</h2>
            <p>If you believe content on MyGee infringes your rights, send a report through the contact page with the protected work, the relevant MyGee URL, your contact information, and a good-faith statement describing the issue.</p>
        @endif

        <div class="legal-contact"><h2>Questions?</h2><p>Contact the MyGee team for policy, account, or rights-related enquiries.</p><a class="primary-btn purple" href="{{ route('contact') }}">Contact MyGee ↗</a></div>
    </article>
</main>
<script src="/js/theme.js?v=mygee-1"></script>
</body>
</html>
