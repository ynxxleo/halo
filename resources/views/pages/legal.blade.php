<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ $title }} — Halo</title>
    <link rel="stylesheet" href="/css/app.css">
</head>
<body>
<div class="page-preloader" aria-hidden="true"><div class="preloader-inner"><span class="preloader-brand"><i>h</i> halo</span><span class="preloader-line"></span></div></div>
<main class="legal-shell">
    <nav class="legal-nav"><a class="app-brand" href="{{ route('home') }}"><i>h</i> halo</a><a class="ghost-btn" href="{{ route('contact') }}">Contact us</a></nav>
    <article class="legal-document">
        <span class="kicker">Halo policies</span>
        <h1>{{ $title }}</h1>
        <p class="legal-updated">Last updated: 31 July 2026</p>

        @if($document === 'terms')
            <h2>Using Halo</h2>
            <p>By creating an account or using Halo, you agree to use the platform lawfully, provide accurate account information, and keep your login credentials secure. You remain responsible for the links, products, files, descriptions, and other content you publish.</p>
            <h2>Commerce and payments</h2>
            <p>Creators are responsible for their products, fulfilment, refunds, taxes, and compliance with applicable consumer laws. Prices are displayed in Nigerian naira. Payment-provider terms may also apply when live payment processing is enabled.</p>
            <h2>Halo AI</h2>
            <p>Halo AI can help draft content and interpret account activity, but its responses may be incomplete or incorrect. Review generated content and verify important business, financial, or legal decisions independently.</p>
            <h2>Account access</h2>
            <p>We may restrict accounts that misuse the service, compromise platform security, infringe rights, or violate applicable law. You can update or delete your account from account settings, subject to lawful retention requirements.</p>
        @elseif($document === 'legal')
            <h2>Platform information</h2>
            <p>Halo provides profile publishing, creator commerce, analytics, Contactless card management, and AI-assisted account tools. Availability may change as the service develops.</p>
            <h2>Privacy and account data</h2>
            <p>We process information needed to operate accounts, publish creator pages, record commerce activity, deliver Contactless services, prevent abuse, and provide support. Halo AI receives only the account context required to answer the user’s question.</p>
            <h2>Acceptable use</h2>
            <p>You may not use Halo for fraud, unlawful products, impersonation, malware, harassment, rights infringement, or attempts to bypass platform security. Contact us to report suspected misuse.</p>
            <h2>Notices</h2>
            <p>Questions, legal notices, and data requests can be submitted through the Halo contact page. Include enough information for us to identify the account and respond securely.</p>
        @else
            <h2>Halo materials</h2>
            <p>The Halo name, interface, visual system, software, documentation, and original platform materials are protected by applicable intellectual-property laws. Unless permission is granted, they may not be copied or presented as another service.</p>
            <h2>Creator ownership</h2>
            <p>Creators retain ownership of content they upload. By publishing it through Halo, they grant Halo the limited permission needed to host, display, process, and deliver that content as part of the service.</p>
            <h2>Copyright reports</h2>
            <p>If you believe content on Halo infringes your rights, send a report through the contact page with the protected work, the relevant Halo URL, your contact information, and a good-faith statement describing the issue.</p>
        @endif

        <div class="legal-contact"><h2>Questions?</h2><p>Contact the Halo team for policy, account, or rights-related enquiries.</p><a class="primary-btn purple" href="{{ route('contact') }}">Contact Halo ↗</a></div>
    </article>
</main>
<script src="/js/theme.js"></script>
</body>
</html>
