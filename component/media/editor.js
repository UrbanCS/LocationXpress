'use strict';
function legacyDescription(raw){
 // Escape all input first. Only these formatting tokens can produce HTML.
 const inline=s=>esc(s).replace(/\*\*([^*\n]+)\*\*/g,'<strong>$1</strong>').replace(/_([^_\n]+)_/g,'<em>$1</em>');
 let html='',list='';
 for(const l of (raw||'').split(/\r?\n/)){
  const t=l.trim(),mode=/^- /.test(t)?'ul':/^\d+\. /.test(t)?'ol':'';
  if(list!==mode){if(list)html+='</'+list+'>';if(mode)html+='<'+mode+'>';list=mode}
  if(mode)html+='<li>'+inline(t.replace(/^(?:-|\d+\.) /,''))+'</li>';
  else if(t)html+=t.startsWith('## ')?'<h3>'+inline(t.slice(3))+'</h3>':'<p>'+inline(t)+'</p>'
 }
 return '<div class="richText">'+html+(list?'</'+list+'>':'')+'</div>'
}

// Only text, known formatting and validated destinations are rendered, never stored HTML.
const richPrefix='LX-RICH-1:';
function linkDestination(value){
 if(typeof value!=='string'||/[\x00-\x20\x7f\\]/.test(value)||value.length>2048)return '';
 if(/^mailto:[^@?&#]+@[^@?&#]+\.[^@?&#]+$/i.test(value)&&!/%0[da]/i.test(value))return value;
 if(/^tel:\+?\d[\d().-]{5,23}$/i.test(value))return value;
 if(!/^https?:\/\//i.test(value))return '';
 try{
  const u=new URL(value);
  return u.hostname&&!u.username&&!u.password?u.href:''
 }catch{return ''}
}
function safeDescriptionOps(ops){
 if(!Array.isArray(ops))return null;
 const clean=[];
 for(const op of ops){
  if(!op||typeof op.insert!=='string')return null;
  const a=op.attributes||{},attrs={};
  for(const k of ['bold','italic','underline','strike'])if(a[k]===true)attrs[k]=true;
  if(typeof a.color==='string'&&/^#[0-9a-f]{6}$/i.test(a.color))attrs.color=a.color;
  const href=linkDestination(a.link);
  if(href)attrs.link=href;
  if([2,3].includes(a.header))attrs.header=a.header;
  if(['center','right','justify'].includes(a.align))attrs.align=a.align;
  if(['bullet','ordered'].includes(a.list))attrs.list=a.list;
  clean.push({insert:op.insert,attributes:attrs})
 }
 return clean
}
function descriptionOps(raw){
 if(!raw?.startsWith(richPrefix))return null;
 try{return safeDescriptionOps(JSON.parse(raw.slice(richPrefix.length)))}catch{return null}
}
function descriptionText(raw){
 const ops=descriptionOps(raw);
 return ops?ops.map(o=>o.insert).join(''):raw||''
}
function descriptionHTML(raw){
 const ops=descriptionOps(raw);
 if(!ops)return legacyDescription(raw);
 let html='',list='',line='';
 function end(a){
  const next=a.list==='bullet'?'ul':a.list==='ordered'?'ol':'';
  if(next!==list){if(list)html+='</'+list+'>';if(next)html+='<'+next+'>';list=next}
  const tag=list?'li':a.header?'h'+a.header:'p';
  html+='<'+tag+(a.align?' style="text-align:'+a.align+'"':'')+'>'+(line||'<br>')+'</'+tag+'>';
  line=''
 }
 for(const {insert,attributes:a} of ops){
  const parts=insert.split('\n');
  for(const [i,part] of parts.entries()){
   if(i)end(a);
   if(!part)continue;
   let s=esc(part);
   for(const [key,t] of [['bold','strong'],['italic','em'],['underline','u'],['strike','s']])if(a[key])s='<'+t+'>'+s+'</'+t+'>';
   if(a.color)s='<span style="color:'+a.color+'">'+s+'</span>';
   if(a.link)s='<a href="'+esc(a.link)+'" target="_blank" rel="noopener noreferrer">'+s+'</a>';
   line+=s
  }
 }
 if(line)end({});
 return '<div class="richText">'+html+(list?'</'+list+'>':'')+'</div>'
}
function originalLanguage(p){return p.source?'en':'fr'}
function equipmentCopy(p,lang){return lang===originalLanguage(p)?p:p[lang]}
function equipmentEditor(p){
 const languages=['fr','en'];
 const toggles=languages.map(lang=>'<button type="button" data-language="'+lang+'" aria-controls="copy-'+lang+'" aria-pressed="'+(lang==='fr')+'">'+languageNames[lang]+'</button>').join('');
 return '<section class="equipmentCopy notranslate" translate="no"><div class="copyHeading"><h3>Traductions</h3>'+
  '<div class="copySwitch" role="group" aria-label="Langue de la fiche">'+toggles+'</div></div>'+
  languages.map(lang=>{
   const copy=equipmentCopy(p,lang),language=lang==='fr'?'français':'anglais';
   return '<div id="copy-'+lang+'" data-copy="'+lang+'" '+(lang==='fr'?'':'hidden')+'>'+
    '<label>Nom en '+language+'<input type="text" lang="'+lang+'-CA" maxlength="100" autocomplete="off" value="'+esc(copy?.name)+'"></label>'+
    (copy?'':'<small class="hint">Traduction facultative. Si vous laissez cette version vide, le catalogue affiche le texte d’origine.</small>')+
    editorMarkup(lang,language)+'</div>'
  }).join('')+'</section>'
}
function mountEquipmentEditor(p){
 const box=$('.equipmentCopy',modal),f=box.closest('form');
 const buttons=$$('[data-language]',box),panels=$$('[data-copy]',box);
 function switchTo(lang){
  for(const b of buttons)b.setAttribute('aria-pressed',String(b.dataset.language===lang));
  for(const panel of panels)panel.hidden=panel.dataset.copy!==lang
 }
 for(const b of buttons)b.addEventListener('click',()=>switchTo(b.dataset.language));
 for(const panel of panels){
  const lang=panel.dataset.copy;
  mountEditor($('.productEditor',panel),equipmentCopy(p,lang)?.details||'',lang)
 }
 // The two panels keep their own editing history and selections, even in preview.
 f.readTexts=()=>{
  const texts={};
  for(const panel of panels){
   const lang=panel.dataset.copy,input=$('input',panel),name=input.value.trim();
   try{
    const details=$('.productEditor',panel).readDescription();
    if(!name&&!details&&!equipmentCopy(p,lang))continue;
    if(!name)throw Error('Indiquez le nom en '+(lang==='fr'?'français':'anglais')+'.');
    texts[lang]={name,details}
   }catch(e){
    switchTo(lang);
    if(!name)input.focus();
    throw e
   }
  }
  return texts
 };
 // A text-only save has no reason to recalculate rates or touch availability.
 const inventoryFields=()=>JSON.stringify([...new FormData(f)].filter(([k])=>k!=='extraSearch'));
 const initial=inventoryFields();
 f.onlyTexts=()=>!!p.id && initial===inventoryFields()
}
function editorMarkup(lang,language){
 const command=(key,text,label=text)=>'<button type="button" data-edit="'+key+'" aria-label="'+label+'" title="'+label+'">'+text+'</button>';
 return '<div class="productEditor"><strong id="descriptionLabel-'+lang+'">Description en '+language+'</strong>'+
 '<div class="editorFrame"><div class="editBar" role="group" aria-label="Mise en forme de la description">'+
 command('undo','↶','Annuler la modification')+command('redo','↷','Rétablir')+
 '<select aria-label="Style du paragraphe" data-style="header"><option value="">Paragraphe</option><option value="2">Titre</option><option value="3">Sous-titre</option></select>'+
 command('bold','<b>G</b>','Gras')+command('italic','<i>I</i>','Italique')+command('underline','<u>S</u>','Souligner')+command('strike','<s>abc</s>','Barrer')+
 '<input type="color" value="#121b2c" title="Couleur du texte" aria-label="Couleur du texte" data-style="color">'+
 '<select aria-label="Alignement" data-style="align"><option value="">À gauche</option><option value="center">Centré</option><option value="right">À droite</option><option value="justify">Justifié</option></select>'+
 command('bullet','• Liste','Puces')+command('ordered','1. Liste','Numéros')+command('link','Hyperlien')+command('clear','Effacer le format')+command('preview','Aperçu')+'</div>'+
 '<div class="linkPanel" hidden><div class="fields"><label>Texte du lien<input class="linkLabel" type="text" maxlength="500"></label><label>Adresse du lien<input class="linkUrl" type="text" placeholder="https://…" maxlength="2048" autocomplete="off"></label>'+
 '</div><div class="actions">'+command('apply','Appliquer le lien')+command('unlink','Retirer le lien')+command('dismiss','Annuler')+'</div><small role="alert"></small></div>'+
 '<div class="productText"></div><div class="productPreview" lang="'+lang+'-CA" hidden></div></div><small class="editorTip">Sélectionnez du texte pour le mettre en forme ou insérer un hyperlien.</small></div>'
}
function mountEditor(frame,original,lang){
 const container=$('.productText',frame);
 frame.readDescription=()=>original;
 if(!allowed('inventory')||typeof Quill==='undefined'){
  frame.innerHTML='<strong>Description</strong>'+descriptionHTML(original);
  if(allowed('inventory'))frame.insertAdjacentHTML('beforeend','<p class="danger">Éditeur indisponible. Rechargez la page pour modifier la description.</p>');
  return
 }
 const q=new Quill(container,{formats:['header','bold','italic','strike','underline','link','color','align','list'],modules:{toolbar:false,history:{userOnly:true}},placeholder:'Décrivez cet équipement…'});
 q.root.setAttribute('aria-labelledby','descriptionLabel-'+lang);q.root.setAttribute('role','textbox');q.root.setAttribute('aria-multiline','true');
 q.root.setAttribute('lang',lang+'-CA');
 const ops=descriptionOps(original);
 if(ops)q.setContents(ops,'silent');
 else if(original)q.setContents(q.clipboard.convert({html:legacyDescription(original)}),'silent');
 q.history.clear();
 const bar=$('.editBar',frame),preview=$('.productPreview',frame),panel=$('.linkPanel',frame),url=$('.linkUrl',panel),label=$('.linkLabel',panel);
 let range={index:0,length:0},modified=false,linkRange;
 const cmd=k=>$('[data-edit="'+k+'"]',frame);
 function serialize(){
  if(!modified)return original;
  const ops=safeDescriptionOps(q.getContents().ops);
  if(!ops)throw Error('La description accepte uniquement du texte mis en forme.');
  if(!q.getText().trim())return '';
  return richPrefix+JSON.stringify(ops)
 }
 frame.readDescription=()=>{
  if(!panel.hidden)throw Error('Appliquez ou annulez le lien avant d’enregistrer la fiche.');
  const str=serialize();
  if(str.length>30000)throw Error('Description trop longue. Raccourcissez le texte ou retirez une partie de la mise en forme.');
  return str
 };
 function refresh(){
  const r=q.getSelection()||range;
  range={index:Math.min(q.getLength()-1,r.index),length:Math.min(r.length,Math.max(0,q.getLength()-1-r.index))};
  const a=q.getFormat(range.index,range.length);
  for(const key of ['bold','italic','underline','strike','link','bullet','ordered']){
   cmd(key).setAttribute('aria-pressed',String(!!a[key]||a.list===key))
  }
  for(const el of $$('[data-style]',bar)){
   const k=el.dataset.style;
   el.value=k==='color'?(/^#[a-f0-9]{6}$/i.test(a.color)?a.color:'#121b2c'):a[k]||''
  }
 }
 q.on('selection-change',r=>{if(r)refresh()});
 q.on('text-change',()=>{modified=true;queueMicrotask(refresh)});
 const restore=r=>q.setSelection(r.index,r.length,'silent');
 function format(k,value){
  const r={...range};restore(r);q.format(k,value,'user');refresh()
 }
 bar.addEventListener('mousedown',e=>{if(e.target.closest('button'))e.preventDefault()});
 bar.addEventListener('change',e=>{
  const k=e.target.dataset.style,v=e.target.value;
  if(k)format(k,k==='header'?Number(v)||false:v||false)
 });
 function openLink(){
  const r={...range},a=q.getFormat(r.index,r.length);
  if(a.link&&typeof a.link==='string'&&!r.length){
   let start=r.index,end=start;
   while(start>0&&q.getFormat(start-1,1).link===a.link)start--;
   while(end<q.getLength()-1&&q.getFormat(end,1).link===a.link)end++;
   r.index=start;r.length=end-start
  }
  const text=q.getText(r.index,r.length);
  if(text.includes('\n'))throw Error('Sélectionnez du texte dans un seul paragraphe.');
  linkRange=r;label.value=text;url.value=typeof a.link==='string'?a.link:linkDestination(text);
  cmd('unlink').hidden=!a.link;$('small',panel).textContent='';
  panel.hidden=false;bar.inert=true;q.disable();(text?url:label).focus()
 }
 function finishLink(action){
  const dest=linkDestination(url.value.trim()),name=label.value.trim()?label.value:dest;
  if(action==='apply'&&!dest){
   $('small',panel).textContent='Adresse invalide. Utilisez https://, http://, mailto: ou tel:.';url.focus();return
  }
  const {index,length}=linkRange;
  panel.hidden=true;bar.inert=false;q.enable();
  if(action==='unlink')q.formatText(index,length,'link',false,'user');
  if(action==='apply'){
   if(name===q.getText(index,length))q.formatText(index,length,'link',dest,'user');
   else{
    const Delta=Quill.import('delta');
    const attrs=q.getFormat(index,Math.min(1,length));
    const inline=Object.fromEntries(['bold','italic','underline','strike','color'].filter(k=>attrs[k]).map(k=>[k,attrs[k]]));
    q.updateContents(new Delta().retain(index).delete(length).insert(name,{...inline,link:dest}),'user')
   }
   q.setSelection(index+name.length,0,'silent');q.format('link',false,'silent')
  }else restore(linkRange);
  url.value='';label.value='';refresh()
 }
 function run(k){
  if(['apply','unlink','dismiss'].includes(k))return finishLink(k);
  if(k==='preview'){
   const open=preview.hidden;
   if(open)preview.innerHTML=descriptionHTML(serialize());
   preview.hidden=!open;container.hidden=open;
   for(const el of $$('button,select,input',bar))if(el!==cmd(k))el.disabled=open;
   const toggle=cmd(k);
   toggle.title=toggle.textContent=open?'Modifier':'Aperçu';
   toggle.setAttribute('aria-label',toggle.title);toggle.setAttribute('aria-pressed',String(open));return
  }
  if(k==='link')return openLink();
  if(k==='undo'||k==='redo')return q.history[k]();
  if(k==='clear'){const r={...range};q.removeFormat(r.index,r.length,'user');restore(r);refresh();return}
  const a=q.getFormat(range.index,range.length);
  if(k==='ordered'||k==='bullet')format('list',a.list===k?false:k);
  else format(k,!a[k])
 }
 frame.addEventListener('click',e=>{
  const k=e.target.closest('button')?.dataset.edit;
  if(k)try{run(k)}catch(err){error(err)}
 });
 frame.addEventListener('keydown',e=>{
  if(e.target.closest('.linkPanel')&&(e.key==='Escape'||(e.key==='Enter'&&e.target.tagName==='INPUT'))){
   e.preventDefault();e.stopPropagation();finishLink(e.key==='Escape'?'dismiss':'apply')
  }else if(e.target.closest('.ql-editor')&&(e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='k'){
   e.preventDefault();try{openLink()}catch(err){error(err)}
  }
 });
 refresh()
}
