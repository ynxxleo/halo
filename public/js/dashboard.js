(() => {
  const theme = document.querySelector('.theme-toggle');
  const themeSlot = document.querySelector('[data-workspace-theme]');
  if (theme && themeSlot) themeSlot.append(theme);

  const rail = document.getElementById('workspace-navigation');
  const main = document.querySelector('.workspace-main');
  const menu = document.querySelector('[data-workspace-menu]');
  const backdrop = document.querySelector('.workspace-nav-backdrop');
  const mobile = matchMedia('(max-width: 700px)');
  let navigationOpen = false;
  function setNavigation(open) {
    navigationOpen = open && mobile.matches;
    rail.classList.toggle('is-open', navigationOpen);
    menu.setAttribute('aria-expanded', String(navigationOpen));
    backdrop.hidden = !navigationOpen;
    main.inert = navigationOpen;
    rail.inert = mobile.matches && !navigationOpen;
    document.body.classList.toggle('workspace-nav-open', navigationOpen);
    if (navigationOpen) {
      rail.setAttribute('role', 'dialog');
      rail.setAttribute('aria-modal', 'true');
      requestAnimationFrame(() => requestAnimationFrame(() => {
        if (navigationOpen) rail.querySelector('[data-workspace-close]').focus();
      }));
    } else {
      rail.removeAttribute('role');
      rail.removeAttribute('aria-modal');
    }
  }
  menu.addEventListener('click', () => setNavigation(!navigationOpen));
  document.querySelectorAll('[data-workspace-close]').forEach(button => button.addEventListener('click', () => { setNavigation(false); menu.focus(); }));
  rail.querySelectorAll('a').forEach(link => link.addEventListener('click', () => {
    if (!mobile.matches) return;
    setNavigation(false);
    if (link.hash === '#dashboard-ai') requestAnimationFrame(() => requestAnimationFrame(() => {
      if (!navigationOpen) document.getElementById('workspace-ai-input')?.focus({preventScroll: true});
    }));
  }));
  document.addEventListener('keydown', event => {
    if (!navigationOpen) return;
    if (event.key === 'Escape') { setNavigation(false); menu.focus(); }
    if (event.key === 'Tab') {
      const controls = Array.from(rail.querySelectorAll('a,button')).filter(el => el.getClientRects().length);
      const first = controls[0], last = controls.at(-1);
      if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
      else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    }
  });
  mobile.addEventListener('change', () => setNavigation(false));
  setNavigation(false);

  const toast = document.querySelector('[data-workspace-toast]');
  let toastTimer;
  document.querySelectorAll('[data-copy-url]').forEach(button => button.addEventListener('click', async () => {
    try { await navigator.clipboard.writeText(button.dataset.copyUrl); toast.textContent = 'Your MyGee link is copied.'; }
    catch { toast.textContent = 'Your MyGee link: ' + button.dataset.copyUrl; }
    toast.classList.add('is-visible');
    clearTimeout(toastTimer); toastTimer = setTimeout(() => toast.classList.remove('is-visible'), 4500);
  }));

  const form = document.querySelector('[data-account-ai-form]');
  if (!form) return;
  const input = form.querySelector('textarea');
  const sendButton = form.querySelector('[type=submit]');
  const log = document.querySelector('[data-ai-messages]');
  function syncComposer() {
    sendButton.disabled = input.disabled || !input.value.trim();
    form.setAttribute('aria-busy', String(input.disabled));
    input.style.height = 'auto'; input.style.height = Math.min(input.scrollHeight, 200) + 'px';
  }
  input.addEventListener('input', syncComposer);
  input.addEventListener('keydown', event => {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) { event.preventDefault(); form.requestSubmit(); }
  });
  new MutationObserver(syncComposer).observe(input, {attributes: true, attributeFilter: ['disabled']});
  new MutationObserver(() => log.classList.toggle('is-empty', !log.children.length)).observe(log, {childList: true});
  syncComposer();
  const prompts = {
    ask: ['How are my links performing?', 'Did I make sales today?', 'How can I grow my audience?'],
    create: ['Help me create a product', 'Help me improve my page', 'Help me plan my next launch'],
    grow: ['How can I grow my audience?', 'What is my most sold product?', 'How can I improve my link clicks?'],
  };
  const placeholders = {ask: 'Ask about your page, sales or next idea…', create: 'What would you like to create?', grow: 'What would you like to grow?'};
  document.querySelectorAll('[data-workspace-mode]').forEach(button => button.addEventListener('click', () => {
    document.querySelectorAll('[data-workspace-mode]').forEach(item => item.setAttribute('aria-pressed', String(item === button)));
    document.querySelectorAll('.workspace-prompts button').forEach((item, index) => item.textContent = prompts[button.dataset.workspaceMode][index]);
    input.placeholder = placeholders[button.dataset.workspaceMode];
  }));
  document.querySelectorAll('[data-focus-ai]').forEach(button => button.addEventListener('click', () => {
    const mode = document.querySelector('[data-workspace-mode="create"]');
    if (button.dataset.focusAi === 'create') mode?.click();
    document.getElementById('dashboard-ai').scrollIntoView({behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth'});
    input.focus({preventScroll: true});
  }));
})();
