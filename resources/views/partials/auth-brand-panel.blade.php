<aside class="auth-brand-panel" aria-label="Your world with MyGee">
    <div class="auth-panel-emblem" aria-hidden="true">
        @include('partials.brand-mark', ['variant' => 'light'])
    </div>
    <div class="auth-panel-beams" aria-hidden="true"><span></span><span></span><span></span></div>
    <div class="auth-panel-content">
        <span class="auth-panel-label">MYGEE BY CONTACTLESS</span>
        <h2>{{ $isSignup ? 'Good things start' : 'Your world.' }}<br>{{ $isSignup ? 'with you.' : 'One place.' }}</h2>
        <p>{{ $isSignup ? 'A home for what you do, what you make and who you are. Let your next connection discover all of it.' : 'Your page, your business and your connections. Pick up where you left off and make your next hello count.' }}</p>
        <div class="auth-panel-note">
            <div class="auth-note-heading">
                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><path d="M12 4a12 12 0 0 1 0 16M8 7a7 7 0 0 1 0 10M4 10a3 3 0 0 1 0 4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/></svg>
                <span>ONE LINK. EVERY POSSIBILITY.</span>
            </div>
            <h3>Update once.<br>Share everywhere.</h3>
            <p>From a link in your bio to a tap of your Contactless card. Always the latest you.</p>
            <div class="auth-note-bottom"><span>Your world. Connected.</span><svg viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><path d="M5 19 19 5M5 5h14v14" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg></div>
        </div>
    </div>
</aside>
