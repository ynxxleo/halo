(() => {
  function mountMyGeeFooter() {
    const template = document.getElementById('mygee-footer-template');
    if (!template || document.querySelector('[data-mygee-footer]')) return;

    const composer = document.querySelector('.chat-input-wrap, .ai-fixed-composer');
    if (document.body.classList.contains('no-global-footer') && !composer) return;

    // Older cached theme scripts can still insert the preceding footer.
    document.querySelectorAll('footer.site-footer').forEach(footer => footer.remove());
    let footer = template.content.firstElementChild.cloneNode(true);
    if (composer?.tagName === 'FOOTER') {
      const group = document.createElement('div');
      for (const attribute of footer.attributes) group.setAttribute(attribute.name, attribute.value);
      group.append(...footer.childNodes);
      footer = group;
    }
    const host = composer || document.querySelector('.auth-main, .app-main, .store-main') || document.body;
    host.append(footer);
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', mountMyGeeFooter, {once: true});
  else mountMyGeeFooter();
})();
