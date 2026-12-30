(() => {
 const host=document.querySelector('#ut-studio,#urltrims-post-dialog');
 if(!host)return;
 const {__}=wp.i18n;
 const by=id=>document.getElementById('uta-'+id);
 const make=(tag,txt,cls)=>{
  const x=document.createElement(tag);
  if(txt!=null)x.textContent=txt;
  if(cls)x.className=cls;
  return x;
 };
 const num=n=>Number(n||0).toLocaleString();
 const messages={
  auth:__('Key expired, revoked or for another site. Check the exact site address and renew the key.','urltrims'),
  network:__('WordPress could not reach URLTrims. Check outbound HTTPS.','urltrims'),
  missing:__('Link not found for this site. Use Check links in My Links.','urltrims'),
  requirements:__('This connection requires HTTPS and PHP Sodium.','urltrims'),
  disconnect:__('Disconnect the previous account first.','urltrims'),
  denied:__('Access denied. Check administrator permissions.','urltrims')
 };
 async function api(op,fields={}){
  const res=await fetch(window.ajaxurl,{method:'POST',body:new URLSearchParams({
   action:'urltrims_account',_ajax_nonce:host.dataset.nonce,op,...fields
  })});
  const json=await res.json().catch(()=>null);
  if(!json?.success)throw Error(messages[json?.data]||__('Service unavailable. Refresh and check the connection.','urltrims'));
  return json.data;
 }
 if(by('open')){
  by('open').onclick=e=>{
   const box=by('setup');box.hidden=!box.hidden;
   e.currentTarget.setAttribute('aria-expanded',String(!box.hidden));
  };
  if(location.hash==='#connect')document.querySelector('.utr-connect button')?.focus();
  by('key').addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();by('connect').click();}});
  for(const op of ['connect','disconnect']){
   const b=by(op);if(!b)continue;
   b.onclick=async()=>{
    const message=by('setup').querySelector('[role=status]');
    if(op==='connect'&&!/^utwp_[a-f0-9]{64}$/.test(by('key').value.trim())){
     by('setup').querySelector('[role=status]').textContent=__('Paste the complete site key starting with utwp_ from URLTrims.','urltrims');
     by('key').focus();
     return;
    }
    if(op==='disconnect'&&!window.confirm(__('Revoke this site key and stop automatic link creation? Existing links will remain active.','urltrims')))return;
    message.textContent=__('Checking connection…','urltrims');
    by('setup').inert=true;
    try{
     const data=await api(op,op==='connect'?{key:by('key').value.trim()}:{});
     if(data==='check')window.alert(__('Local key removed. Verify revocation in your URLTrims account.','urltrims'));
     if(location.hash==='#connect')history.replaceState(null,'',location.pathname+location.search);
     location.reload();
    }catch(e){message.textContent=e.message;}
    finally{by('key').value='';by('setup').inert=false;}
   };
  }
 }
 function render(area,d){
  area.replaceChildren();
  const cards=make('div',null,'uta-cards');
  const metrics=[[__('Human clicks','urltrims'),d.human_clicks],[__('Today · IST','urltrims'),d.clicks_today],
   [__('Last 7 days','urltrims'),d.clicks_7d],[__('Last 30 days','urltrims'),d.clicks_30d]];
  if(d.links!=null)metrics.unshift([__('Account links for this site','urltrims'),d.links]);
  const overview=area.classList.contains('ut-overview');
  if(overview)metrics.splice(0,metrics.length,['Total links',d.links],['Today clicks',d.clicks_today],['Total clicks',d.human_clicks],['Active links',d.active]);
  for(const [label,n] of metrics){
   const c=make('div');c.append(make('span',label),make('strong',num(n)));cards.append(c);
  }
  area.append(cards);
  const bar=make('div',null,'uta-strip');
  const select=make('select');
  select.setAttribute('aria-label',__('Chart period','urltrims'));
  select.add(new Option(__('30 days','urltrims'),'30'));
  select.add(new Option(__('7 days','urltrims'),'7'));
  if(overview)select.value='7';
  const csv=make('button',__('Export CSV','urltrims'),'button');csv.type='button';
  bar.append(make('strong',__('Daily human clicks','urltrims')),select,csv);
  const chart=make('div',null,'uta-chart'),caption=make('div',null,'uta-caption');
  const series=()=> (d.series||[]).filter(x=>/^\d{4}-\d\d-\d\d$/.test(x.day)).slice(-Number(select.value));
  function draw(){
   chart.replaceChildren();
   const points=series(),max=Math.max(1,...points.map(x=>x.count));
   caption.textContent=points.length?points[0].day+' — '+points.at(-1).day:__('No data yet','urltrims');
   for(const p of points){
    const col=make('span');col.tabIndex=0;
    col.title=p.day+' · '+num(p.count);col.setAttribute('aria-label',col.title);
    col.onfocus=col.onmouseenter=()=>{caption.textContent=col.title;};
    col.style.height=Math.max(2,100*p.count/max)+'%';
    if(!p.count)col.className='uta-zero';
    chart.append(col);
   }
  }
  select.onchange=draw;draw();
  csv.onclick=()=>{
   const data=['Date (IST),Human clicks',...series().map(p=>p.day+','+Number(p.count))].join('\r\n');
   const a=make('a');a.href=URL.createObjectURL(new Blob([data],{type:'text/csv;charset=utf-8'}));
   a.download='urltrims-'+select.value+'d.csv';a.click();setTimeout(()=>URL.revokeObjectURL(a.href),1000);
  };
  area.append(bar,chart,caption);
  if(overview){area.append(make('small','Connected site · Human clicks · IST · Guest links excluded'));return;}
  for(const [key,name] of [['top',__('Top links','urltrims')],['countries',__('Countries','urltrims')],['devices',__('Devices','urltrims')],['channels',__('Channels','urltrims')],['referrers',__('Referrers','urltrims')]]){
   if(!d[key]?.length)continue;
   const list=make('div',null,'uta-list');list.append(make('h3',name));
   for(const b of d[key].slice(0,5)){
    const line=make('div'),label=make(key==='top'?'button':'span',b.label||__('Unknown','urltrims'));
    if(key==='top'){label.type='button';label.className='button-link uta-detail';label.dataset.code=b.label;}
    line.append(label,make('strong',num(b.count)));list.append(line);
   }
   area.append(list);
  }
  area.append(make('p',__('Bot clicks excluded','urltrims')+' · '+num(d.bot_clicks)+' | '+__('Updated','urltrims')+' '+new Date(d.updated*1000).toLocaleTimeString(),'uta-foot'));
 }
 const dialog=make('dialog',null,'uta uta-panel');
 const close=make('button',__('Close','urltrims'),'button');close.type='button';close.onclick=()=>dialog.close();
 const title=make('h2'),body=make('div');title.id='uta-heading';dialog.setAttribute('aria-labelledby',title.id);
 dialog.append(close,title,body);document.body.append(dialog);
 let request=0;
 document.addEventListener('click',async e=>{
  const btn=e.target.closest('.uta-detail');if(!btn)return;
  const seq=++request;
  title.textContent='urltrims.com/'+btn.dataset.code;
  body.textContent=__('Loading clicks…','urltrims');dialog.showModal();
  try{const data=await api('detail',{slugs:btn.dataset.code});if(seq===request)render(body,data);}
  catch(err){if(seq===request)body.textContent=err.message;}
 });
 let generation=0;
 async function report(){
  const seq=++generation;
  const buttons=[...document.querySelectorAll('.uta-detail:not(.uta-list *)')];
  const home=by('summary');if(!home&&!buttons.length)return;
  if(home)home.textContent=__('Loading site analytics…','urltrims');
  try{
   const d=await api('report',{slugs:[...new Set(buttons.map(b=>b.dataset.code))].slice(0,200).join(',')});
   if(seq!==generation)return;
   if(home)render(home,d);
   document.dispatchEvent(new CustomEvent('ut-counts',{detail:d.counts}));
   for(const b of buttons){
    const count=d.counts[b.dataset.code];
    if(typeof count==='number')b.textContent=num(count)+' '+__('clicks · Analytics','urltrims');
   }
  }catch(e){if(home&&seq===generation)home.textContent=e.message;}
 }
 document.addEventListener('uta-created',({detail})=>{
  const b=make('button',__('Analytics','urltrims'),'button button-small uta-detail');
  b.type='button';b.dataset.code=detail.slug;detail.box.append(b);report();
 });
 report();
})();
