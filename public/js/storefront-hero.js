(() => {
  const hero = document.querySelector('.storefront-campaign');
  if (!hero) return;
  const theme = document.querySelector('.theme-toggle');
  if (theme) hero.querySelector('[data-storefront-theme]')?.append(theme);
  const drawer = document.querySelector('[data-wishlist-drawer]');
  const main = document.querySelector('.store-main');
  const opener = document.querySelector('[data-wishlist-open]');
  const closer = drawer?.querySelector('[data-wishlist-close]');
  if (!drawer || !opener || !closer) return;
  function focusDrawer() {
    if (drawer.classList.contains('open') && !drawer.contains(document.activeElement)) closer.focus();
  }
  drawer.addEventListener('transitionend', event => {
    if (event.propertyName === 'transform') focusDrawer();
  });
  function synchronize() {
    const open = drawer.classList.contains('open');
    drawer.inert = !open;
    main.inert = open;
    opener.setAttribute('aria-expanded', String(open));
    if (open) {
      drawer.setAttribute('role', 'dialog');
      drawer.setAttribute('aria-modal', 'true');
      requestAnimationFrame(() => requestAnimationFrame(focusDrawer));
    } else {
      drawer.removeAttribute('role'); drawer.removeAttribute('aria-modal');
      if (drawer.contains(document.activeElement)) requestAnimationFrame(() => opener.focus());
    }
  }
  new MutationObserver(synchronize).observe(drawer, {attributes:true,attributeFilter:['class']});
  document.addEventListener('keydown', event => {
    if (!drawer.classList.contains('open')) return;
    if (event.key === 'Escape') { event.preventDefault(); closer.click(); }
    if (event.key === 'Tab') {
      const controls = Array.from(drawer.querySelectorAll('a,button')).filter(el => el.getClientRects().length);
      const first = controls[0], last = controls.at(-1);
      if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
      else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    }
  });
  synchronize();
})();
