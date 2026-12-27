(() => {
  const theme = document.querySelector('.theme-toggle');
  if (theme) document.querySelector('[data-onboarding-theme]')?.append(theme);
  const targets = {display_name:'name',bio:'bio',slug:'slug','store-title':'store-title','product-name':'product-name','product-price':'product-price','booking-name':'booking-name','booking-description':'booking-description',duration:'duration','booking-price':'booking-price'};
  document.querySelectorAll('[data-preview-input]').forEach(input => {
    const key = targets[input.dataset.previewInput] || input.dataset.previewInput;
    const update = () => {
      const output = document.querySelector(`[data-preview-${key}]`);
      if (output) output.textContent = ['product-price','booking-price'].includes(key) ? Number(input.value || 0).toLocaleString('en-NG') : (input.value || input.placeholder || 'Your page');
      if (key === 'name') { const initials = document.querySelector('[data-preview-initials]'); if (initials) initials.textContent = (input.value || 'You').slice(0,2).toUpperCase(); }
    };
    input.addEventListener('input', update);
  });
  document.querySelectorAll('[data-preview-link-input]').forEach(input => input.addEventListener('input', () => {
    const output = document.querySelector(`[data-preview-link="${input.dataset.previewLinkInput}"]`);
    if (output) { output.hidden = !input.value.trim(); output.querySelector('b').textContent = input.value; }
  }));
  const socials = document.querySelector('[data-social-fields]');
  if (socials) {
    const hosts = new Set(JSON.parse(socials.dataset.socialHosts || '[]'));
    const normalize = input => {
      const value = input.value.trim(), platform = input.dataset.socialPlatform;
      if (!value) return '';
      let url = value;
      if (!/^https?:\/\//i.test(value)) {
        const bare = value.startsWith('//') ? value.slice(2) : value;
        const host = bare.split(/[/?#]/,1)[0].toLowerCase().replace(/^(www|m|mobile)\./,'');
        if (hosts.has(host)) url = 'https://' + bare;
        else if ((platform === 'linkedin' && /^(in|company|school|showcase)\/[\p{L}\p{N}._-]+\/?$/u.test(value)) || (platform === 'youtube' && /^(channel|c|user)\/[\p{L}\p{N}._-]+\/?$/u.test(value))) url = 'https://www.' + platform + '.com/' + value;
        else {
          const handle = value.startsWith('@') ? value.slice(1) : value;
          if (!/^[\p{L}\p{N}_][\p{L}\p{N}._-]*$/u.test(handle)) return '';
          url = input.dataset.socialPrefix + encodeURIComponent(handle);
        }
      }
      try {
        const parsed = new URL(url);
        return ['http:','https:'].includes(parsed.protocol) && parsed.hostname && !/\s/.test(url) && url.length <= 2048 ? url : '';
      } catch { return ''; }
    };
    socials.querySelectorAll('[data-social-platform]').forEach(input => {
      const field = input.closest('.onboarding-field');
      const hint = field.querySelector('[data-social-hint]');
      const status = field.querySelector('[data-social-status]');
      const example = hint.textContent;
      const update = () => {
        const url = normalize(input), invalid = !!input.value.trim() && !url;
        input.setCustomValidity(invalid ? 'Enter a username or a complete http:// or https:// profile link.' : '');
        if (invalid) input.setAttribute('aria-invalid','true'); else input.removeAttribute('aria-invalid');
        hint.textContent = url ? 'Your page link: ' + url : example;
        if (status) status.hidden = !url;
        field.classList.toggle('has-social-profile', !!url);
        const output = document.querySelector(`[data-preview-social="${input.dataset.socialPlatform}"]`);
        if (output) {
          output.hidden = !url;
          if (url) output.href = url; else output.removeAttribute('href');
          const group = output.closest('[data-preview-socials]');
          group.hidden = !group.querySelector('[data-preview-social]:not([hidden])');
        }
      };
      input.addEventListener('input',update); update();
    });
  }
  const objectUrls = new Map();
  document.querySelectorAll('[data-preview-file]').forEach(input => input.addEventListener('change', () => {
    const file = input.files?.[0], key = input.dataset.previewFile;
    const output = document.querySelector(key === 'avatar' ? '[data-preview-avatar]' : '[data-preview-product-image]');
    if (!output || !file || !/^image\/(jpeg|png|webp)$/.test(file.type)) return;
    if (objectUrls.has(key)) URL.revokeObjectURL(objectUrls.get(key));
    const url = URL.createObjectURL(file); objectUrls.set(key,url); output.src = url; output.hidden = false;
  }));
  window.addEventListener('pagehide', () => objectUrls.forEach(url => URL.revokeObjectURL(url)));
  document.querySelectorAll('input[name=theme]').forEach(input => input.addEventListener('change', () => {
    document.querySelector('.onboarding-phone-preview')?.setAttribute('data-preview-theme',input.value);
  }));
  const type = document.querySelector('[data-product-type]');
  if (type) {
    const sync = () => { const field = document.querySelector('[data-digital-file]'); if (field) field.hidden = type.value !== 'digital'; };
    type.addEventListener('change',sync);sync();
  }
  const errors = document.querySelector('[data-onboarding-errors]');
  if (errors) errors.focus();
})();
