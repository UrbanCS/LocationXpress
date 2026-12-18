'use strict';
const legs={out:'Livraison',back:'Cueillette'};
let routeFilters={date:'',hour:'',login:'',leg:''};
function roadJob(j){return !j.sale&&(j.delivery||j.response==='Ramassage demandé')}
function routeTime(j,leg){return j.route?.[leg]?.at||(leg==='out'?j.start:j.end)}
function driverChoices(blank){
 return {'':blank,...Object.fromEntries(Object.entries(data.drivers||{}).map(([id,name])=>[id,name+' · '+id]))}
}
function assignRoute(j){
 const stops=Object.keys(legs).filter(leg=>leg==='back'||j.delivery);
 show('Planifier la tournée · L-'+j.id,form('route.assign','<p>'+esc(j.delivery||client(j).address||'Adresse à préciser')+'</p>'+
  stops.map(leg=>'<h3>'+legs[leg]+'</h3>'+fields(select('Livreur',''+leg,driverChoices('Non attribué'),j.route?.[leg]?.login||'')+
   input('Horaire (Toronto)',leg+'At',j.route?.[leg]?.at?local(j.route[leg].at):'','datetime-local'))+
   '<p class="hint">Horaire du contrat si laissé vide · '+date(routeTime({...j,route:null},leg),true)+'</p>').join('')+
   '<p class="hint">Invitez chaque livreur dans la gestion des accès. Seuls ses arrêts du jour seront visibles sur son compte.</p>','Enregistrer la tournée',j.id))
}
function routeLink(addresses,title){
 const url=new URL('https://www.google.com/maps/dir/');
 url.searchParams.set('api','1');url.searchParams.set('travelmode','driving');
 url.searchParams.set('destination',addresses.at(-1));
 if(addresses.length>1)url.searchParams.set('waypoints',addresses.slice(0,-1).join('|'));
 return '<a class="btn" target="_blank" rel="noreferrer noopener" href="'+esc(url.href)+'">'+icon('external-link',16)+esc(title)+'</a>'
}
function routeBoard(){
 const f=routeFilters;
 if(!f.date)f.date=day(data.now);
 const filters=fields(input('Jour','date',f.date,'date','required')+select('Heure','hour',{'':'Toute la journée',...Object.fromEntries(Array.from({length:24},(_,i)=>['h'+String(i).padStart(2,'0'),i+' h']))},f.hour)+
 select('Livreur','login',{...driverChoices('Tous les livreurs'),'-':'Non attribué'},f.login)+select('Étape','leg',{'':'Tous les arrêts',...legs},f.leg));
 return toolbar(nav.routes[0],btn('Aujourd’hui','routeToday')+btn('Actualiser','refresh','','refresh-cw'))+
  section('Planifier les livraisons et les cueillettes','truck','<div id="routeFilters">'+filters+'</div><div id="routeList">'+visitsHTML()+'</div>')
}
function stopsForDay(){
 const f=routeFilters,stops=[];
 for(const j of [...booked,...active].filter(roadJob)){
  for(const leg of Object.keys(legs)){
   const at=routeTime(j,leg),login=j.route?.[leg]?.login||'-';
   if(leg==='out'&&!j.delivery||day(at)!==f.date||f.hour&&'h'+time(at).slice(0,2)!==f.hour||f.leg&&f.leg!==leg||f.login&&f.login!==login)continue;
   stops.push({id:j.id,leg,at,login,address:j.delivery||client(j).address,name:client(j).name,phone:client(j).phone,photos:j.proofs?.[leg]||[],items:j.lines.map(l=>l.qty+' × '+l.name)})
  }
 }
 return stops.sort((a,b)=>a.at-b.at)
}
function visitsHTML(){
 const visits=data.driver?data.visits:stopsForDay();
 const links=[];
 for(const login of new Set(visits.map(x=>x.login))){
  const addresses=visits.filter(x=>x.address&&x.login===login).map(x=>x.address);
  for(let i=0;i<addresses.length;i+=4){
   const name=data.driver?'Ma tournée':data.drivers?.[login]||'Sans livreur';
   links.push(routeLink(addresses.slice(i,i+4),'Carte · '+name+(addresses.length>4?' · '+(1+i/4):'')))
  }
 }
 return '<div class="actions">'+links.join('')+'<a href="https://my.geotab.com/" target="_blank" rel="noopener noreferrer" class="btn">MyGeotab ↗</a></div>'+
  '<p class="hint">Dans Google Maps, Itinéraire ouvre un arrêt depuis votre position si elle est disponible. Carte regroupe les arrêts du livreur par quatre. MyGeotab nécessite votre compte GPS.</p>'+
  (visits.map((s,i)=>'<div class="stop"><div class="stopTime"><b>'+time(s.at)+'</b>'+tag(legs[s.leg],s.leg==='out'?'blue':'yellow')+'</div><div><b>L-'+s.id+' · '+esc(s.name)+'</b><p>'+esc(s.address||'Adresse à compléter')+'</p>'+
   '<small>'+esc(s.items.join(' · '))+'</small>'+(data.driver?'':'<p>'+esc(data.drivers?.[s.login]||'Non attribué')+'</p>')+
   (s.phone?'<a class="loginlink" href="tel:'+esc(s.phone.replace(/[^\d+]/g,''))+'">'+esc(s.phone)+'</a>':'')+
   '<div class="actions">'+(s.address?routeLink([s.address],'Itinéraire'):'')+
   (data.driver?'':btn('Contrat','job',s.id)+ (allowed('rentals')?btn('Attribuer','assignRoute',s.id):''))+
   (data.driver||allowed('rentals')?primary('Photos ('+s.photos.length+')','proofs',s.id+':'+s.leg,'plus'):'')+'</div></div></div>').join('')||empty('Aucun arrêt prévu pour cette sélection.'))
}
function driverScreen(){
 app.innerHTML='<main class="driverPage"><div class="toolbar"><h1>Ma tournée</h1><div class="actions">'+btn('Actualiser','refresh','','refresh-cw')+btn('Mot de passe','pw')+btn('Déconnexion','logout')+'</div></div>'+
  section(user+' · '+date(data.now),'truck',visitsHTML())+'</main>'
}
function proofButtons(j){
 if(j.sale||!allowed('rentals')||!['booked','active','done'].includes(j.state))return '';
 return '<div class="actions">'+(roadJob(j)&&j.state!=='done'?btn('Planifier la tournée','assignRoute',j.id,'truck'):'')+
  Object.keys(legs).map(k=>btn((k==='out'?(j.delivery?'Livraison':'Remise sur place'):(roadJob(j)?'Cueillette':'Retour sur place'))+' · Photos ('+(j.proofs?.[k]?.length||0)+')','proofs',j.id+':'+k)).join('')+'</div>'
}
function proofDialog(id,leg){
 const j=data.driver?null:job(id),count=data.driver?data.visits.find(x=>x.id==id&&x.leg===leg).photos.length:j.proofs?.[leg]?.length||0;
 const title=data.driver||roadJob(j)?legs[leg]:leg==='out'?'Remise sur place':'Retour sur place';
 show('L-'+id+' · '+title,(!data.driver?btn('Retour au contrat','job',id):'')+
  '<div class="actions">'+Array.from({length:count},(_,i)=>btn('Photo '+(i+1),'proofView',[id,leg,i].join(':'))).join('')+'</div><div id="proofImage"></div>'+
  form('proof.add','<p>Photographiez l’équipement et son état. Évitez les personnes et les documents.</p>'+
  input('Prendre ou choisir une photo','photo','','file','accept="image/*" required')+
  '<div id="proofPreview"></div><p class="hint">Une photo enregistrée reste datée et rattachée au contrat. Elle est réservée au personnel autorisé.</p>','Ajouter au contrat',id+':'+leg),true)
}
async function showProof(id,leg,index){
 const box=$('#proofImage');
 const r=(await call('proof.view',{id,leg,index})).result;
 box.innerHTML='<img class="proof" alt="État de l’équipement" src="data:image/jpeg;base64,'+r.image+'"><p>'+date(r.at,true)+' · '+esc(r.author)+'</p>'
}
async function photoInput(input){
 const file=input.files[0],preview=$('#proofPreview');
 input.ready=null;preview.replaceChildren();
 if(!file)return;
 if(file.size>25000000)throw Error('Choisissez une photo de moins de 25 Mo.');
 const src=await createImageBitmap(file),ratio=Math.min(1,1500/Math.max(src.width,src.height));
 const canvas=document.createElement('canvas');
 canvas.width=Math.round(src.width*ratio);canvas.height=Math.round(src.height*ratio);
 canvas.getContext('2d').drawImage(src,0,0,canvas.width,canvas.height);src.close();
 if(input.files[0]!==file)return;
 const jpg=canvas.toDataURL('image/jpeg',.85);
 input.ready=jpg.split(',')[1];
 preview.innerHTML='<img class="proof" alt="Aperçu de la photo" src="'+jpg+'">'
}
document.addEventListener('change',e=>{
 if(e.target.name==='photo')photoInput(e.target).catch(()=>error(Error('Impossible de préparer cette photo. Choisissez une image JPEG ou PNG.')));
 if(e.target.closest('#routeFilters')){
  routeFilters[e.target.name]=e.target.value;$('#routeList').innerHTML=visitsHTML()
 }
 if(e.target.name==='driverRole')driverToggle(e.target.form)
});
function driverToggle(f){
 const driver=f.elements.driverRole.value==='driver';
 $('.employeePermissions',f).hidden=driver;
 for(const x of $$('[name=rights]',f))x.disabled=driver
}
