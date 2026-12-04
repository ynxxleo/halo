<div class="wa-columns">
    <section class="card"><h3>Connect WhatsApp Business</h3><p>Authorize your business with Meta to receive customer messages and reply from MyGee.</p>
        @foreach($connections as $conn)
            <article class="wa-connection"><div class="wa-card-head"><b>{{ $conn->display_phone ?: 'Business number' }}</b><span class="status-pill">{{ $conn->provider==='mock'?'Simulator · ':'' }}{{ ucfirst($conn->status) }}</span></div>
                <dl class="wa-details"><div><dt>Phone number ID</dt><dd>{{ $conn->phone_number_id }}</dd></div><div><dt>Business account</dt><dd>{{ $conn->waba_id }}</dd></div><div><dt>Last checked</dt><dd>{{ $conn->last_checked_at?->format('j M, H:i') ?: 'Not yet' }}</dd></div><div><dt>Coexistence</dt><dd>{{ $conn->coexistence?'Connected Business app':'Standard Cloud API' }}</dd></div></dl>
                @if($conn->error_code)<p class="wa-notice" role="alert">{{ str_replace('_',' ',$conn->error_code) }}</p>@endif
                <div class="wa-actions">@foreach(['sales.health'=>'Check health','sales.disconnect'=>'Disconnect','sales.templates.sync'=>'Sync templates'] as $route=>$label)<form method="POST" action="{{ route($route) }}">@csrf<input type="hidden" name="connection_id" value="{{ $conn->id }}"><button class="ghost-btn" type="submit">{{ $label }}</button></form>@endforeach</div>
            </article>
        @endforeach
        @if(config('sales_assistant.whatsapp_provider')==='meta' && config('sales_assistant.meta.app_id') && config('sales_assistant.meta.config_id'))
            <div id="wa-signup" data-app-id="{{ config('sales_assistant.meta.app_id') }}" data-config-id="{{ config('sales_assistant.meta.config_id') }}" data-version="{{ config('sales_assistant.meta.graph_version') }}" data-coexistence="{{ config('sales_assistant.meta.coexistence')?'1':'0' }}" data-begin="{{ route('sales.signup') }}" data-finish="{{ route('sales.connect') }}">
                <div class="form-field"><label for="wa-registration-pin">Six-digit registration PIN</label><input id="wa-registration-pin" type="password" inputmode="numeric" maxlength="6" autocomplete="off"><small>For a new standard Cloud API registration. Existing eligible Business app numbers follow Meta’s coexistence flow.</small></div>
                <button class="primary-btn purple" type="button" data-wa-connect disabled>Connect or reconnect with Meta</button><p data-wa-signup-status role="status" aria-live="polite">Loading Meta signup…</p>
            </div><script src="{{ asset('js/whatsapp-signup.js') }}" defer></script>
        @else<p class="wa-notice">Live signup becomes available after your administrator configures the approved Meta app and Embedded Signup configuration.</p>@endif
        @if($simulatorEnabled)<details><summary>Development connection</summary><p>A mock connection keeps all traffic inside staging.</p><form method="POST" action="{{ route('sales.connect') }}">@csrf<input type="hidden" name="provider" value="mock"><button class="ghost-btn">Connect simulator</button></form></details>@endif
    </section>
    <section class="card"><h3>Message templates</h3><p>Approved templates are required outside the 24-hour service window. Create and edit them in WhatsApp Manager, then sync here.</p>
        @forelse($templates as $template)<div class="wa-list-row"><div><b>{{ $template->name }}</b><small>{{ $template->language }} · {{ $template->category }}</small></div><span class="status-pill">{{ $template->status }}</span></div>@empty<div class="empty-state"><h4>No templates yet</h4><p>Connect your number and sync its approved templates.</p></div>@endforelse
    </section>
</div>
