(() => {
  const content = document.querySelector('.workspace-page-content');
  if (!content) return;

  // Keep the existing server forms and give their visible labels an explicit target.
  content.querySelectorAll('.form-field').forEach((field, index) => {
    const label = field.querySelector('label');
    const control = field.querySelector('input:not([type=hidden]),select,textarea');
    if (!label || !control || label.htmlFor || label.contains(control)) return;
    if (!control.id) control.id = `workspace-field-${index}`;
    label.htmlFor = control.id;
  });

  // Keep wide reports inside the page, including WhatsApp tables without a wrapper.
  content.querySelectorAll('table.table').forEach(table => {
    let wrapper = table.closest('.admin-table-wrap');
    if (!wrapper) {
      wrapper = document.createElement('div');
      wrapper.className = 'admin-table-wrap';
      table.before(wrapper);
      wrapper.append(table);
    }
    wrapper.tabIndex = 0;
    wrapper.setAttribute('role', 'region');
    wrapper.setAttribute('aria-label', table.closest('article,section')?.querySelector('h3')?.textContent || 'Account report');
  });

  const toast = document.querySelector('[data-workspace-toast]');
  let toastTimer;
  content.querySelectorAll('[data-app-toast]').forEach(button => button.addEventListener('click', () => {
    toast.textContent = button.dataset.appToast;
    toast.classList.add('is-visible');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => toast.classList.remove('is-visible'), 4500);
  }));

  const tabs = [...content.querySelectorAll('[data-commerce-tab]')];
  const tablist = content.querySelector('.commerce-tabs');
  if (tablist) tablist.setAttribute('role', 'tablist');
  tabs.forEach((tab, index) => {
    const panel = content.querySelector(`[data-tab-panel="${tab.dataset.commerceTab}"]`);
    if (!panel) return;
    tab.type = 'button';
    tab.id = `commerce-tab-${index}`;
    tab.setAttribute('role', 'tab');
    tab.setAttribute('aria-controls', panel.id = `commerce-panel-${index}`);
    panel.setAttribute('role', 'tabpanel');
    panel.setAttribute('aria-labelledby', tab.id);
    function select() {
      tabs.forEach(item => {
        const selected = item === tab;
        item.classList.toggle('active', selected);
        item.setAttribute('aria-selected', String(selected));
        item.tabIndex = selected ? 0 : -1;
        const target = content.querySelector(`[data-tab-panel="${item.dataset.commerceTab}"]`);
        if (target) { target.hidden = !selected; target.classList.toggle('hidden', !selected); }
      });
    }
    tab.addEventListener('click', select);
    tab.addEventListener('keydown', event => {
      let next;
      if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
      if (event.key === 'ArrowLeft') next = (index - 1 + tabs.length) % tabs.length;
      if (event.key === 'Home') next = 0;
      if (event.key === 'End') next = tabs.length - 1;
      if (next === undefined) return;
      event.preventDefault(); tabs[next].click(); tabs[next].focus();
    });
    tab.setAttribute('aria-selected', String(tab.classList.contains('active')));
    tab.tabIndex = tab.classList.contains('active') ? 0 : -1;
    panel.hidden = !tab.classList.contains('active');
  });

  const modal = content.querySelector('[data-product-modal]');
  if (!modal) return;
  // Move the overlay outside the main region so the background can be inert.
  document.body.append(modal);
  let opener;
  const frame = document.querySelector('.workspace-frame');
  const focusables = () => [...modal.querySelectorAll('a[href],button,input,select,textarea,[tabindex="0"]')].filter(el => !el.disabled && el.getClientRects().length);
  function close() {
    modal.hidden = true;
    frame.inert = false;
    document.body.classList.remove('workspace-modal-open');
    opener?.focus();
  }
  document.querySelectorAll('[data-open-product]').forEach(button => button.addEventListener('click', () => {
    opener = button;
    modal.hidden = false;
    document.body.classList.add('workspace-modal-open');
    frame.inert = true;
    (modal.querySelector('input[name="name"]') || focusables()[0] || modal).focus();
  }));
  modal.querySelectorAll('[data-close-product]').forEach(button => button.addEventListener('click', close));
  modal.addEventListener('click', event => { if (event.target === modal) close(); });
  modal.addEventListener('keydown', event => {
    if (event.key === 'Escape') { event.preventDefault(); close(); }
    if (event.key !== 'Tab') return;
    const controls = focusables();
    const first = controls[0], last = controls.at(-1);
    if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
    else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
  });
})();
