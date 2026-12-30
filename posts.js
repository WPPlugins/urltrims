(() => {
 const dialog = document.getElementById('urltrims-post-dialog');
 if (!dialog) return;
 const {__} = wp.i18n;
 const form = dialog.querySelector('form'), alias = form.querySelector('input');
 const image = dialog.querySelector('.ut-image'), status = dialog.querySelector('[role=status]');
 const close = dialog.querySelector('.ut-dismiss');
 function preview(){dialog.querySelector('.ut-code-preview').textContent='urltrims.com/'+(alias.value||__('auto-generated','urltrims'));}
 alias.addEventListener('input',preview);
 let current, busy = false;
 const errors = {
  network: __('WordPress could not reach URLTrims. Check outbound HTTPS and refresh before retrying.', 'urltrims'),
  auth: __('Check the site connection in URLTrims settings.', 'urltrims'),
  denied: __('The request was blocked. Check the site network or proxy.', 'urltrims'),
  missing: __('This service is unavailable. Check the server version.', 'urltrims'),
  invalid: __('Check the alias or reload to see the latest public permalink.', 'urltrims'),
  taken: __('That alias is taken. Try another.', 'urltrims'),
  limit: __('Please wait before requesting another link.', 'urltrims'),
  busy: __('A link is already being created. Refresh shortly.', 'urltrims'),
  qr: __('QR code unavailable. Please try later.', 'urltrims')
 };
 async function call(op, fields) {
  busy = true;
  form.inert = close.disabled = true;
  status.textContent = __('Please wait…', 'urltrims');
  try {
   const res = await fetch(window.ajaxurl, {method:'POST',body:new URLSearchParams({
    action:'urltrims_studio',_ajax_nonce:dialog.dataset.nonce,op,...fields
   })});
   const result = await res.json();
   if (!result.success) throw Error(errors[result.data] || __('Could not confirm the request. Refresh before retrying.', 'urltrims'));
   status.textContent = '';
   return result.data;
  } finally {
   busy = false;
   form.inert = close.disabled = false;
  }
 }
 close.onclick = () => dialog.close();
 dialog.oncancel = e => { if (busy) e.preventDefault(); };
 document.addEventListener('click', async e => {
  const box = e.target.closest('.urltrims-inline');
  if (!box || busy) return;
  const field = box.querySelector('input'), message = box.querySelector('[role=status]');
  if (e.target === field) {field.select();return;}
  if (e.target.closest('.ut-copy')) {
   try {
    await navigator.clipboard.writeText(field.value);
    message.textContent = __('Copied!', 'urltrims');
   } catch {
    field.select();
    message.textContent = __('Copy the selected link manually.', 'urltrims');
   }
   return;
  }
  if (!e.target.closest('.ut-make,.ut-qr')) return;
  const qr = !!e.target.closest('.ut-qr');
  current = box;
  status.textContent = '';
  form.reset();preview();form.hidden = qr;image.hidden = true;
  dialog.querySelector('.ut-target').textContent = qr ? field.value : box.dataset.url;
  dialog.showModal();
  if (!qr) {alias.focus();return;}
  try {
   const slug = box.dataset.slug;
   const src = 'data:image/png;base64,' + await call('qr',{slug});
   image.querySelector('img').src = src;
   const a = image.querySelector('a');
   a.href = src;a.download = 'URLTrims-'+slug+'.png';image.hidden = false;
  } catch(err) {status.textContent = err.message;}
 });
 form.onsubmit = async e => {
  e.preventDefault();
  if (busy || !current || form.hidden) return;
  const box = current;
  try {
   const data = await call('create',{item:box.dataset.item,url:box.dataset.url,alias:alias.value,consent:'1'});
   box.dataset.slug = data.slug;
   box.querySelector('input').value = 'https://urltrims.com/' + data.slug;
   box.querySelector('.ut-ready').hidden = false;
   box.querySelector('.ut-make').hidden = true;
   box.querySelector('.ut-stale')?.remove();
   box.querySelector('[role=status]').textContent = __('Link ready.', 'urltrims');
   if(data.connection) document.dispatchEvent(new CustomEvent("uta-created",{detail:{box:box.querySelector(".ut-ready"),slug:data.slug}}));
   dialog.close();
   box.querySelector('.ut-copy').focus();
  } catch(err) {status.textContent = err.message;}
 };
})();
