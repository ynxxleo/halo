document.querySelectorAll('[data-account-ai-language]').forEach(form=>{
  const select=form.querySelector('select[name="language_preference"]');
  const status=form.querySelector('[data-ai-language-status]');
  const token=form.querySelector('input[name="_token"]')?.value;
  if(!select||!status||!token)return;
  const languages={en:'English',pcm:'Nigerian Pidgin',auto:'Automatic language detection'};
  let savedValue=form.dataset.savedValue||select.value;
  const save=async()=>{
    if(select.disabled)return;
    const value=select.value;
    if(value===savedValue)return;
    select.disabled=true;form.setAttribute('aria-busy','true');
    select.removeAttribute('aria-invalid');status.removeAttribute('data-error');status.textContent='Saving reply language…';
    try{
      const response=await fetch(form.action,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':token},body:JSON.stringify({language_preference:value})});
      const data=await response.json();
      if(!response.ok||!Object.hasOwn(languages,data.language_preference))throw new Error('save_failed');
      savedValue=data.language_preference;select.value=savedValue;form.dataset.savedValue=savedValue;
      status.textContent=`Reply language saved: ${languages[savedValue]}.`;
    }catch(error){
      select.value=savedValue;status.dataset.error='true';
      status.textContent='Your reply language couldn’t be saved. Please refresh the page and try again.';
    }finally{
      select.disabled=false;form.removeAttribute('aria-busy');
    }
  };
  select.addEventListener('change',save);
  form.addEventListener('submit',event=>{event.preventDefault();save()});
});

const aiForm=document.querySelector('[data-account-ai-form]');
if(aiForm){
  const messages=document.querySelector('[data-ai-messages]');
  const input=aiForm.querySelector('textarea');
  const endpoint=document.querySelector('meta[name="halo-ai-endpoint"]').content;
  const token=document.querySelector('meta[name="csrf-token"]').content;

  const escapeHtml=value=>value.replace(/[&<>"']/g,char=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char]));
  const inline=value=>escapeHtml(value)
    .replace(/`([^`]+)`/g,'<code>$1</code>')
    .replace(/\*\*([^*]+)\*\*/g,'<strong>$1</strong>')
    .replace(/__([^_]+)__/g,'<strong>$1</strong>')
    .replace(/\*([^*]+)\*/g,'<em>$1</em>');
  const formatMessage=text=>{
    const lines=text.replace(/\r\n?/g,'\n').split('\n');
    let html='',list=null;
    const closeList=()=>{if(list){html+=`</${list}>`;list=null}};
    for(const raw of lines){
      const line=raw.trim();
      if(!line){closeList();continue}
      const heading=line.match(/^(#{1,3})\s+(.+)$/);
      const ordered=line.match(/^\d+[.)]\s+(.+)$/);
      const bullet=line.match(/^[-*•]\s+(.+)$/);
      if(heading){closeList();const level=Math.min(heading[1].length+2,5);html+=`<h${level}>${inline(heading[2])}</h${level}>`}
      else if(ordered){if(list!=='ol'){closeList();list='ol';html+='<ol>'}html+=`<li>${inline(ordered[1])}</li>`}
      else if(bullet){if(list!=='ul'){closeList();list='ul';html+='<ul>'}html+=`<li>${inline(bullet[1])}</li>`}
      else{closeList();html+=`<p>${inline(line)}</p>`}
    }
    closeList();
    return html;
  };

  const add=(role,text,animate=false)=>{
    const row=document.createElement('div');
    row.className=`message ${role==='user'?'user':''}`;
    if(role!=='user'){
      const face=document.createElement('span');
      face.className='bot-face mygee-bot-mark';face.innerHTML='<span class="mygee-mark" aria-hidden="true"><img class="mygee-mark__dark" src="/assets/brand/mygee-mark-dark.jpg" width="32" height="32" alt=""><img class="mygee-mark__light" src="/assets/brand/mygee-mark-light.jpg" width="32" height="32" alt=""></span>';row.append(face);
    }
    const bubble=document.createElement('div');
    bubble.className=`bubble ${role==='assistant'?'ai-rich-text':''}`;row.append(bubble);messages.append(row);
    if(animate){
      let index=0;
      const type=()=>{
        bubble.textContent=text.slice(0,index+=2);
        messages.scrollTop=messages.scrollHeight;
        if(index<text.length)requestAnimationFrame(type);
        else bubble.innerHTML=formatMessage(text);
      };
      type();
    }else if(role==='assistant')bubble.innerHTML=formatMessage(text);
    else bubble.textContent=text;
    messages.scrollTop=messages.scrollHeight;
    return {row,bubble};
  };

  const showTyping=()=>{
    const item=add('assistant','');
    item.row.classList.add('ai-typing-row');
    item.bubble.innerHTML='<span class="typing" aria-label="MyGee is typing"><i></i><i></i><i></i></span>';
    return item.row;
  };

  const addAttachment=data=>{
    if(!data?.attachment)return;
    const link=document.createElement('a');
    link.className='ai-download-card';
    link.href=data.attachment.url;
    link.download=data.attachment.filename||'';
    const icon=document.createElement('span');icon.textContent='↓';
    const copy=document.createElement('div');
    const title=document.createElement('b');title.textContent=data.attachment.label;
    const filename=document.createElement('small');filename.textContent=data.attachment.filename||'Download file';
    copy.append(title,filename);link.append(icon,copy);messages.append(link);
    messages.scrollTop=messages.scrollHeight;
  };

  const addAction=data=>{
    if(!data?.action)return;
    const link=document.createElement('a');link.className='ai-action-card';link.href=data.action.url;
    const icon=document.createElement('span');icon.textContent='↗';const label=document.createElement('b');label.textContent=data.action.label;
    link.append(icon,label);messages.append(link);messages.scrollTop=messages.scrollHeight;
  };

  const send=async content=>{
    if(!content||input.disabled)return;
    add('user',content);input.value='';input.disabled=true;
    const indicator=showTyping();
    try{
      const response=await fetch(endpoint,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':token},body:JSON.stringify({content})});
      const data=await response.json();
      if(!response.ok)throw new Error(data.message||'I’m sorry, I’m having trouble responding right now. Please try again in a moment.');
      indicator.remove();add('assistant',data.reply,true);addAttachment(data);addAction(data);
    }catch(error){
      indicator.remove();add('assistant',error.message,true);
    }finally{
      input.disabled=false;input.focus();
    }
  };

  aiForm.addEventListener('submit',event=>{event.preventDefault();send(input.value.trim())});
  document.querySelectorAll('.account-ai-context .quick-replies button').forEach(button=>button.addEventListener('click',()=>send(button.textContent)));
  messages.scrollTop=messages.scrollHeight;
}
