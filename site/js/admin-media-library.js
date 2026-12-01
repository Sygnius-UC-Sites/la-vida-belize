(() => {
  'use strict';
  const config = document.getElementById('admin-media-config');
  if (!config || window.AdminMediaLibrary) return;
  const endpoint=config.dataset.endpoint, token=config.dataset.token;
  const dialog=document.createElement('dialog');
  dialog.className='media-dialog'; dialog.setAttribute('aria-labelledby','media-library-title');
  dialog.innerHTML=`<div class="media-browser"><header class="media-toolbar"><div><h2 id="media-library-title">Website images</h2><p class="media-subtitle">Find images by where they appear.</p></div><input type="search" aria-label="Search images" placeholder="Search images"><label class="media-upload-label">Upload image<input type="file" accept="image/jpeg,image/png,image/webp,image/gif" multiple></label><button type="button" class="media-close" aria-label="Close media library">&times;</button></header><div class="media-status" role="status" aria-live="polite"></div><div class="media-content"><nav class="media-categories" aria-label="Website image categories"></nav><div class="media-results"><div class="media-section-heading"></div><div class="media-grid"></div></div><aside class="media-inspector" aria-label="Image preview">Select an image to preview it.</aside></div><footer class="media-footer"><span class="media-page-info"></span><button type="button" class="media-prev">Previous</button><button type="button" class="media-next">Next</button><button type="button" class="media-preview-mobile">Preview</button><button type="button" class="media-cancel">Cancel</button><button type="button" class="media-select" disabled>Use image</button></footer></div>`;
  document.body.append(dialog);
  const $=selector=>dialog.querySelector(selector);
  let options={},page=1,search='',category='all',selected=new Map(),active=null,timer,focusBack;
  let listRequest=0,detailRequest=0,pickerSession=0;
  const scope=()=>options.scope==='branding'?'branding':'website';
  const context=()=>options.context||config.dataset.context||'new';
  const imageUrl=value=>{if(!value||(!/^https?:\/\//i.test(value)&&!/^\/\//.test(value)&&! /\.(?:png|jpe?g|webp|gif|svg|ico|avif)(?:[?#]|$)/i.test(value)))return '';try{const url=new URL(value.startsWith('/')||/^https?:\/\//i.test(value)?value:'/'+value,location.origin);return /^https?:$/.test(url.protocol)?url.href:'';}catch{return '';}};
  const mediaKey=value=>{try{return new URL(imageUrl(value)).pathname;}catch{return '';}};
  const isCurrent=asset=>!!options.current&&mediaKey(asset.url)===mediaKey(options.current);
  const assetUrl=id=>endpoint+'/'+id+'?scope='+scope();
  function status(message='',error=false){$('.media-status').textContent=message;$('.media-status').setAttribute('role',error?'alert':'status');}
  async function api(url,init={}){
    const response=await fetch(url,{credentials:'same-origin',...init,headers:{Accept:'application/json','X-CSRF-TOKEN':token,...init.headers}});
    const result=await response.json().catch(()=>({}));
    if(!response.ok)throw new Error(Object.values(result.errors||{}).flat().join(' ')||result.message||'Unable to load images. Please try again.');
    return result;
  }
  const canSelect=asset=>asset.health?.available!==false&&!asset._previewFailed;
  function updateSelection(){
    selected.forEach((asset,id)=>{if(!canSelect(asset))selected.delete(id);});
    $('.media-select').disabled=selected.size===0;
    $('.media-select').textContent=options.multiple?'Use '+(selected.size||'')+' image'+(selected.size===1?'':'s'):'Use image';
    dialog.querySelectorAll('.media-tile').forEach(el=>el.setAttribute('aria-pressed',String(selected.has(Number(el.dataset.id)))));
  }
  function previewImage(asset,tile=null){
    const img=document.createElement('img');img.alt=tile?'':asset.name;
    if(asset.health?.available===false){img.hidden=true;return img;}
    img.src=asset.url;
    img.onerror=()=>{img.hidden=true;asset._previewFailed=true;selected.delete(asset.id);updateSelection();const note=document.createElement('span');note.className='media-image-error';note.textContent='Image unavailable';img.after(note);if(tile)tile.classList.add('media-tile-unavailable');};
    return img;
  }
  function editorLink(value){try{const url=new URL(value,location.origin);return url.origin===location.origin&&url.pathname.startsWith('/admin/')?url.href:null;}catch{return null;}}
  function showPlacements(panel,asset){
    const title=document.createElement('h4');title.textContent='Where this image appears';panel.append(title);
    if(!asset.placements?.length){const note=document.createElement('p');note.textContent='No editable website location is currently assigned. You can reuse this image from an image field.';panel.append(note);return;}
    const list=document.createElement('ul');list.className='media-placement-list';
    asset.placements.forEach(item=>{const row=document.createElement('li'),label=document.createElement('strong');label.textContent=item.label||[item.owner_label,item.field_label].filter(Boolean).join(' \u2192 ');row.append(label);if(item.note){const note=document.createElement('p');note.textContent=item.note;row.append(note);}const href=item.edit_url&&editorLink(item.edit_url);if(href){const link=document.createElement('a');link.href=href;link.className='media-edit-location';link.textContent='Edit this location';row.append(link);}list.append(row);});panel.append(list);
  }
  async function inspect(asset){
    active=asset;const request=++detailRequest,session=pickerSession,panel=$('.media-inspector');panel.replaceChildren();panel.append(previewImage(asset));
    const title=document.createElement('h3');title.textContent=asset.name;panel.append(title);
    const info=document.createElement('p');info.textContent=(asset.width||'--')+' x '+(asset.height||'--')+' \u00b7 '+Math.round(asset.size/1024)+' KB';panel.append(info);
    if(asset.health?.available===false){const note=document.createElement('p');note.className='media-image-error';note.textContent=asset.health.message||'The original image is unavailable. Open its editor to choose a replacement.';panel.append(note);}
    showPlacements(panel,asset);
    const file=document.createElement('details'),summary=document.createElement('summary'),path=document.createElement('p');summary.textContent='File details';path.textContent=asset.path;file.append(summary,path);panel.append(file);
    const use=document.createElement('p');use.className='media-protection-note';use.textContent='Checking whether this image can be deleted...';panel.append(use);
    try{
      const details=await api(assetUrl(asset.id));if(request!==detailRequest||active?.id!==asset.id||session!==pickerSession)return;
      const usage=details.usage;
      use.textContent=usage.used?'Protected: this image is referenced by website content or a retained template.':usage.complete?'No references found. This image can be deleted.':'References could not be fully checked. Deletion is unavailable.';
      if(scope()==='branding'){use.textContent='Choose a replacement and save Branding settings to apply it.';return;}
      const del=document.createElement('button');del.type='button';del.className='media-delete';del.textContent='Delete unused image';del.disabled=usage.used||!usage.complete;
      del.onclick=async()=>{if(!confirm('Delete this unused image from the Media Library?'))return;del.disabled=true;try{await api(assetUrl(asset.id),{method:'DELETE'});if(session!==pickerSession)return;selected.delete(asset.id);active=null;panel.textContent='Image deleted.';await load();if(session===pickerSession)status('Unused image deleted.');}catch(e){if(session===pickerSession)status(e.message,true);}};panel.append(del);
    }catch(e){if(request===detailRequest&&session===pickerSession)use.textContent=e.message;}
  }
  function renderCategories(categories){
    categories=[...categories.filter(item=>item.id!=='unused'),...categories.filter(item=>item.id==='unused')];
    const nav=$('.media-categories');nav.replaceChildren();
    categories.forEach(item=>{const button=document.createElement('button');button.type='button';button.className='media-category';button.dataset.category=item.id;button.setAttribute('aria-pressed',String(item.id===category));const label=document.createElement('span'),count=document.createElement('span');label.textContent=item.id==='unused'?'Unused and Legacy':item.id==='all'?'All Images':item.label;count.textContent=item.count;count.className='media-category-count';button.append(label,count);button.onclick=()=>{if(category===item.id)return;category=item.id;page=1;load();};nav.append(button);});
    const current=categories.find(item=>item.id===category);$('.media-section-heading').textContent=current?(current.id==='unused'?'Unused and Legacy':current.label):'Images';
  }
  async function load(){
    const request=++listRequest;status('Loading images...');
    try{
      const result=await api(endpoint+'?'+new URLSearchParams({page:String(page),search,per_page:'48',category,scope:scope(),context:context()}));if(request!==listRequest)return;
      category=result.selected_category||category;renderCategories(result.categories||[]);
      const meta=result.meta,grid=$('.media-grid');grid.replaceChildren();
      result.data.forEach(asset=>{const tile=document.createElement('button');tile.type='button';tile.className='media-tile';tile.dataset.id=asset.id;tile.setAttribute('aria-label','Preview '+asset.name);const img=previewImage(asset,tile);img.loading='lazy';const label=document.createElement('span');label.className='media-tile-name';label.textContent=asset.name;label.title=asset.name;const use=document.createElement('span');use.className='media-tile-usage';use.textContent=asset.placements?.[0]?.label||(asset.health?.available===false?'Image unavailable':'Not currently assigned');if(asset.placements?.length>1)use.textContent+=' \u00b7 +'+(asset.placements.length-1)+' more';tile.append(img,label,use);if(isCurrent(asset)){tile.classList.add('media-current');const badge=document.createElement('span');badge.className='media-current-badge';badge.textContent='Current image';tile.append(badge);}tile.onclick=()=>{if(!options.multiple)selected.clear();if(options.multiple&&selected.has(asset.id))selected.delete(asset.id);else if(canSelect(asset))selected.set(asset.id,asset);updateSelection();inspect(asset);};grid.append(tile);});
      if(!result.data.length){const empty=document.createElement('p');empty.className='media-empty';empty.textContent=search?'No matching images here. Try All Images or another search.':category==='page'?'No images assigned to this page yet. Upload an image or choose All Images.':'No images in this section yet. Upload an image or choose All Images.';grid.append(empty);}
      $('.media-page-info').textContent=meta.total+' images \u00b7 Page '+meta.current_page+' of '+meta.last_page;$('.media-prev').disabled=page<=1;$('.media-next').disabled=page>=meta.last_page;updateSelection();status();
    }catch(e){if(request===listRequest)status(e.message,true);}
  }
  function open(opts={}){
    pickerSession++;clearTimeout(timer);options={...opts,current:imageUrl(opts.current)};selected=new Map();active=null;search='';page=1;category=opts.category||'page';focusBack=document.activeElement;
    const parentModal=focusBack?.closest?.('.modal.show');(parentModal||document.body).append(dialog);
    $('input[type=search]').value='';$('.media-inspector').textContent='Select an image to preview it.';if(options.current){const title=document.createElement('h3');title.textContent='Current image';$('.media-inspector').replaceChildren(title,previewImage({url:options.current,name:'Current image'}));}$('.media-inspector').classList.remove('is-preview');$('.media-select').hidden=!!opts.manage;$('.media-cancel').textContent=opts.manage?'Close':'Cancel';
    dialog.dataset.scope=scope();$('#media-library-title').textContent=scope()==='branding'?'Branding images':'Website images';$('.media-subtitle').textContent=scope()==='branding'?'Choose an existing image or upload a logo, then save Branding settings.':'Find an image by where it appears on the website.';
    $('.media-categories').replaceChildren();$('.media-grid').replaceChildren();$('.media-page-info').textContent='';updateSelection();if(!dialog.open)dialog.showModal();load();$('input[type=search]').focus();
  }
  function close(){dialog.close();clearTimeout(timer);pickerSession++;detailRequest++;listRequest++;focusBack?.focus?.();}
  $('.media-close').onclick=close;$('.media-cancel').onclick=close;dialog.addEventListener('cancel',()=>{clearTimeout(timer);pickerSession++;detailRequest++;listRequest++;});
  $('.media-select').onclick=()=>{if(!selected.size)return;const assets=[...selected.values()];options.onSelect?.(options.multiple?assets:assets[0]);close();};
  $('.media-prev').onclick=()=>{page--;load();};$('.media-next').onclick=()=>{page++;load();};$('.media-preview-mobile').onclick=()=>$('.media-inspector').classList.toggle('is-preview');
  $('input[type=search]').oninput=e=>{clearTimeout(timer);search=e.target.value;page=1;timer=setTimeout(load,250);};
  $('input[type=file]').onchange=async e=>{
    const files=[...e.target.files],session=pickerSession;e.target.value='';
    for(const file of files){if(session!==pickerSession)break;status('Uploading '+file.name+'...');const fd=new FormData();fd.append('image',file);fd.append('scope',scope());try{const result=await api(endpoint,{method:'POST',body:fd});if(session!==pickerSession||!dialog.open)break;if(!options.multiple)selected.clear();selected.set(result.data.id,result.data);search='';category='all';$('input[type=search]').value='';page=1;await load();if(session!==pickerSession||!dialog.open)break;await inspect(result.data);if(session===pickerSession)status(file.name+' is ready to use.');}catch(e){if(session===pickerSession)status(e.message,true);break;}}
  };
  function hidden(form,name,value){let el=[...form.elements].find(e=>e.name===name&&e.type==='hidden');if(!el){el=document.createElement('input');el.type='hidden';el.name=name;form.append(el);}el.value=value;return el;}
  const referenceChoices=new WeakMap();
  function retain(form,asset){if(!form)return;if(!referenceChoices.has(form))referenceChoices.set(form,new Map());referenceChoices.get(form).set(asset.id,asset);syncForm(form);}
  function selectionField(input){let name=input.name;if(name.endsWith('[]')){const index=[...input.form.elements].filter(e=>e.type==='file'&&e.name===name).indexOf(input);name=name.slice(0,-2)+'['+index+']';}return name;}
  function syncForm(form){
    if(window.CKEDITOR)Object.values(CKEDITOR.instances).forEach(editor=>{if(editor.element?.$.form===form)editor.updateElement();});
    const values={};[...form.elements].filter(e=>e.type==='file'&&e.dataset.mediaId).forEach(input=>{if(input.name)values[selectionField(input)]=Number(input.dataset.mediaId);});
    if(Object.keys(values).length||[...form.elements].some(e=>e.name==='_media_selections'))hidden(form,'_media_selections',JSON.stringify(values));
    const choices=referenceChoices.get(form);
    if(choices){const content=[...form.elements].filter(e=>!e.name.startsWith('_media_')).map(e=>String(e.value||'').replace(/\\\//g,'/')).join('\n');const ids=[...choices.values()].filter(asset=>content.includes(asset.path)||content.includes(asset.url)).map(asset=>asset.id);hidden(form,'_media_references',JSON.stringify(ids));}
  }
  const fieldScope=input=>input.dataset.mediaScope||(/^(header_logo|footer_logo|favicon|logo)$/.test(input.name)?'branding':'website');
  const fieldCurrent=input=>input.dataset.mediaUrl||input.dataset.mediaCurrent||(input.type==='file'?(input.closest('.form-group')||input.parentElement).querySelector('img:not(.media-field-preview)')?.getAttribute('src'):input.value)||'';
  const fieldOptions=input=>({scope:fieldScope(input),context:input.closest('[data-media-context]')?.dataset.mediaContext||config.dataset.context,current:fieldCurrent(input)});
  function bindFile(input){
    const name=input.name||input.dataset.field||'';
    if(input.closest('.media-dialog,.input-images-2')||name==='images[]'||input.dataset.mediaBound||!(input.hasAttribute('data-media-image')||/image|logo|favicon|photo|picture|poster|background/i.test(name)||/^image\//.test(input.accept))||/attachment/i.test(name)||input.classList.contains('je-img-file'))return;
    input.dataset.mediaBound='1';const button=document.createElement('button');button.type='button';button.className='media-choose';button.textContent='Choose from Media Library';
    const preview=document.createElement('img');preview.className='media-field-preview';preview.alt='Selected replacement preview';preview.hidden=true;const note=document.createElement('span');note.className='media-field-choice';input.after(button,preview,note);
    input.addEventListener('change',()=>{delete input.dataset.mediaId;delete input.dataset.mediaUrl;preview.hidden=true;note.textContent='';if(input.form&&input.name)syncForm(input.form);});
    button.onclick=()=>open({...fieldOptions(input),onSelect:asset=>{input.value='';input.dataset.mediaId=asset.id;input.dataset.mediaUrl=asset.url;preview.src=asset.url;preview.hidden=false;note.textContent='Selected: '+asset.name+' - save this form to apply.';if(input.name&&input.form){syncForm(input.form);retain(input.form,asset);const removeNames=['remove_'+input.name,'remove_'+input.name.replace(/[A-Z]/g,c=>'_'+c.toLowerCase())];[...input.form.elements].filter(e=>e.type==='checkbox').forEach(e=>{if(removeNames.includes(e.name))e.checked=false;});input.dispatchEvent(new Event('input',{bubbles:true}));}}});
  }
  function bindPath(input){
    if(input.dataset.mediaBound)return;input.dataset.mediaBound='1';const button=document.createElement('button');button.type='button';button.className='media-choose';button.textContent='Choose from Media Library';input.after(button);
    const host=input.closest('.je-img,.site-image-field')||input.parentElement;let img=host.querySelector('img');if(!img){img=document.createElement('img');img.className='media-field-preview';img.alt='Current image preview';button.after(img);}const refresh=()=>{const url=imageUrl(input.value);img.hidden=!url;if(url)img.src=url;};input.addEventListener('input',refresh);input.addEventListener('change',refresh);refresh();
    button.onclick=()=>open({...fieldOptions(input),onSelect:asset=>{input.value=asset.path;input.dispatchEvent(new Event('input',{bubbles:true}));input.dispatchEvent(new Event('change',{bubbles:true}));img.src=asset.url;img.style.display='';img.hidden=false;retain(input.form||input.closest('form'),asset);}});
  }
  function bindGallery(host){
    if(host.dataset.mediaBound)return;host.dataset.mediaBound='1';const form=host.closest('form')||document.getElementById('property-edit-form');if(!form)return;
    const button=document.createElement('button');button.type='button';button.className='media-choose';button.textContent='Choose from Media Library';button.setAttribute('aria-label','Choose from Media Library for gallery');const pending=document.createElement('div');pending.className='media-pending';host.after(button,pending);const assets=new Map();
    const render=()=>{const field=hidden(form,'media_gallery_ids',JSON.stringify([...assets.keys()]));pending.replaceChildren();assets.forEach(asset=>{const remove=document.createElement('button');remove.type='button';remove.title='Remove pending '+asset.name;const img=document.createElement('img');img.src=asset.url;img.alt=asset.name;remove.append(img);remove.onclick=()=>{assets.delete(asset.id);render();};pending.append(remove);});field.dispatchEvent(new Event('input',{bubbles:true}));};
    button.onclick=()=>open({multiple:true,onSelect:items=>{items.forEach(asset=>{assets.set(asset.id,asset);retain(form,asset);});render();}});
  }
  function bindEditors(){if(!window.CKEDITOR)return;Object.values(CKEDITOR.instances).forEach(editor=>{if(editor._mediaBound||!editor.container?.$)return;editor._mediaBound=true;const button=document.createElement('button');button.type='button';button.className='media-choose';button.textContent='Choose from Media Library';editor.container.$.after(button);button.onclick=()=>open({onSelect:asset=>{const img=document.createElement('img');img.src=asset.url;img.alt='';editor.insertHtml(img.outerHTML);editor.updateElement();retain(editor.element.$.form||editor.element.$.closest('form'),asset);}});});}
  function scan(){
    document.querySelectorAll('input[type=file]').forEach(bindFile);document.querySelectorAll('.je-img-path,[data-media-path]').forEach(bindPath);document.querySelectorAll('input[type=text][name]').forEach(input=>{if(/(?:image(?:_\d+)?|logo|favicon|poster|background)$/i.test(input.name)&&!input.closest('.media-dialog'))bindPath(input);});document.querySelectorAll('.input-images-2').forEach(bindGallery);
    document.querySelectorAll('form').forEach(form=>{if(form.dataset.mediaFormBound)return;form.dataset.mediaFormBound='1';form.addEventListener('formdata',event=>{syncForm(form);for(const name of ['_media_selections','_media_references']){const field=[...form.elements].find(e=>e.name===name);if(field)event.formData.set(name,field.value);}});});bindEditors();
  }
  document.addEventListener('submit',e=>{if(e.target instanceof HTMLFormElement)syncForm(e.target);},true);
  window.AdminMediaLibrary={open,scan,retain,syncForm};let scanQueued=false;
  new MutationObserver(()=>{if(scanQueued)return;scanQueued=true;requestAnimationFrame(()=>{scanQueued=false;scan();});}).observe(document.body,{childList:true,subtree:true});
  document.addEventListener('click',e=>{if(e.target.closest('[data-open-media-manager]'))open({manage:true});});scan();if(window.CKEDITOR)CKEDITOR.on('instanceReady',bindEditors);if(document.querySelector('[data-media-library-page]'))open({manage:true});
})();
