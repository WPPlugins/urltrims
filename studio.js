(() => {
 const root = document.querySelector('#ut-studio');
 if (!root) return;
 const { __ } = wp.i18n;
 const el = id => root.querySelector('#ut-' + id);
 const form = el('form'), url = el('url'), alias = el('alias'), out = el('out'), dialog = el('dialog');
 let timer;
 const note=message=>{
  const target=el('drawer')&&!el('drawer').open?el('notice'):el('status');
  target.textContent=message;
  if(target===el('notice')){clearTimeout(timer);timer=setTimeout(()=>{target.textContent='';},4500);}
 };
 const errors = {
  network: __('WordPress could not reach URLTrims. Check outbound HTTPS and refresh before retrying.', 'urltrims'),
  auth: __('Check the site connection in URLTrims settings.', 'urltrims'),
  denied: __('The request was blocked. Check the site network or proxy.', 'urltrims'),
  missing: __('This service is unavailable. Check the server version.', 'urltrims'),
  invalid: __('Check the public URL and alias. Remove private tokens.', 'urltrims'),
  taken: __('That alias is taken. Choose a different one.', 'urltrims'),
  limit: __('Request limit reached. Please wait before trying again.', 'urltrims'),
  busy: __('This link is being created. Refresh shortly.', 'urltrims'),
  gone: __('This short link is unavailable. Use Check links to create a replacement.', 'urltrims'),
  qr: __('Could not load the QR image.', 'urltrims')
 };
 async function request(op, fields) {
  const response = await fetch(window.ajaxurl, {method:'POST', body:new URLSearchParams({
   action:'urltrims_studio', _ajax_nonce:root.dataset.nonce, op, ...fields
  })});
  const json = await response.json();
  if (!json.success) throw Object.assign(Error(errors[json.data] || __('Unable to confirm the request. Refresh before retrying.', 'urltrims')),{code:json.data});
  return json.data;
 }
 if(el('auto'))el('auto').onchange=async e=>{
  const box=e.target; box.disabled=true;
  try { box.checked=await request('auto',{enabled:Number(box.checked)});note(__('Preference saved.', 'urltrims')); }
  catch(error){box.checked=!box.checked;note(error.message);}
  finally {box.disabled=false;}
 };

 Object.assign(errors,{password:'Use 8–72 bytes for your link password.',expiry:'Choose a future date and time.',trash:'Unable to move these links. Refresh and check the selection.',existing:'This post already has a short link. Edit the existing link instead.'});
 if(!form)return;
 const drawer=el('drawer'),consent=el('consent'),custom=el('custom');
 const preview=()=>{el('preview').textContent='urltrims.com/'+(alias.value||__('auto-generated','urltrims'));};
 function openLink(item='0',target=''){
  drawer.scrollTop=0;form.reset();resetExtra();form.hidden=false;out.hidden=true;custom.open=false;
  tags.hidden=item!=='0';form.dataset.item=item;url.value=target;url.readOnly=item!=='0';alias.value='';consent.checked=false;
  el('heading').textContent=__('New link','urltrims');preview();
  el('notice').textContent='';if(!drawer.open)drawer.showModal();note('');
  (url.readOnly?consent:url).focus();
 }
  const lib=root.querySelector('.ut-library'),nav=lib.querySelector('nav');
 const create=(tag,label,cls)=>{const x=document.createElement(tag);if(label)x.textContent=label;if(cls)x.className=cls;return x;};
 const action=(name,fn)=>{const b=create('button',name);b.type='button';b.onclick=fn;return b;};
 const extra=create('div',null,'ut-extra'),advanced=create('details'),tags=create('details');
 advanced.append(create('summary','Advanced options · Routing, expiry & password'));tags.append(create('summary','UTM Builder'));
 form.querySelector('.ut-preview').after(extra);extra.append(tags);
 function field(parent,name,id,type='text',hint=''){
  const l=create('label',name),i=create('input');i.type=type;i.id='ut-'+id;i.placeholder=hint;i.maxLength=type==='url'?2048:160;
  l.append(i);parent.append(l);return i;
 }
 const keys=['source','medium','campaign','term','content'];
 keys.forEach((key,i)=>field(tags,key[0].toUpperCase()+key.slice(1),'utm-'+key,'text',['newsletter','email','summer-sale','Optional','Optional'][i]));
 const sample=create('p');tags.append(sample);
 function campaignURL(){
  const u=new URL(url.value);
  if(form.dataset.item!=='0')return url.value;
  let changed=false;
  for(const k of keys){const val=el('utm-'+k).value.trim();if(val){u.searchParams.set('utm_'+k,val);changed=true;}}
  return changed?u.href:url.value;
 }
 form.addEventListener('input',()=>{try{sample.textContent=campaignURL()}catch{sample.textContent='Enter a destination first.'}});
 extra.addEventListener('toggle',e=>{
  if(e.target.open && drawer.open && e.target.getBoundingClientRect().bottom>drawer.getBoundingClientRect().bottom)
   e.target.scrollIntoView({block:'start',inline:'nearest'});
 },true);
 const devices=['android','ios','desktop'];
 let getters={};
 if(root.dataset.edit){
  extra.append(advanced);
  const devicesBox=create('details');devicesBox.append(create('summary','Device targeting'),create('p','Country rules run first. Devices without a rule use the split or main URL.'));
  devices.forEach((k,i)=>field(devicesBox,['Android','iPhone / iPad','Desktop'][i],k,'url','https://example.com/'));
  advanced.append(devicesBox);
  field(advanced,'Link expiration · your local time','expiry','datetime-local');
  const pass=field(advanced,'Password protection','pass','password','Optional · 8–72 bytes');pass.autocomplete='new-password';pass.minLength=8;pass.maxLength=72;
  advanced.append(create('p','Use a separate link password. Anyone opening this link must enter it.'));
 }else extra.append(create('small','Connect with editing access for routing, expiration and password protection.'));
 function resetExtra(){
  tags.open=false;advanced.open=false;sample.textContent='';
  advanced.querySelectorAll('details').forEach(x=>x.open=false);
  advanced.querySelectorAll('.ut-dynamic').forEach(x=>x.remove());
  getters={};
  if(root.utGroup){
   for(const k of ['ab','geo']){
    const box=create('div',null,'ut-dynamic');
    advanced.append(box);
    getters[k]=root.utGroup(k,[],{append:p=>box.append(p),querySelector:()=>url});
   }
  }
 }
 drawer.addEventListener('close',()=>{if(el('pass'))el('pass').value='';});
 form.addEventListener('invalid',e=>{for(let p=e.target.parentElement;p&&p!==form;p=p.parentElement)if(p.tagName==='DETAILS')p.open=true;},true);
 function collect(){
  if(!root.dataset.edit)return '';
  const opt={};
  for(const k of devices)if(el(k).value)opt[k]=el(k).value;
  if(el('expiry').value){const date=new Date(el('expiry').value);if(!(date>Date.now()))throw Error(errors.expiry);opt.expires=date.toISOString();}
  if(el('pass').value)opt.password=el('pass').value;
  for(const [k,get] of Object.entries(getters)){const a=JSON.parse(get());if(a.length)opt[k]=a;}
  return Object.keys(opt).length?JSON.stringify(opt):'';
 }
 const allRows=()=>[...lib.querySelectorAll('article[data-slug]')].filter(r=>r.dataset.slug);
 const tools=create('div',null,'ut-tools'),all=create('input'),label=create('label',' Select all');
 all.type='checkbox';all.autocomplete='off';label.prepend(all);
 const selected=()=>allRows().filter(r=>r.querySelector('.ut-mark:checked'));
 const bulk=action('Delete selected',()=>trash(selected()));
 const exportBtn=action('Export links CSV',()=>{
  const rows=selected().length?selected():allRows();
  const quote=v=>{let x=String(v??'');if(/^\s*[=+@-]/.test(x))x="'"+x;return '"'+x.replaceAll('"','""')+'"';};
  const body=[['Short URL','Destination','Scope','Status','Human clicks'],...rows.map(r=>['https://urltrims.com/'+r.dataset.slug,r.querySelector('.ut-info small')?.textContent||r.dataset.url,r.dataset.owner,r.querySelector('[data-copy]')?'Saved':'Unavailable',r.dataset.clicks])];
  const a=create('a');a.href=URL.createObjectURL(new Blob(['\uFEFF',body.map(row=>row.map(quote).join(',')).join('\r\n')],{type:'text/csv;charset=utf-8'}));
  a.download='urltrims-links.csv';a.click();setTimeout(()=>URL.revokeObjectURL(a.href),2000);
 });
 const clearSelection=action('Clear selection',()=>{all.checked=false;all.onchange();});
 tools.append(label,bulk,clearSelection,exportBtn);nav.before(tools);
 const syncSelection=()=>{
  const n=selected().length,total=lib.querySelectorAll('.ut-mark').length;
  label.hidden=bulk.hidden=!total;bulk.disabled=!n;bulk.textContent=n?'Delete selected ('+n+')':'Delete selected';
  clearSelection.hidden=!n;
  exportBtn.textContent=n?'Export selected CSV ('+n+')':'Export links CSV';
  all.checked=n>0&&n===total;all.indeterminate=n>0&&n<total;
  exportBtn.disabled=!allRows().length;exportBtn.title=n?'Export selection':'Export links on this page';
 };
 all.onchange=()=>{lib.querySelectorAll('.ut-mark').forEach(x=>x.checked=all.checked);syncSelection();};
 async function trash(rows){
  if(!rows.length)return;
  const local=rows[0].dataset.owner==='guest';
  if(!confirm(local?'Remove this guest record from WordPress? Its short URL will still work.':'Move '+rows.length+' link(s) to URLTrims Trash? Shared links will stop redirecting. You can restore them in URLTrims.\n\n'+rows.map(r=>'urltrims.com/'+r.dataset.slug).join('\n')))return;
  lib.inert=true;
  try{await request(local?'forget':'trash',{item:rows[0].dataset.id,slugs:rows.map(r=>r.dataset.slug).join(',')});location.reload();}
  catch(e){note(e.message);lib.inert=false;}
 }
 function enhance(){
  for(const r of allRows()){
   const copy=r.querySelector('[data-copy]');
   if(!copy||r.querySelector('.ut-remove'))continue;
   copy.textContent='Copy · urltrims.com/'+r.dataset.slug;
   const guest=r.dataset.owner==='guest';
   if(!guest&&(!root.dataset.edit||r.dataset.owner!=='site'))continue;
   if(!guest){const mark=create('input',null,'ut-mark');mark.type='checkbox';mark.autocomplete='off';mark.setAttribute('aria-label','Select '+r.dataset.slug);mark.onchange=syncSelection;r.prepend(mark);}
   const del=action(guest?'Remove locally':'Delete',()=>trash([r]));del.className='ut-remove';r.append(del);
  }
  syncSelection();
 }
 enhance();
 document.addEventListener('ut-counts',e=>{
  for(const r of allRows())if(r.dataset.owner==='site'&&typeof e.detail?.[r.dataset.slug]==='number')r.dataset.clicks=e.detail[r.dataset.slug];
 });

 const check=el('check');
 async function checkRows(auto=false){if(!check||check.disabled)return;
  const rows=[...root.querySelectorAll('.ut-library article[data-slug]')].filter(r=>r.dataset.slug&&(!auto||r.querySelector('[data-copy]')&&(r.dataset.owner==='guest'||r.dataset.owner==='site'&&r.dataset.clicks===undefined)));
  check.disabled=true;
  let failed=0,gone=0;
  try{
   for(const row of rows){
    let state=row.querySelector('.ut-health');
    if(!state){state=document.createElement('small');state.className='ut-health';row.append(state);}
    state.textContent=__('Checking…','urltrims');
    try{
     await request('check',{slug:row.dataset.slug});
     if(row.querySelector('[data-use]')&&!row.querySelector('[data-copy]')){state.textContent=__('Active · Refresh to update','urltrims');}
     else state.textContent=__('Active','urltrims');
    }catch(err){
     if(err.code!=='gone'){failed++;state.textContent=__('Check failed · Retry','urltrims');continue;}
     gone++;
     if(!row.isConnected)continue;const info=row.querySelector('.ut-info'),replace=document.createElement('button');
     replace.type='button';replace.dataset.use='1';replace.textContent=__('Create replacement','urltrims');
     state.className='ut-alert ut-health';state.textContent='urltrims.com/'+row.dataset.slug+' · '+__('Unavailable','urltrims');
     row.replaceChildren(info,state,replace);syncSelection();
    }
   }
   if(!auto)note(__('Checked','urltrims')+' '+rows.length+' · '+__('Unavailable','urltrims')+' '+gone+' · '+__('Failed','urltrims')+' '+failed);
  }finally{check.disabled=false;}
 };
 if(check)check.onclick=()=>checkRows();
 if(document.getElementById('uta-summary'))document.addEventListener('ut-counts',()=>checkRows(true),{once:true});
 else checkRows(true);
 el('new').onclick=el('again').onclick=()=>openLink();
 el('dismiss').onclick=()=>{if(!form.inert)drawer.close();};
 drawer.oncancel=e=>{if(form.inert)e.preventDefault();};
 el('close').onclick=()=>dialog.close();
 if(form.dataset.item!=='0')openLink(form.dataset.item,url.value);
 alias.oninvalid=()=>{custom.open=true;};
 form.oninput=e=>{if(e.target!==consent)consent.checked=false;preview();note('');};
 function updateLibrary(data,item){
  const lib=root.querySelector('.ut-library');
  const existing=[...lib.querySelectorAll('article')].find(a=>item==='0'?a.dataset.slug===data.slug:a.dataset.id===item);
  if(!existing && lib.querySelector('[name=posts]').value==='1')return;
  const entry=existing||document.createElement('article');
  entry.dataset.owner=data.connection?'site':'guest';entry.dataset.id=item;entry.dataset.slug=data.slug;entry.dataset.url=data.url;
  const info=entry.querySelector('.ut-info')||document.createElement('div');
  if(!info.children.length){
   info.className='ut-info';
   const label=document.createElement('strong'),sub=document.createElement('small');
   label.textContent=new URL(data.url).hostname;sub.textContent=data.url;info.append(label,sub);
  }
  const copy=out.querySelector('[data-copy]').cloneNode(true);copy.textContent='Copy · urltrims.com/'+data.slug;
  entry.replaceChildren(info,copy,out.querySelector('[data-qr]').cloneNode(true));
  if(data.connection){
   const stats=out.querySelector('.uta-detail');if(stats)entry.append(stats.cloneNode(true));
   const manage=root.querySelector('.ut-more a')?.cloneNode(true);
   if(out.querySelector(".utr-edit"))entry.append(out.querySelector(".utr-edit").cloneNode(true));else if(manage){manage.textContent=__('Manage ↗','urltrims');entry.append(manage);}
  }else{
   const guest=document.createElement('small');guest.textContent=__('Guest','urltrims');entry.append(guest);
  }
  if(!existing){lib.querySelector(':scope > p')?.remove();lib.querySelector('nav').after(entry);}
 }
 form.onsubmit=async e=>{
  e.preventDefault();if(form.inert||!consent.checked)return;
  form.inert=true;note(__('Creating link…','urltrims'));
  try{
   const item=form.dataset.item;
   const opts=collect();
   const data=await request('create',{item,url:campaignURL(),alias:alias.value,consent:1,options:opts});
   if(el('pass'))el('pass').value='';
   out.querySelector('.uta-detail')?.remove();
   out.dataset.id=item;out.dataset.slug=data.slug;out.querySelector('input').value='https://urltrims.com/'+data.slug;
   form.hidden=true;out.hidden=false;note('');
   el('heading').textContent=__('Your short link is ready','urltrims');
   if(data.connection)document.dispatchEvent(new CustomEvent('uta-created',{detail:{box:out,slug:data.slug}}));
   updateLibrary(data,item);enhance();out.querySelector('[data-copy]').focus();
  }catch(error){note(error.message);if(error.message===errors.taken)custom.open=true;}
  finally{form.inert=false;consent.checked=false;}
 };
 root.addEventListener('click',async e=>{
  const button=e.target.closest('button'),row=e.target.closest('article');
  if(!button||!row||form.inert)return;
  if(button.hasAttribute('data-use')){openLink(row.dataset.id,row.dataset.url);
   if(row.dataset.slug){note(__('A new short link will be created. Previously shared URLs and QR codes will not change.','urltrims'));}
   return;}
  const slug=row.dataset.slug,link='https://urltrims.com/'+slug;
  if(button.hasAttribute('data-copy')){
   try{await navigator.clipboard.writeText(link);note(__('Copied to clipboard.','urltrims'));}
   catch{
    const field=document.createElement('input');field.readOnly=true;field.value=link;
    field.setAttribute('aria-label',__('Short link','urltrims'));row.append(field);field.select();
    field.onblur=()=>field.remove();note(__('Copy the selected link manually.','urltrims'));
   }
  }
  if(button.hasAttribute('data-qr')){
   button.disabled=true;note(__('Loading QR code…','urltrims'));
   try{
    const png='data:image/png;base64,'+await request('qr',{slug});
    dialog.querySelector('img').src=png;dialog.querySelector('p').textContent=link;
    const a=dialog.querySelector('a');a.href=png;a.download='URLTrims-'+slug+'.png';
    note('');dialog.showModal();
   }catch(error){note(error.message);}finally{button.disabled=false;}
  }
 });
})();
