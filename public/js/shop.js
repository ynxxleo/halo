const store=document.body.dataset.store;
if(store){
  const key=`halo-wishlist-${store}`;
  let saved=JSON.parse(localStorage.getItem(key)||'[]');
  const drawer=document.querySelector('[data-wishlist-drawer]');
  const count=document.querySelector('[data-wishlist-count]');
  const items=document.querySelector('[data-wishlist-items]');
  const empty=document.querySelector('[data-wishlist-empty]');
  const persist=()=>{localStorage.setItem(key,JSON.stringify(saved));render()};
  const render=()=>{
    count.textContent=saved.length;items.innerHTML='';empty.hidden=saved.length>0;
    document.querySelectorAll('[data-favourite]').forEach(button=>{const active=saved.some(item=>item.id===button.dataset.id);button.classList.toggle('active',active);button.textContent=active?'♥':'♡'});
    saved.forEach(item=>{const row=document.createElement('div');row.className='wishlist-item';const link=document.createElement('a');link.href=item.url;link.textContent=item.name;const remove=document.createElement('button');remove.type='button';remove.textContent='Remove';remove.onclick=()=>{saved=saved.filter(value=>value.id!==item.id);persist()};row.append(link,remove);items.append(row)});
  };
  document.querySelectorAll('[data-favourite]').forEach(button=>button.addEventListener('click',()=>{const item={id:button.dataset.id,name:button.dataset.name,url:button.dataset.url};saved=saved.some(value=>value.id===item.id)?saved.filter(value=>value.id!==item.id):[...saved,item];persist()}));
  document.querySelector('[data-wishlist-open]')?.addEventListener('click',()=>{drawer.classList.add('open');document.body.classList.add('wishlist-open');drawer.setAttribute('aria-hidden','false')});
  document.querySelectorAll('[data-wishlist-close]').forEach(button=>button.addEventListener('click',()=>{drawer.classList.remove('open');document.body.classList.remove('wishlist-open');drawer.setAttribute('aria-hidden','true')}));
  const filter=()=>{const search=document.querySelector('[data-product-search]').value.toLowerCase();const type=document.querySelector('[data-product-filter]').value;document.querySelectorAll('[data-product-card]').forEach(card=>card.hidden=!(card.dataset.name.includes(search)&&(type==='all'||card.dataset.type===type)))};
  document.querySelector('[data-product-search]')?.addEventListener('input',filter);document.querySelector('[data-product-filter]')?.addEventListener('change',filter);render();
}
