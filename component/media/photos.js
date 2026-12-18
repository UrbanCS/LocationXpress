'use strict';
function galleryURLs(p){
 return p.photos?.length?p.photos:p.photo?[p.photo]:[]
}
function photoStrip(urls,selected){
 if(urls.length<2)return '';
 return '<div class="photoStrip" role="group" aria-label="'+catalogText('Choisir une photo','Select a photo')+'">'+urls.map((url,i)=>
  '<button type="button" data-picture="'+i+'" aria-label="Photo '+(i+1)+'" aria-pressed="'+(i===selected)+'"><img alt="" src="'+esc(url)+'"></button>'
 ).join('')+'</div>'
}
function catalogGallery(p){
 const urls=galleryURLs(p);
 if(!urls.length)return pic(p);
 return '<div class="publicPhotos"><button class="photoZoom" type="button" aria-label="'+catalogText('Agrandir la photo','Enlarge photo')+'" aria-expanded="false">'+pic(p)+'</button>'+photoStrip(urls,0)+'</div>'
}
document.addEventListener('click',e=>{
 const gallery=e.target.closest('.publicPhotos');
 if(!gallery)return;
 const thumb=e.target.closest('[data-picture]'),zoom=$('.photoZoom',gallery);
 if(thumb){
  for(const button of $$('[data-picture]',gallery))button.setAttribute('aria-pressed',String(button===thumb));
  $('img',zoom).src=$('img',thumb).src
 }else if(e.target.closest('.photoZoom')){
  const enlarged=gallery.classList.toggle('expanded');
  zoom.setAttribute('aria-expanded',String(enlarged));
  zoom.setAttribute('aria-label',enlarged?catalogText('Réduire la photo','Shrink photo'):catalogText('Agrandir la photo','Enlarge photo'))
 }
});

// Only indices belonging to this product and newly encoded pixels are submitted.
// No browser-supplied remote URL or filesystem path is accepted by the API.
async function preparePhoto(source,rotate=false){
 let src;
 if(rotate){
  src=new Image();src.src=source;
  await src.decode()
 }else{
  if(!['image/jpeg','image/webp','image/png','image/avif'].includes(source.type)||source.size>25000000)
   throw Error('Choisissez une image JPEG, PNG, WebP ou AVIF de 25 Mo maximum.');
  src=await createImageBitmap(source)
 }
 try{
  const w=src.naturalWidth||src.width,h=src.naturalHeight||src.height;
  const ratio=Math.min(1,(demo?850:1600)/Math.max(w,h));
  const width=Math.max(1,Math.round(w*ratio)),height=Math.max(1,Math.round(h*ratio));
  const canvas=document.createElement('canvas');
  canvas.width=rotate?height:width;canvas.height=rotate?width:height;
  const ctx=canvas.getContext('2d');
  ctx.fillStyle='#fff';ctx.fillRect(0,0,canvas.width,canvas.height);
  if(rotate){ctx.translate(height,0);ctx.rotate(Math.PI/2)}
  ctx.drawImage(src,0,0,width,height);
  for(const quality of [.92,.82,.7,.55]){
   const url=canvas.toDataURL('image/jpeg',quality);
   if(url.startsWith('data:image/jpeg;base64,')&&url.length<(demo?320000:1750000))return url
  }
  throw Error('Photo trop lourde. Choisissez une image plus petite.')
 }finally{src.close?.()}
}
function mountPhotoEditor(p){
 const box=$('.photoEditor',modal),form=box.closest('form'),edit=allowed('inventory');
 const original=galleryURLs(p).map((url,keep)=>({url,keep}));
 let items=original.slice(),selected=0,processing=false,replace=false;
 const dirty=()=>items.length!==original.length||items.some((v,i)=>v!==original[i]);
 const button=(action,label,iconName='')=>'<button type="button" data-photo-action="'+action+'" class="btn">'+(iconName?icon(iconName,16):'')+label+'</button>';
 const picker=document.createElement('input');
 picker.type='file';picker.hidden=true;picker.accept='image/jpeg,image/png,image/webp,image/avif';
 box.after(picker);
 function renderPhotos(){
  const current=items[selected];
  const hero=current?'<button type="button" class="photoHero" data-photo-action="zoom" aria-label="Agrandir la photo" aria-expanded="false"><img src="'+esc(current.url)+'" alt="Photo '+(selected+1)+' de l’équipement"></button>':
   '<div class="photoHero">'+icon('package',38)+'</div>';
  const controls=edit?'<div class="actions">'+(items.length<6?button('add','Ajouter une photo','plus'):'')+
    (current?button('replace','Remplacer')+button('turn','Pivoter')+(selected?button('first','Définir comme principale'):'')+button('remove','Supprimer'):'')+'</div>':'';
  box.innerHTML=hero+'<div class="photoDetails"><div class="photoTitle"><h3>Photos de l’équipement</h3><span>'+items.length+' / 6</span></div>'+
   (current?'<small>'+(selected?'Photo '+(selected+1):'Photo principale')+' · Français et anglais</small>':'<small>Aucune photo ajoutée</small>')+
   photoStrip(items.map(v=>v.url),selected)+controls+
   (dirty()?'<div class="photoPending"><span>Modifications à enregistrer</span>'+button('reset','Annuler les changements de photos')+'</div>':'')+
   '<div role="status" class="photoStatus"></div></div>';
  box.classList.remove('expanded')
 }
 function report(message){$('.photoStatus',box).textContent=message}
 async function change(files,turn=false){
  if(!edit||processing||!files.length)return;
  if(!replace&&items.length+files.length>6)return report('Vous pouvez conserver jusqu’à six photos.');
  processing=true;box.setAttribute('aria-busy','true');report('Préparation des photos…');
  try{
   const additions=[];
   for(const file of files)additions.push({url:await preparePhoto(file,turn)});
   const next=items.slice(),start=replace?selected:items.length;
   next.splice(start,replace?1:0,...additions);
   if(new Set(next.map(x=>x.url)).size!==next.length)throw Error('Cette photo est déjà sur la fiche.');
   items=next;selected=start;renderPhotos()
  }catch(e){report(e instanceof DOMException?'Photo illisible. Essayez une autre image.':e.message)}
  finally{processing=false;box.removeAttribute('aria-busy');picker.value=''}
 }
 picker.addEventListener('change',()=>change([...picker.files]));
 box.addEventListener('click',e=>{
  if(processing)return;
  const thumb=e.target.closest('[data-picture]');
  if(thumb){selected=Number(thumb.dataset.picture);renderPhotos();$('[data-picture="'+selected+'"]',box).focus({preventScroll:true});return}
  const b=e.target.closest('[data-photo-action]'),op=b?.dataset.photoAction;
  if(op==='zoom'){
   const open=box.classList.toggle('expanded');
   b.setAttribute('aria-expanded',String(open));b.setAttribute('aria-label',open?'Réduire la photo':'Agrandir la photo');return
  }
  if(!edit||!op)return;
  if(op==='add'||op==='replace'){
   replace=op==='replace';picker.multiple=!replace;picker.click();return
  }
  if(op==='turn'){replace=true;change([items[selected].url],true);return}
  if(op==='remove'){items.splice(selected,1);selected=Math.max(0,selected-1)}
  if(op==='first'){items.unshift(...items.splice(selected,1));selected=0}
  if(op==='reset'){items=original.slice();selected=0}
  renderPhotos()
 });
 form.readGallery=()=>{
  if(processing)throw Error('Attendez la fin de la préparation des photos.');
  if(!dirty())return null;
  const gallery=items.map(x=>x.keep??{image:x.url.split(',')[1]});
  if(JSON.stringify(gallery).length>(demo?700000:6300000))throw Error('Enregistrez les photos en plusieurs fois.');
  return gallery
 };
 renderPhotos()
}
