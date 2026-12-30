(()=>{
 const root=document.getElementById('ut-studio');
 if(!root||!root.dataset.edit)return;
 const {__}=wp.i18n;
 const make=(tag,text,cls)=>{
  const node=document.createElement(tag);if(text)node.textContent=text;if(cls)node.className=cls;return node;
 };
 const button=(text,fn)=>{const b=make('button',text);b.type='button';b.onclick=fn;return b;};
 const edit=()=>{const b=button(__('Edit link','urltrims'));b.className='utr-edit';return b;};
 document.addEventListener('uta-created',({detail})=>{
  if(!root.contains(detail.box))return;
  detail.box.querySelector('.utr-edit')?.remove();detail.box.append(edit());
 });
 const modal=make('dialog',null,'utr-modal'),heading=make('h2'),status=make('p'),form=make('form');
 const close=button(__('Close','urltrims'),()=>modal.close());
 status.setAttribute('role','status');heading.id='utr-title';modal.setAttribute('aria-labelledby',heading.id);
 modal.append(close,heading,status,form);root.append(modal);
 let seq=0,busy=false;
 modal.oncancel=e=>{if(busy)e.preventDefault();};
 modal.onclose=()=>{seq++;};
 async function api(params){
  const response=await fetch(window.ajaxurl,{method:'POST',body:new URLSearchParams({action:'urltrims_route',_ajax_nonce:root.dataset.nonce,...params})});
  const result=await response.json();
  const errors={taken:__('This link changed. Close and reopen it before saving.','urltrims'),auth:__('Reconnect URLTrims in Settings.','urltrims'),invalid:__('Check the URLs, country codes and percentages. Avoid duplicate destinations.','urltrims'),denied:__('Check your account permissions and site connection in Settings.','urltrims'),missing:__('Link not found. Use Check links in My Links before creating a replacement.','urltrims')};
  if(!result.success)throw Error(errors[result.data]||__('Cannot confirm the change. Reopen the link to check it.','urltrims'));
  return result.data;
 }
 const input=(type,value,label)=>{
  const n=make('input');n.type=type;n.required=true;n.value=value??'';n.placeholder=label;n.setAttribute('aria-label',label);
  if(type==='url'){n.maxLength=2048;n.pattern='https?://.+';}
  if(type==='number'){n.min=1;n.max=100;n.step=1;}
  return n;
 };
 function group(kind,rules,host=form){
  const geo=kind==='geo',panel=make('details'),rows=make('div'),total=make('p'),label=geo?__('Country targeting','urltrims'):__('Traffic split','urltrims');
  const add=button(geo?__('+ Add country','urltrims'):__('+ Add destination','urltrims'),()=>{
   if(!geo&&!rows.children.length){row({url:host.querySelector('input').value,weight:50});row({weight:50});}
   else row({});
   rows.lastChild.querySelector('input').focus();
  });
  const update=()=>{
   const values=[...rows.children],sums=new Map();
   for(const r of values){const key=geo?r.firstChild.value.trim().toUpperCase():'AB';sums.set(key,(sums.get(key)||0)+Number(r.querySelector('[type=number]').value));}
   total.textContent=Array.from(sums,([k,v])=>(geo?k+' ':'')+v+'% / 100%'+(geo&&v<=100?' · '+(100-v)+'% to main URL':'')).join(' · ');
   add.disabled=values.length>=(geo?50:20);
   return (!values.length||geo||values.length>=2)&&[...sums.values()].every(n=>geo?n>0&&n<=100:n===100);
  };
  function row(rule){
   const line=make('div',null,'utr-row');
   if(geo){const code=input('text',rule.country,__('Country code, e.g. IN','urltrims'));code.maxLength=2;code.pattern='[a-zA-Z]{2}';code.placeholder='IN';line.append(code);}
   const u=input('url',rule.url,'https://…'),pct=input('number',geo?rule.percent||100:rule.weight,__('Share (%)','urltrims'));
   line.append(u,pct,make('span','%'),button(__('Remove','urltrims'),()=>{line.remove();update();}));
   rows.append(line);update();
  }
  panel.append(make('summary',label),make('p',geo?__('Use two-letter codes such as IN or US. Use up to 100% per country. The rest goes directly to the main URL. Country rules run first.','urltrims'):__('Use at least two destinations totaling 100%. These receive traffic left after country and device rules. Include the main URL here if it should receive a share.','urltrims')),rows,total,add);
  rows.oninput=update;if(!geo&&rules.length){
    const sum=rules.reduce((n,r)=>n+r.weight,0);
    if(sum!==100){
     const shares=rules.map(r=>Math.max(1,Math.floor(100*r.weight/sum)));
     let left=100-shares.reduce((a,b)=>a+b,0);
     while(left){const gaps=rules.map((r,i)=>left<0?(shares[i]>1?shares[i]-100*r.weight/sum:-Infinity):100*r.weight/sum-shares[i]);const i=gaps.indexOf(Math.max(...gaps));shares[i]+=Math.sign(left);left-=Math.sign(left)}
     rules=rules.map((r,i)=>({...r,weight:shares[i]}));
     panel.append(make('p','Rounded preview. Original weights are kept until you change this split.'));
    }
   }
   rules.forEach(row);panel.open=rules.length>0;host.append(panel);
  const fingerprint=()=>JSON.stringify([...rows.querySelectorAll('input')].map(i=>i.value)),initial=fingerprint();
  return ()=>{
   if(host===form&&fingerprint()===initial)return undefined;
   if(!update()){panel.open=true;throw Error(label+' · '+__('Check the number of rows and total percentages.','urltrims'));}
   return JSON.stringify([...rows.children].map(line=>{
    const url=line.querySelector('[type=url]').value,weight=Number(line.querySelector('[type=number]').value);
    return geo?{url,percent:weight,country:line.firstChild.value.toUpperCase()}:{url,weight};
   }));
  };
 }
 root.utGroup=group;
 root.addEventListener('click',async event=>{
  const trigger=event.target.closest('.utr-edit');if(!trigger||busy)return;
  const box=trigger.closest('article'),slug=box.dataset.slug,item=box.dataset.id||'0',id=++seq;
  heading.textContent='urltrims.com/'+slug;status.textContent=__('Loading link…','urltrims');form.replaceChildren();modal.showModal();
  try{
   const data=await api({op:'read',slug,item});if(id!==seq||!modal.open)return;
   status.textContent='';
   const label=make('label',__('Destination URL','urltrims')),url=input('url',data.url,__('Destination URL','urltrims'));
   label.append(url);form.append(label);
   const getters={};
   if(data.access.traffic_split)getters.ab=group('ab',data.rules?.ab||[]);
   if(data.access.country_redirects)getters.geo=group('geo',data.rules?.geo||[]);
   if(!data.access.traffic_split||!data.access.country_redirects)form.append(make('p',__('Only routing options enabled for this account are editable. Other rules stay unchanged.','urltrims')));
   form.append(make('p',__('Saving changes live redirects for this short link and its QR code. URLs and routing rules are sent to URLTrims.','urltrims')),make('button',__('Save changes','urltrims'),'ut-main'));
   form.oninvalid=null;
   form.onsubmit=async e=>{
    e.preventDefault();if(busy)return;
    try{
     const fields={op:'save',slug,item,url:url.value,version:data.version};
     for(const [k,get] of Object.entries(getters)){const v=get();if(v!==undefined)fields[k]=v;}
     busy=close.disabled=form.inert=true;status.textContent=__('Saving…','urltrims');
     const saved=await api(fields);
     for(const a of root.querySelectorAll('.ut-library article')){
      if(a.dataset.slug!==slug)continue;
      const sub=a.querySelector('.ut-info small');sub.textContent=sub.title=saved.url;
      if(a.dataset.id==='0'){a.dataset.url=saved.url;a.querySelector('strong').textContent=new URL(saved.url).hostname;}
     }
     status.textContent=__('Changes saved. Your short link stays the same.','urltrims');form.replaceChildren();
    }catch(err){status.textContent=err.message;}
    finally{busy=close.disabled=form.inert=false;modal.scrollTop=0;}
   };
  }catch(err){if(id===seq)status.textContent=err.message;}
 });
 form.addEventListener('invalid',e=>{const section=e.target.closest('details');if(section)section.open=true;},true);
})();
