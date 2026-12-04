const haloState = JSON.parse(localStorage.getItem('haloState') || '{}');
const saveState = () => localStorage.setItem('haloState', JSON.stringify(haloState));
const toastApp = document.querySelector('.toast-app');
function appToast(message){if(!toastApp)return;toastApp.textContent=message;toastApp.classList.add('show');clearTimeout(appToast.t);appToast.t=setTimeout(()=>toastApp.classList.remove('show'),2200)}

document.querySelectorAll('[data-auth-form]').forEach(form=>form.addEventListener('submit',e=>{
  e.preventDefault();
  const data=new FormData(form);
  haloState.name=data.get('name')||haloState.name||'Maya';
  haloState.email=data.get('email');
  haloState.authed=true;saveState();
  location.href=form.dataset.authForm==='signup'?'onboarding.html':'dashboard.html';
}));
document.querySelector('[data-mobile-menu]')?.addEventListener('click',()=>document.querySelector('.sidebar')?.classList.toggle('open'));
document.querySelectorAll('[data-toggle]').forEach(btn=>btn.addEventListener('click',()=>{btn.classList.toggle('on');appToast(btn.classList.contains('on')?'Link is live':'Link hidden')}));
document.querySelectorAll('[data-app-toast]').forEach(btn=>btn.addEventListener('click',()=>appToast(btn.dataset.appToast)));
document.querySelectorAll('[data-copy-url]').forEach(btn=>btn.addEventListener('click',async()=>{const url=btn.dataset.copyUrl;try{await navigator.clipboard.writeText(url);appToast('MyGee link copied')}catch{appToast(url)}}));

const chatForm=document.querySelector('[data-chat-form]');
if(chatForm){
  const steps=[
    {q:"What should people call you—or your brand?",key:"displayName",quick:["Use my name","Use my brand name"]},
    {q:"Great. In a sentence or two, what do you do and who do you help?",key:"bio",quick:["I’m a creator","I run a small business","I’m a freelancer"]},
    {q:"What are the most important things visitors should be able to do?",key:"goals",quick:["Book a call","See my work","Shop my products","Join my newsletter"]},
    {q:"Drop your key links here. You can paste several, separated by commas.",key:"links",quick:["I’ll add these later"]},
    {q:"Pick a visual direction. I’ll handle the design details.",key:"theme",quick:["Soft & editorial","Bold & digital","Minimal & clean","Warm & playful"]},
    {q:"Last one: choose your MyGee address.",key:"slug",quick:["mygee.ng/maya","Suggest one for me"]}
  ];
  let step=Number(haloState.chatStep||0);const messages=document.querySelector('.chat-messages');const quick=document.querySelector('.quick-replies');const input=chatForm.querySelector('textarea');const progress=document.querySelector('.progress-track i');const count=document.querySelector('[data-step-count]');
  function bot(text){const el=document.createElement('div');el.className='message';el.innerHTML=`<span class="bot-face mygee-bot-mark"><span class="mygee-mark" aria-hidden="true"><img class="mygee-mark__dark" src="/assets/brand/mygee-mark-dark.jpg" width="32" height="32" alt=""><img class="mygee-mark__light" src="/assets/brand/mygee-mark-light.jpg" width="32" height="32" alt=""></span></span><div class="bubble">${text}</div>`;messages.append(el);messages.scrollTop=messages.scrollHeight}
  function user(text){const el=document.createElement('div');el.className='message user';el.innerHTML=`<div class="bubble"></div>`;el.querySelector('.bubble').textContent=text;messages.append(el)}
  function render(){const s=steps[step];progress.style.width=`${((step+1)/steps.length)*100}%`;count.textContent=`Step ${step+1} of ${steps.length}`;quick.innerHTML='';s.quick.forEach(label=>{const b=document.createElement('button');b.type='button';b.textContent=label;b.onclick=()=>submitAnswer(label);quick.append(b)});input.placeholder=step===3?'Paste links or type a response…':'Type your answer…';setTimeout(()=>bot(s.q),250)}
  function submitAnswer(value){if(!value.trim())return;user(value);haloState[steps[step].key]=value;step++;haloState.chatStep=step;saveState();input.value='';quick.innerHTML='';if(step>=steps.length){const typing=document.createElement('div');typing.className='message';typing.innerHTML='<span class="bot-face mygee-bot-mark"><span class="mygee-mark" aria-hidden="true"><img class="mygee-mark__dark" src="/assets/brand/mygee-mark-dark.jpg" width="32" height="32" alt=""><img class="mygee-mark__light" src="/assets/brand/mygee-mark-light.jpg" width="32" height="32" alt=""></span></span><div class="bubble typing"><i></i><i></i><i></i></div>';messages.append(typing);setTimeout(()=>{typing.remove();bot("That’s everything I need. I’ve written your page, organized your links, and matched the design to your style. Let’s see your MyGee.");setTimeout(()=>location.href='review.html',1100)},1000);return}setTimeout(render,450)}
  chatForm.addEventListener('submit',e=>{e.preventDefault();submitAnswer(input.value)});
  const cardIntro=haloState.cardOrdered?' Your Contactless card is reserved too—everything we build here will open when someone taps it.':'';
  bot(`Hey ${haloState.name||'there'}! I’m MyGee. I’ll turn what you share into a polished link in bio.${cardIntro} We’ll do this together—one easy question at a time.`);
  setTimeout(render,500);
}

document.querySelector('[data-publish]')?.addEventListener('click',()=>{haloState.published=true;saveState();location.href='published.html'});

const productModal=document.querySelector('[data-product-modal]');
document.querySelectorAll('[data-open-product]').forEach(btn=>btn.addEventListener('click',()=>productModal.hidden=false));
document.querySelectorAll('[data-close-product]').forEach(btn=>btn.addEventListener('click',()=>productModal.hidden=true));
const imageInput=document.querySelector('[data-product-image]');
imageInput?.addEventListener('change',()=>{
  const file=imageInput.files[0];if(!file)return;
  const reader=new FileReader();reader.onload=()=>{const img=document.querySelector('[data-upload-preview]');img.src=reader.result;img.classList.remove('hidden')};reader.readAsDataURL(file);
});
document.querySelector('[data-product-form]')?.addEventListener('submit',e=>{
  e.preventDefault();const data=new FormData(e.currentTarget);
  haloState.product={name:data.get('productName'),price:data.get('price'),stock:data.get('stock')};saveState();
  productModal.hidden=true;appToast('Product published to your MyGee');
  setTimeout(()=>location.reload(),700);
});
const productList=document.querySelector('[data-product-list]');
if(productList&&haloState.product){const p=haloState.product;const row=document.createElement('div');row.className='product-admin-row';row.innerHTML=`<span class="product-thumb">${p.image?`<img src="${p.image}" alt="">`:'NEW'}</span><div><b></b><br><small>New product</small></div><b>₦${Number(p.price||0).toLocaleString('en-NG')}</b><span class="stock-ok">${p.stock||'Unlimited'} in stock</span><span class="status-pill">Active</span><button class="icon-btn">•••</button>`;row.querySelector('div b').textContent=p.name;productList.prepend(row)}
document.querySelectorAll('[data-commerce-tab]').forEach(btn=>btn.addEventListener('click',()=>{
  document.querySelectorAll('[data-commerce-tab]').forEach(x=>x.classList.remove('active'));btn.classList.add('active');
  document.querySelectorAll('[data-tab-panel]').forEach(x=>x.classList.add('hidden'));document.querySelector(`[data-tab-panel="${btn.dataset.commerceTab}"]`)?.classList.remove('hidden');
}));

let cart=JSON.parse(localStorage.getItem('haloCart')||'[]');
const saveCart=()=>localStorage.setItem('haloCart',JSON.stringify(cart));
function updateCartBadges(){document.querySelectorAll('[data-cart-count]').forEach(x=>x.textContent=cart.reduce((n,i)=>n+i.qty,0))}
updateCartBadges();
document.querySelector('[data-add-cart]')?.addEventListener('click',()=>{
  const existing=cart.find(x=>x.id==='field-guide');if(existing)existing.qty++;else cart.push({id:'field-guide',name:'Thinking in systems',price:38500,qty:1});saveCart();updateCartBadges();appToast('Added to cart');
});
document.querySelector('[data-buy-now]')?.addEventListener('click',()=>{if(!cart.length){cart.push({id:'field-guide',name:'Thinking in systems',price:38500,qty:1});saveCart()}location.href='checkout.html'});
document.querySelectorAll('[data-qty]').forEach(btn=>btn.addEventListener('click',()=>{const display=document.querySelector('[data-qty-value]');let n=Number(display.textContent);n=Math.max(1,n+Number(btn.dataset.qty));display.textContent=n}));
document.querySelector('[data-checkout-form]')?.addEventListener('submit',e=>{e.preventDefault();localStorage.removeItem('haloCart');location.href='order-success.html'});

document.querySelectorAll('[data-card-option]').forEach(option=>option.addEventListener('click',()=>{
  document.querySelectorAll('[data-card-option]').forEach(x=>x.classList.remove('active'));option.classList.add('active');
  haloState.cardColor=option.dataset.cardOption;saveState();
}));
document.querySelector('[data-contactless-order]')?.addEventListener('submit',e=>{
  e.preventDefault();const data=new FormData(e.currentTarget);
  haloState.cardOrdered=true;haloState.cardName=data.get('cardName')||'Your name';haloState.cardColor=haloState.cardColor||'mint';haloState.cardOrder='CT-20841';saveState();
  location.href='signup.html?contactless=ordered';
});
if(document.body.dataset.cardWelcome==='true'&&haloState.cardOrdered){
  document.querySelector('[data-card-welcome]')?.classList.remove('hidden');
}
