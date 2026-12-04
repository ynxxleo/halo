const savedTheme=localStorage.getItem('haloTheme');
if(location.pathname==='/login')document.addEventListener('DOMContentLoaded',()=>{const box=document.querySelector('.auth-box');const form=box?.querySelector('form');if(box&&form){const link=document.createElement('a');link.href='/login/whatsapp';link.className='ghost-btn wide whatsapp-login-button';link.textContent='Continue with WhatsApp';box.insertBefore(link,form)}});
document.documentElement.dataset.theme=savedTheme||'light';

function addPasswordToggles(){
  document.querySelectorAll('input[type="password"]').forEach(input=>{
    if(input.parentElement?.classList.contains('password-field-wrap'))return;
    const wrap=document.createElement('div');
    wrap.className='password-field-wrap';
    input.parentNode.insertBefore(wrap,input);
    wrap.append(input);
    const toggle=document.createElement('button');
    toggle.type='button';
    toggle.className='password-toggle';
    toggle.setAttribute('aria-label','Show password');
    toggle.setAttribute('aria-pressed','false');
    toggle.textContent='Show';
    toggle.addEventListener('click',()=>{
      const showing=input.type==='text';
      input.type=showing?'password':'text';
      toggle.textContent=showing?'Show':'Hide';
      toggle.setAttribute('aria-label',showing?'Show password':'Hide password');
      toggle.setAttribute('aria-pressed',String(!showing));
    });
    wrap.append(toggle);
  });
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',addPasswordToggles);
else addPasswordToggles();

const preloader=document.querySelector('.page-preloader');
const preloaderStarted=performance.now();
window.addEventListener('load',()=>{
  const elapsed=performance.now()-preloaderStarted;
  window.setTimeout(()=>{
    preloader?.classList.add('is-ready');
    window.setTimeout(()=>preloader?.remove(),450);
  },Math.max(0,380-elapsed));
});

const themeButton=document.createElement('button');
themeButton.className='theme-toggle';
themeButton.type='button';
themeButton.setAttribute('aria-label','Toggle dark mode');
themeButton.innerHTML='<span aria-hidden="true"></span>';
document.body.append(themeButton);

function syncThemeButton(){
  const dark=document.documentElement.dataset.theme==='dark';
  themeButton.querySelector('span').textContent=dark?'☀':'☾';
  themeButton.title=dark?'Use light mode':'Use dark mode';
}
syncThemeButton();
themeButton.addEventListener('click',()=>{
  const next=document.documentElement.dataset.theme==='dark'?'light':'dark';
  document.documentElement.dataset.theme=next;localStorage.setItem('haloTheme',next);syncThemeButton();
});

const observer=new IntersectionObserver(entries=>entries.forEach(entry=>{
  if(entry.isIntersecting){entry.target.classList.add('reveal-in');observer.unobserve(entry.target)}
}),{threshold:.08,rootMargin:'0px 0px -25px'});
document.querySelectorAll('main section, main article, .card, .feature, .template-card, .step-card').forEach((el,index)=>{
  el.classList.add('reveal');el.style.setProperty('--reveal-delay',`${Math.min(index%6,5)*45}ms`);observer.observe(el);
});

const haloFooter=document.createElement('footer');
haloFooter.className='site-footer';
haloFooter.innerHTML=`
  <a class="site-footer-brand" href="/"><span class="mygee-mark" aria-hidden="true"><img class="mygee-mark__dark" src="/assets/brand/mygee-mark-dark.jpg" width="32" height="32" alt=""><img class="mygee-mark__light" src="/assets/brand/mygee-mark-light.jpg" width="32" height="32" alt=""></span><span>MyGee</span></a>
  <nav aria-label="Legal links">
    <a href="/contact">Contact</a>
    <a href="/terms">Terms of Service</a>
    <a href="/legal">Legal</a>
    <a href="/copyright">Copyright</a>
  </nav>
  <small>© ${new Date().getFullYear()} MyGee. All rights reserved.</small>`;

const footerHost=
  document.querySelector('.chat-input-wrap') ||
  document.querySelector('.ai-fixed-composer') ||
  document.querySelector('.auth-main') ||
  document.querySelector('.app-main') ||
  document.querySelector('.store-main') ||
  document.body;
if(!document.body.classList.contains('no-global-footer'))footerHost.append(haloFooter);
