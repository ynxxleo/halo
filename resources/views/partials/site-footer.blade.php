@php
    $fullFooter = $fullFooter ?? request()->routeIs('home', 'product', 'templates', 'pricing', 'contactless', 'contact', 'terms', 'legal', 'copyright', 'discover');
    $footerStartUrl = auth()->check() ? route('dashboard') : route('register');
@endphp
<footer class="mygee-site-footer{{ $fullFooter ? '' : ' mygee-site-footer--compact' }}" data-mygee-footer>
    @if($fullFooter)
        <div class="mygee-footer-cta">
            <svg class="mygee-footer-circuit" viewBox="0 0 1200 360" preserveAspectRatio="none" fill="none" aria-hidden="true" focusable="false">
                <path d="M-20 245h210l52-52V-20M508 380V235l54-54V-20M850-20v110l-38 38v64l38 38h370M1050 380V280l-42-42H880"/>
                <circle cx="242" cy="89" r="6"/><circle cx="562" cy="101" r="6"/><circle cx="1050" cy="300" r="6"/>
            </svg>
            <div class="mygee-footer-invitation">
                <span class="mygee-footer-eyebrow">YOUR WORLD. CONNECTED.</span>
                <h2>Make every<br>connection count.</h2>
            </div>
            <div class="mygee-footer-cta-copy">
                <p>Your links, your business, your next hello. Bring them together with MyGee.</p>
                <div class="mygee-footer-actions">
                    <a class="mygee-footer-start" href="{{ $footerStartUrl }}">
                        <span>{{ auth()->check() ? 'Open dashboard' : 'Create your MyGee' }}</span>
                        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </a>
                    <a class="mygee-footer-explore" href="{{ route('contactless') }}">Explore Contactless <span aria-hidden="true">↗</span></a>
                </div>
            </div>
        </div>
        <div class="mygee-footer-wordmark" aria-hidden="true">MyGee</div>
    @endif

    <div class="mygee-footer-directory">
        <div class="mygee-footer-about">
            <a class="mygee-footer-brand" href="{{ route('home') }}" aria-label="MyGee by Contactless home">
                @include('partials.brand-mark')
                <span>MyGee<small>by Contactless</small></span>
            </a>
            <p>A little more you.<br>Everywhere you go.</p>
        </div>
        @if($fullFooter)
            <nav class="mygee-footer-links" aria-label="Explore MyGee">
                <h3>Explore</h3>
                <a href="{{ route('product') }}">The platform</a>
                <a href="{{ route('templates') }}">Templates</a>
                <a href="{{ route('pricing') }}">Plans & pricing</a>
                <a href="{{ route('contactless') }}">Contactless cards</a>
            </nav>
            <nav class="mygee-footer-links" aria-label="Get started with MyGee">
                <h3>Make it yours</h3>
                <a href="{{ $footerStartUrl }}">{{ auth()->check() ? 'Your dashboard' : 'Create your MyGee' }}</a>
                <a href="{{ route('login') }}">Log in</a>
                <a href="{{ route('home') }}#how-it-works">How it works</a>
            </nav>
            <nav class="mygee-footer-links" aria-label="MyGee support">
                <h3>Stay connected</h3>
                <a href="{{ route('contact') }}">Contact us</a>
                <a href="{{ route('contact') }}">Get support</a>
                <a href="{{ route('copyright') }}">Copyright</a>
            </nav>
        @endif
    </div>

    <div class="mygee-footer-bottom">
        @if($fullFooter)
            <span class="mygee-footer-note"><span aria-hidden="true"></span>Made for real connections</span>
        @endif
        <small>© {{ date('Y') }} MyGee by Contactless.</small>
        <nav class="mygee-footer-legal" aria-label="MyGee legal and contact links">
            @unless($fullFooter)<a href="{{ route('contact') }}">Contact</a>@endunless
            <a href="{{ route('legal') }}">Legal & privacy</a>
            <a href="{{ route('terms') }}">Terms of service</a>
            @unless($fullFooter)<a href="{{ route('copyright') }}">Copyright</a>@endunless
        </nav>
    </div>
</footer>
