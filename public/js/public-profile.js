(() => {
  'use strict';

  const frame = document.querySelector('.profile-frame');
  if (!frame) return;

  const themeHost = frame.querySelector('[data-profile-theme]');
  const themeToggle = document.querySelector('.theme-toggle');
  if (themeHost && themeToggle) themeHost.append(themeToggle);
  const darkProfile = ['theme-noir-portfolio', 'theme-monochrome-luxury', 'theme-neon-grid']
    .some(theme => document.body.classList.contains(theme));
  let hasSavedTheme = true;
  try {
    hasSavedTheme = window.localStorage.getItem('haloTheme') !== null;
  } catch {
    // An inaccessible preference should not be replaced with a new saved value.
  }
  if (darkProfile && !hasSavedTheme) {
    document.documentElement.dataset.theme = 'dark';
    if (typeof window.syncThemeButton === 'function') window.syncThemeButton();
    else if (themeToggle) {
      const icon = themeToggle.querySelector('span');
      if (icon) icon.textContent = '☀';
      themeToggle.title = 'Use light mode';
    }
  }

  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  const toast = document.querySelector('[data-profile-toast]');
  let toastTimer;
  function announce(message, duration = 5000) {
    if (!toast) return;
    window.clearTimeout(toastTimer);
    toast.textContent = message;
    toast.classList.add('is-visible');
    toastTimer = window.setTimeout(() => {
      toast.classList.remove('is-visible');
      toast.textContent = '';
    }, duration);
  }

  const items = Array.from(frame.querySelectorAll('[data-profile-item]'));
  const discovery = frame.querySelector('[data-profile-discovery]');
  const searchForm = frame.querySelector('[data-profile-search]');
  const searchInput = searchForm?.querySelector('input[name="q"]');
  const filters = Array.from(frame.querySelectorAll('[data-profile-filter]'));
  const resultSections = Array.from(frame.querySelectorAll('[data-profile-results-section]'));
  const resultsStatus = frame.querySelector('[data-profile-results]');
  const emptyState = frame.querySelector('[data-profile-empty]');
  const resetButton = frame.querySelector('[data-profile-reset]');
  const searchableText = new Map(items.map(item => [item, (item.dataset.profileSearchText || '').toLocaleLowerCase()]));
  let selectedFilter = 'all';

  function applyDiscovery() {
    const query = (searchInput?.value || '').trim().toLocaleLowerCase();
    const searching = query !== '' || selectedFilter !== 'all';
    const terms = query.split(/\s+/u).filter(Boolean);
    let linkCount = 0;
    let productCount = 0;
    let bookingCount = 0;

    items.forEach(item => {
      const matchesKind = selectedFilter === 'all' || item.dataset.profileKind === selectedFilter;
      const matchesSearch = terms.every(term => searchableText.get(item).includes(term));
      item.hidden = !matchesKind || !matchesSearch;
      if (!item.hidden) {
        if (item.dataset.profileKind === 'link') linkCount += 1;
        if (item.dataset.profileKind === 'product') productCount += 1;
        if (item.dataset.profileKind === 'booking') bookingCount += 1;
      }
    });

    filters.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.profileFilter === selectedFilter)));
    resultSections.forEach(section => {
      const sectionItems = Array.from(section.querySelectorAll('[data-profile-item]'));
      section.hidden = sectionItems.length ? sectionItems.every(item => item.hidden) : searching;
    });

    const total = linkCount + productCount + bookingCount;
    if (emptyState) emptyState.hidden = !searching || total > 0;
    if (resultsStatus) {
      resultsStatus.hidden = !searching;
      resultsStatus.textContent = searching
        ? `${total} ${total === 1 ? 'result' : 'results'} found: ${linkCount} ${linkCount === 1 ? 'link' : 'links'} and ${productCount} ${productCount === 1 ? 'product' : 'products'}${bookingCount ? ` and ${bookingCount} ${bookingCount === 1 ? 'booking' : 'bookings'}` : ''}.`
        : '';
    }
    window.requestAnimationFrame(updateActiveSection);
  }

  function resetDiscovery() {
    selectedFilter = 'all';
    if (searchInput) searchInput.value = '';
    applyDiscovery();
  }

  if (items.length && discovery) {
    discovery.hidden = false;
    const initialQuery = new URLSearchParams(window.location.search).get('q');
    if (initialQuery && searchInput) searchInput.value = initialQuery.slice(0, 160);
    searchInput?.addEventListener('input', applyDiscovery);
    searchForm?.addEventListener('submit', event => {
      event.preventDefault();
      applyDiscovery();
      const destination = resultSections.find(section => !section.hidden && section.querySelector('[data-profile-item]:not([hidden])'))
        || (emptyState && !emptyState.hidden ? emptyState : null);
      destination?.scrollIntoView({ behavior: reducedMotion.matches ? 'auto' : 'smooth', block: 'start' });
    });
    filters.forEach(button => button.addEventListener('click', () => {
      selectedFilter = button.dataset.profileFilter;
      applyDiscovery();
    }));
    resetButton?.addEventListener('click', () => {
      resetDiscovery();
      searchInput?.focus();
    });
  }

  const sectionLinks = Array.from(frame.querySelectorAll('[data-profile-section]'));
  const sections = sectionLinks.map(link => ({
    link,
    section: document.getElementById(link.dataset.profileSection),
  })).filter(item => item.section && frame.contains(item.section));

  function setActiveSection(id) {
    sections.forEach(({ link, section }) => {
      if (section.id === id) link.setAttribute('aria-current', 'location');
      else link.removeAttribute('aria-current');
    });
  }

  function updateActiveSection() {
    const visible = sections.filter(({ section }) => !section.hidden && section.getClientRects().length)
      .map(({ section }) => ({ section, top: section.getBoundingClientRect().top }))
      .sort((first, second) => first.top - second.top);
    if (!visible.length) return;
    const reference = window.innerHeight * 0.3;
    let active = visible[0].section;
    visible.forEach(({ section, top }) => {
      if (top <= reference) active = section;
    });
    setActiveSection(active.id);
  }

  sections.forEach(({ link, section }) => link.addEventListener('click', event => {
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    if (section.hidden) resetDiscovery();
    setActiveSection(section.id);
    section.tabIndex = -1;
    section.focus({ preventScroll: true });
    section.scrollIntoView({ behavior: reducedMotion.matches ? 'auto' : 'smooth', block: 'start' });
    const url = new URL(window.location.href);
    url.hash = section.id;
    window.history.replaceState(null, '', url);
  }));

  if ('IntersectionObserver' in window) {
    const sectionObserver = new IntersectionObserver(updateActiveSection, {
      root: null,
      rootMargin: '-20% 0px -60% 0px',
      threshold: 0,
    });
    sections.forEach(({ section }) => sectionObserver.observe(section));
  } else {
    let scrollQueued = false;
    window.addEventListener('scroll', () => {
      if (scrollQueued) return;
      scrollQueued = true;
      window.requestAnimationFrame(() => {
        updateActiveSection();
        scrollQueued = false;
      });
    }, { passive: true });
  }
  window.addEventListener('resize', updateActiveSection, { passive: true });

  function canonicalShareUrl() {
    const canonical = document.querySelector('meta[name="profile-share-url"]')?.content
      || document.querySelector('link[rel="canonical"]')?.href;
    try {
      const url = new URL(canonical || window.location.pathname, window.location.origin);
      if (!['http:', 'https:'].includes(url.protocol)) throw new Error('Unsupported profile URL');
      url.search = '';
      url.hash = '';
      return url.href;
    } catch {
      return `${window.location.origin}${window.location.pathname}`;
    }
  }

  let sharing = false;
  frame.querySelectorAll('[data-profile-share]').forEach(button => button.addEventListener('click', async () => {
    if (sharing) return;
    sharing = true;
    button.setAttribute('aria-busy', 'true');
    const url = canonicalShareUrl();
    const name = document.querySelector('#profile-name')?.textContent.trim();
    const shareData = { title: name ? `${name} on MyGee` : 'MyGee profile', url };

    try {
      if (typeof navigator.share === 'function') {
        try {
          await navigator.share(shareData);
          return;
        } catch (error) {
          if (error?.name === 'AbortError') return;
        }
      }
      try {
        if (!navigator.clipboard?.writeText) throw new Error('Clipboard unavailable');
        await navigator.clipboard.writeText(url);
        announce('Profile link copied. Share it with someone new.');
      } catch {
        announce(`Copy this profile link: ${url}`, 10000);
      }
    } finally {
      sharing = false;
      button.removeAttribute('aria-busy');
    }
  }));

  if (items.length) applyDiscovery();
  else updateActiveSection();
})();
