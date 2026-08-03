const savedTheme=localStorage.getItem('haloTheme');
const systemDark=window.matchMedia?.('(prefers-color-scheme: dark)').matches;
document.documentElement.dataset.theme=savedTheme||(systemDark?'dark':'light');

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
