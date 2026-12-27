(() => {
  const finish = document.getElementById('finish');
  const options = document.querySelectorAll('.mygee-public-workspace [data-card-option]');
  if (!finish || !options.length) return;
  const preview = document.querySelector('.order-preview .nfc-card');
  const sync = () => {
    options.forEach(option => {
      const selected = option.dataset.cardOption === finish.value;
      option.classList.toggle('active', selected);
      option.setAttribute('aria-pressed', String(selected));
    });
    if (preview) preview.dataset.finish = finish.value;
  };
  options.forEach(option => option.addEventListener('click', () => {
    if (![...finish.options].some(choice => choice.value === option.dataset.cardOption)) return;
    finish.value = option.dataset.cardOption;
    finish.dispatchEvent(new Event('change', {bubbles: true}));
  }));
  finish.addEventListener('change', sync);
  sync();
  const name = document.getElementById('card-name');
  const printedName = document.querySelector('[data-public-card-name]');
  if (name && printedName) name.addEventListener('input', () => { printedName.textContent = name.value.trim() || 'Your name'; });
})();
