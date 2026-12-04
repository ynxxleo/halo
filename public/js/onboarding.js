const backendForm=document.querySelector('[data-backend-chat]');
if(backendForm){
  const questions=[
    "What should people call you—or your brand?",
    "In a sentence or two, what do you do and who do you help?",
    "What are the most important things visitors should be able to do?",
    "Add your important links one per line using: Link name | URL\nExample: Book a consultation | https://cal.com/your-name",
    "Choose a visual direction: soft editorial, bold digital, minimal clean, or warm playful.",
    "Choose the public address for your MyGee page. This is not your email address. Enter a short name such as kemi-studio, which becomes https://mygee.ng/kemi-studio.",
    "Finally, add your social profile URLs—Instagram, X, TikTok, LinkedIn, YouTube, or Facebook—one per line."
  ];
  let step=Number(backendForm.dataset.step||0);
  const existing=Number(backendForm.dataset.existing||0);
  const messages=document.querySelector('.chat-messages');
  const input=backendForm.querySelector('textarea');
  const quick=document.querySelector('.quick-replies');
  const progress=document.querySelector('.progress-track i');
  const count=document.querySelector('[data-step-count]');
  const endpoint=document.querySelector('meta[name="onboarding-endpoint"]').content;
  const token=document.querySelector('meta[name="csrf-token"]').content;
  const add=(role,text)=>{const item=document.createElement('div');item.className=`message ${role==='user'?'user':''}`;item.innerHTML=role==='user'?'<div class="bubble"></div>':'<span class="bot-face mygee-bot-mark"><span class="mygee-mark" aria-hidden="true"><img class="mygee-mark__dark" src="/assets/brand/mygee-mark-dark.jpg" width="32" height="32" alt=""><img class="mygee-mark__light" src="/assets/brand/mygee-mark-light.jpg" width="32" height="32" alt=""></span></span><div class="bubble"></div>';item.querySelector('.bubble').textContent=text;messages.append(item);messages.scrollTop=messages.scrollHeight};
  const render=()=>{progress.style.width=`${((step+1)/questions.length)*100}%`;count.textContent=`Step ${step+1} of ${questions.length}`;if(!existing)add('assistant',questions[step]);quick.innerHTML='';};
  const updatePreview=(answer,currentStep)=>{
    if(currentStep===0){
      const name=document.querySelector('[data-preview-name]'),avatar=document.querySelector('[data-preview-avatar]');
      if(name)name.textContent=answer;if(avatar)avatar.textContent=answer.trim().slice(0,2).toUpperCase();
    }
    if(currentStep===1){const bio=document.querySelector('[data-preview-bio]');if(bio)bio.textContent=answer;}
    if(currentStep===3){
      const wrap=document.querySelector('[data-preview-links]');if(!wrap)return;
      const links=answer.split(/[,\n]+/).map(value=>value.trim()).filter(Boolean).slice(0,3);
      wrap.innerHTML='';links.forEach(value=>{const link=document.createElement('div');link.className='mini-link';const [name,url]=value.includes('|')?value.split('|',2).map(part=>part.trim()):['',value];try{link.textContent=name||new URL(url.match(/^https?:\/\//)?url:`https://${url}`).hostname}catch{link.textContent=name||url}wrap.append(link)});
    }
  };
  backendForm.addEventListener('submit',async event=>{
    event.preventDefault();const content=input.value.trim();if(!content)return;
    add('user',content);updatePreview(content,step);input.value='';input.disabled=true;
    try{
      const response=await fetch(endpoint,{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':token},body:JSON.stringify({content,step})});
      if(!response.ok)throw new Error('Unable to save that response.');
      const data=await response.json();
      if(data.complete){add('assistant',data.reply);window.setTimeout(()=>location.href=data.redirect,900);return;}
      step++;add('assistant',data.reply);progress.style.width=`${((step+1)/questions.length)*100}%`;count.textContent=`Step ${step+1} of ${questions.length}`;input.placeholder=step===3?'Link name | https://example.com (one per line)':step===5?'Choose a short public address, e.g. kemi-studio':'Type your answer…';
    }catch(error){add('assistant',error.message+' Please try again.');}
    finally{input.disabled=false;input.focus();}
  });
  if(!existing)add('assistant',"Hey! I’m MyGee. I’ll save each answer and build your page as we chat.");
  window.setTimeout(render,300);
}
