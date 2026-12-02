(() => {
    const root = document.getElementById('wa-signup');
    if (!root) return;
    const button = root.querySelector('[data-wa-connect]');
    const status = root.querySelector('[data-wa-signup-status]');
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    let assets, code, nonce, preparedAt = 0, finishing = false;
    const post = async (url, data) => {
        const response = await fetch(url, {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify(data)});
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || result.message || 'Connection could not be completed. Please retry.');
        return result;
    };
    const finish = async () => {
        if (!assets || !code || !nonce || finishing) return;
        finishing = true;
        try {
            await post(root.dataset.finish, {provider:'meta',code,nonce,waba_id:assets.waba_id,phone_number_id:assets.phone_number_id,pin:document.getElementById('wa-registration-pin').value || null});
            status.textContent = 'Authorization received. Setup is queued; refresh after the background worker runs.';
        } catch (error) { status.textContent = error.message; }
        finally { code = null; assets = null; nonce = null; document.getElementById('wa-registration-pin').value = ''; button.disabled = false; }
    };
    window.addEventListener('message', event => {
        let origin;
        try { origin = new URL(event.origin); } catch { return; }
        if (origin.protocol !== 'https:' || !(origin.hostname === 'facebook.com' || origin.hostname.endsWith('.facebook.com'))) return;
        let data;
        try { data = typeof event.data === 'string' ? JSON.parse(event.data) : event.data; } catch { return; }
        if (!nonce || data?.type !== 'WA_EMBEDDED_SIGNUP') return;
        if (String(data.event || '').startsWith('FINISH') && data.data?.waba_id && data.data?.phone_number_id) { assets = data.data; finish(); }
        if (data.event === 'CANCEL' || data.event === 'ERROR') { status.textContent = 'Signup did not complete. You can try again.'; button.disabled = false; }
    });
    const prepare = async () => {
        button.disabled = true;
        nonce = (await post(root.dataset.begin, {})).nonce;
        preparedAt = Date.now();
        button.disabled = false;
        status.textContent = 'Ready to connect securely with Meta.';
    };
    window.fbAsyncInit = async () => {
        window.FB.init({appId:root.dataset.appId,autoLogAppEvents:false,xfbml:false,version:root.dataset.version});
        try { await prepare(); } catch (error) { status.textContent = error.message; }
    };
    const sdk = document.createElement('script');
    sdk.src = 'https://connect.facebook.net/en_US/sdk.js'; sdk.async = true; sdk.defer = true; sdk.crossOrigin = 'anonymous';
    sdk.onerror = () => { status.textContent = 'Meta signup could not load. Check your connection and reload.'; };
    document.head.appendChild(sdk);
    button.addEventListener('click', async () => {
        button.disabled = true; finishing = false; assets = null; code = null;
        status.textContent = 'Preparing secure signup…';
        try {
            if (!nonce || Date.now() - preparedAt > 9 * 60 * 1000) {
                await prepare();
                status.textContent = 'Secure signup refreshed. Click Connect to open Meta.';
                return;
            }
            const extras = {setup:{}};
            if (root.dataset.coexistence === '1') { extras.featureType = 'whatsapp_business_app_onboarding'; extras.sessionInfoVersion = '3'; }
            window.FB.login(response => {
                if (response.authResponse?.code) { code = response.authResponse.code; status.textContent = 'Completing authorization…'; finish(); }
                else { status.textContent = 'Authorization was cancelled. You can try again.'; button.disabled = false; }
            }, {config_id:root.dataset.configId,response_type:'code',override_default_response_type:true,extras});
        } catch (error) { status.textContent = error.message; button.disabled = false; }
    });
})();
