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
