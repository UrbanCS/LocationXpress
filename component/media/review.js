'use strict';
// The original count remains separate from each confirmed internal rental item.
let review=null,reviewSortOrder='asc';
function bookingRight(login){
 const person=peopleAccess.find(x=>x.login===login);
 const owner=peopleAccess.find(x=>!x.employee&&x.company===person.reviewCompany);
 const grant=!person.reviewBooking;
 show((grant?'Autoriser les réservations':'Retirer le droit de réservation')+' · '+login,
  form(grant?'allowBooking':'denyBooking','<p>Inventaire complet · '+esc(owner.name)+'</p>'+
   '<input type="hidden" name="target" value="'+esc(owner.login)+'">'+
   (grant?'<p>Ce compte pourra confirmer les quantités et tarifs au premier usage et créer une réservation au comptoir avec une nouvelle fiche client. Seuls le numéro et le total de sa réservation seront retournés. Aucun accès aux autres dossiers.</p>':
   '<p>Les réservations enregistrées et le droit de validation du relevé seront conservés.</p>'),grant?'Autoriser':'Retirer ce droit',login))
}
function reviewRight(login){
 const p=peopleAccess.find(x=>x.login===login);
 const owners=peopleAccess.filter(x=>x.company&&!x.employee);
 const assigned=owners.find(x=>x.company===p.reviewCompany);
 const access=assigned?
  '<p>Retirer à '+esc(login)+' l’accès au relevé de '+esc(assigned.name)+' ? Les notes et validations resteront enregistrées.</p>'+
  '<input type="hidden" name="target" value="'+esc(assigned.login)+'">':
  select('Inventaire complet de l’entreprise','target',{'':'Choisir une entreprise',...Object.fromEntries(owners.map(x=>[x.login,x.name+' · '+x.login]))},'','required')+
  '<p>Ce compte pourra consulter les lignes et les coûts, ajouter des notes et valider les lignes. Son espace habituel reste inchangé.</p>'+
  '<p class="hint">Ce droit exclut l’import, le stock actif, les dossiers du client et les réglages Square.</p>';
 show((assigned?'Retirer le relevé · ':'Partager un relevé · ')+login,
  form(assigned?'revokeReview':'grantReview',access,assigned?'Retirer l’accès':'Accorder l’accès au relevé',login))
}
const reviewFlags={gap:'Écart',negative:'Inventaire négatif',afterNegative:'« Après » négatif',missing:'Sans description',repeated:'Extension répétée'};
function reviewTitle(){return 'Inventaire complet · '+review.company}
function reviewSummary(r){
 const t=r.totals;
 return '<div class="countStats">'+[[t.lines,t.lines>1?'lignes':'ligne'],[t.codes,t.codes>1?'codes d’article':'code d’article'],[t.serial,'nº de série'],[t.gap,t.gap>1?'écarts':'écart']].map(([n,l])=>
  '<div><b>'+n.toLocaleString('fr-CA')+'</b>'+l+'</div>').join('')+'</div>'+
   '<p class="hint">'+(r.booking?'Choisissez Réserver ou sélectionnez plusieurs équipements. Au premier usage, confirmez le stock et les tarifs.':'Les quantités et tarifs de location sont confirmés séparément. Seuls les comptes autorisés peuvent réserver depuis la gestion.')+'</p>'
}
async function reviewCall(op,payload={}){
 if(busy)return;
 busy=true;
 const current=review;
 try{
  const {result:r}=await call('review.'+op,{target:current.target,tenant:current.tenant,...payload});
  if(current!==review)return;
  if(company&&!current.target&&r.newVersion===data.version+1)data.version=r.newVersion;
  if(op==='preview'){
   current.file=payload.file;current.preview=r;
   show('Vérifier avant l’import · '+r.company,reviewSummary(r)+
    '<ul><li>Inventaire négatif · '+r.totals.negative+'</li><li>« Après » négatif · '+r.totals.afterNegative+'</li><li>Description manquante · '+r.totals.missing+'</li><li>Paires article / extension répétées · '+r.totals.repeated+'</li></ul>'+
    '<p>Toutes les lignes seront conservées pour validation privée. Aucune publication ni réservation.</p>'+
    '<div class="actions">'+primary('Importer en privé','reviewImport','','upload')+btn('Annuler','close')+'</div>',true);
   return
  }
  const preview=current.preview;
  review={target:current.target,query:current.query,filter:current.filter,page:current.page,selected:new Map(),...r};
  if(!r.rows){
   if(data.reviewAccess||r.limited){
    show(reviewTitle(),'<p>Aucun relevé à vérifier pour le moment. Le responsable peut importer le fichier.</p>');
    return
   }
   show(reviewTitle(),'<p>Déposez le relevé de comptage Excel de 19 colonnes, de « Item » à « Après ». Il restera accessible au responsable de cette entreprise, à l’administration Joomla et aux comptes expressément autorisés à la validation.</p>'+
    '<p class="hint">Le stock actif et le catalogue public restent inchangés.</p>'+
    form('reviewPreview',input('Relevé Excel','file','','file','accept=".xlsx" required'),'Vérifier le fichier'));
   return
  }
  reviewList();
  if(op==='import'){
   if(preview.rowsHash!==r.rowsHash||preview.catalogHash!==r.catalogHash)throw Error('Comparaison avec l’aperçu impossible. Vérifiez le relevé.');
   toast('Inventaire enregistré en privé')
  }
  if(op==='check')toast('Suivi enregistré sans modifier le stock')
 }finally{busy=false}
}
async function openReview(target=''){
 review={target,query:'',filter:'',page:0};
 await reviewCall('info')
}
function reviewList(){
 const r=review,done=values(r.checks).filter(c=>c.checked).length;
 const options={'':'Toutes les lignes',...(r.booking?{ready:'Tarifs enregistrés',setup:'À configurer'}:{}),...(r.limited?{}:{pending:'À vérifier',done:'Vérifiées',...reviewFlags})};
 show(reviewTitle(),tag('Privé · hors catalogue','yellow')+' '+(r.limited?'<p>Choisissez les équipements à réserver. Seul le personnel autorisé peut configurer les tarifs.</p>':
  tag(done+' / '+r.totals.lines+' vérifiées',done?'green':'')+reviewSummary(r))+
  '<div class="fields reviewFilters">'+input('Recherche','reviewQuery',r.query,'search','id="reviewQuery" placeholder="Code, description, série, nº de ligne…"')+
  select('Filtrer','reviewFilter',options,r.filter,'id="reviewFilter"')+inventorySortField('reviewSort',reviewSortOrder,'Ordre du fichier')+'</div>'+
  '<div id="reviewResults"></div>'+(r.limited?'':'<details class="countProof"><summary>Contrôle de l’import</summary>'+
  '<p>Enregistré le '+date(r.imported,true)+' · Empreintes SHA-256</p>'+
  ['sourceHash','rowsHash','catalogHash'].map((key,i)=>'<p>'+['Classeur','Lignes conservées','Fiches actives'][i]+'<code>'+esc(r[key])+'</code></p>').join('')+'</details>'),true);
 reviewResults()
}
function reviewName(r,n){
 return (r.booking?.linked[r.booking.groups[n]]?.name||r.rows[n][1]||'').trim()
}
function reviewKeys(r,order){
 const q=fold(r.query.trim()),f=r.filter;
 const keys=Object.keys(r.rows).filter(n=>{
  const v=r.rows[n],done=!!r.checks?.[n]?.checked,p=r.booking?.linked[r.booking.groups[n]];
  if(f && !(f==='ready'?!!p:f==='setup'?!p:f==='done'?done:f==='pending'?!done:r.flags[n].includes(f)))return false;
  return !q||n===q||fold([v[0],v[1],v[2],v[3],v[4],v[5],v[16],p?.name].join(' ')).includes(q)
 });
 return orderedInventory(keys,order,n=>reviewName(r,n))
}
function reviewResults(){
 const r=review,size=15,keys=reviewKeys(r,reviewSortOrder);
 const pages=Math.max(1,Math.ceil(keys.length/size));
 r.page=Math.max(0,Math.min(r.page,pages-1));
 const start=r.page*size;
 const rows=keys.slice(start,start+size).map(n=>{
  const v=r.rows[n];
   if(r.booking){
    const group=r.booking.groups[n],p=r.booking.linked[group],chosen=r.selected.has(group);
    const canSelect=p?!p.archived&&p.stock>0:r.booking.setup;
    const title='<b>'+esc(reviewName(r,n)||'Sans description')+'</b><small>'+esc([v[0],v[2],v[3]].filter(Boolean).join(' · '))+' · Ligne '+n+'</small>';
    const status=p?.archived?tag('Archivé','blue'):p?tag(money(p.day)+' / j','green')+'<small>Stock · '+p.stock+'</small>':tag('À configurer','yellow');
    return '<div class="reviewItem">'+
      (canSelect?'<button class="pickItem" data-op="reviewSelect" data-arg="'+n+'" aria-label="Sélectionner la ligne '+n+'" aria-pressed="'+chosen+'">'+(chosen?icon('check',16):'')+'</button>':'<span></span>')+
      (r.limited?'<div>'+title+'</div>':'<button class="reviewInfo" data-op="reviewLine" data-arg="'+n+'">'+title+
       '<small>'+(doneLabel(r,n))+'</small></button>')+
      '<div>'+status+'</div>'+(canSelect?primary('Réserver','reviewBook',n,'calendar-check'):'<small>'+(p?.archived?'Indisponible':p?'Stock nul':'Voir le responsable')+'</small>')+'</div>'
   }
  return row('reviewLine',n,[
   '<b>'+esc(v[0])+'</b><small>'+esc(reviewName(r,n)||'Sans description')+'</small>',
   'Ligne '+n+'<small>'+esc([v[2],v[3]].filter(Boolean).join(' · '))+'</small>',
   'G · '+esc(v[6])+'<small>R · '+esc(v[17])+'</small>',
   tag('Écart '+v[11],Number(v[11])?'yellow':'')+'<small>Après · '+esc(v[18])+'</small>',
   tag(r.checks[n]?.checked?'Vérifiée':'À vérifier',r.checks[n]?.checked?'green':'')+
    r.flags[n].filter(k=>k!=='gap').map(k=>tag(reviewFlags[k],'red')).join(' ')
  ])
 });
 const pager='<div class="countNav"><span>'+keys.length+(keys.length>1?' résultats':' résultat')+' · Page '+(r.page+1)+' / '+pages+'</span><div class="actions">'+
  (r.page?btn('Précédente','reviewPage',r.page-1):'')+(r.page+1<pages?btn('Suivante','reviewPage',r.page+1):'')+'</div></div>';
 const book=r.selected.size?'<div class="actions">'+primary('Réserver la sélection ('+r.selected.size+')','reviewBook','','calendar-check')+btn('Effacer la sélection','reviewSelect')+'</div>':'';
 $('#reviewResults').innerHTML=book+pager+(r.booking?rows.join('')||empty():table(rows,['Article','Ligne · Ext. / Série','Inventaire','Comptage','Suivi']))+(rows.length>5?pager:'')
}
function doneLabel(r,n){
 return esc([r.checks[n]?.checked?'Vérifiée':'À vérifier',...r.flags[n].map(k=>reviewFlags[k])].join(' · '))
}
function reviewLine(n){
 const r=review,v=r.rows[n],c=r.checks[n];
 const detail=v.map((value,i)=>'<div><dt>'+String.fromCharCode(65+i)+' · '+esc(r.columns[i])+'</dt><dd>'+esc(value||'—')+'</dd></div>').join('');
 show('Ligne '+n+' · '+v[0],btn('Retour au relevé','reviewList')+' '+(r.booking?.linked[r.booking.groups[n]]?.archived?tag('Archivé','blue'):r.booking?primary('Réserver','reviewBook',n,'calendar-check'):'')+' '+r.flags[n].map(k=>tag(reviewFlags[k],'yellow')).join(' ')+
  '<dl class="countDetail">'+detail+'</dl>'+
  form('reviewCheck','<label>Note privée<textarea name="note" maxlength="500">'+esc(c?.note)+'</textarea></label>'+
   '<label class="check"><input type="checkbox" name="checked" '+(c?.checked?'checked':'')+'> Ligne vérifiée</label>'+
   '<p class="hint">Cette vérification ne modifie ni les valeurs du fichier ni le catalogue.</p>','Enregistrer le suivi',n),true)
}
function reviewSelect(n){
 const selected=review.selected;
 if(!n)selected.clear();
 else{
  const key=review.booking.groups[n];
  if(selected.has(key))selected.delete(key);
  else if(selected.size>=50)return toast('Maximum de 50 équipements par réservation.');
  else selected.set(key,n)
 }
 reviewResults();
 if(n)$('#reviewResults [data-arg="'+n+'"]')?.focus({preventScroll:true})
}
const rentalRates={half:'Demi-journée',day:'Journée',week:'Semaine',month:'28 jours'};
function reviewItem(n){
 const r=review,v=r.rows[n],group=r.booking.groups[n],p=r.booking.linked[group];
 const repeats=Object.values(r.booking.groups).filter(i=>i===group).length;
 const price=k=>input(rentalRates[k]+' ($)',k,'','number','required min="0.01" step="0.01" max="1000000"');
 return '<section class="reserveItem" data-line="'+n+'" data-group="'+group+'">'+
  '<h3>'+esc(p?.name||v[1]||v[0])+'</h3><p class="hint">'+esc([v[0],v[2],v[3]].filter(Boolean).join(' · '))+' · Ligne '+n+'</p>'+
  (repeats>1?'<p class="flowHint">'+repeats+' lignes ont les mêmes identifiants. Elles partagent un seul stock.</p>':'')+
  (p?'<p>'+Object.keys(rentalRates).map(k=>rentalRates[k]+' · '+money(p[k])).join(' &nbsp; ')+'</p>':
   '<p class="flowHint">Première réservation · Confirmez le stock réel et les tarifs. Ces valeurs seront enregistrées pour les prochaines locations.</p>'+
   (r.limited?'':'<p>Relevé initial · G '+esc(v[6])+' · R '+esc(v[17])+' · Après '+esc(v[18])+' · '+doneLabel(r,n)+'</p>')+
   fields(input('Équipement','itemName',v[1],'text','maxlength="100" required')+input('Catégorie','cat','Équipement','text','maxlength="60" required')+
    input('Stock total à louer','stock','','number','min="1" max="10000" required')+price('day'))+
   '<p class="hint">Modifiez les suggestions au besoin. La demi-journée est proposée à 75 % du tarif quotidien, la semaine à 4 jours et les 28 jours à 12 jours.</p>'+
   '<div class="rateRow">'+price('half')+price('week')+price('month')+'</div>'+
   '<label class="check"><input name="confirmed" type="checkbox" required> Je confirme le stock et les tarifs de cet équipement hors catalogue.</label>')+
  '<div class="reserveQty">'+input('Quantité à réserver','qty',1,'number','required min="1" max="10000"')+'<span class="free" role="status"></span></div></section>'
}
function bookReview(n){
 const r=review,b=r.booking,items=n?[n]:[...r.selected.values()];
 if(items.some(i=>b.linked[b.groups[i]]?.archived))return toast('Équipement archivé. Choisissez un autre équipement.')
 const start=local(data.now+86400);
 const clients=b.delegated?'':customerPicker('',true);
 const contact=b.delegated||allowed('customers')?'<fieldset class="bookingContact"><legend>Nouvelle fiche client</legend>'+
  kindField('',false)+contactFields({},false)+'<p class="hint">Fiche créée avec la réservation. Les avis automatiques sont désactivés pour cette nouvelle fiche.</p></fieldset>':'';
 const mode=b.delegated?'<p class="flowHint">Réservation au comptoir · '+esc(r.company)+'. Vous recevrez le numéro et le total, sans accès aux dossiers de cette entreprise.</p><input type="hidden" name="cid" value="new">':
  '<p>'+tag(data.square,data.mode==='production'?'red':'blue')+'</p>'+
  (data.mode==='production'?'<label class="check"><input type="checkbox" name="realOrder" required> Ce dossier pourra recevoir de vrais paiements Square et envoyer les avis autorisés.</label>':'')+
  (data.mode==='simulation'&&values(data.deliveryModes).includes('client')?'<label class="check"><input type="checkbox" name="counter"> Dossier réel au comptoir · envoyer les avis autorisés au client existant</label>':'');
 show('Nouvelle réservation · '+r.company,btn('Retour à l’inventaire','reviewList')+' '+tag('Hors catalogue','blue')+
  form('reviewReserve',mode+fields(input('Début','start',start,'datetime-local','required')+input('Retour prévu','end',shift(start,24),'datetime-local','required'))+
   '<div class="actions presets">'+[[4,'½ journée'],[24,'1 jour'],[168,'7 jours'],[672,'28 jours']].map(([h,t])=>btn(t,'reviewDuration',h)).join('')+'</div>'+
   items.map(reviewItem).join('')+'<div id="estimate" role="status"></div>'+clients+(b.delegated?'':jobLanguageField())+contact+handoffFields()+
   input('Note interne','note','','text','maxlength="500"'),'Enregistrer la réservation'),true);
 const f=$('form',modal),clientBox=$('.bookingContact',f);
 if(clientBox)bindAddressSearch(f);
 function chooseClient(){
  const choice=f.elements.jobLanguage;
  if(choice)choice.closest('label').hidden=choice.disabled=f.elements.cid.value==='new';
  if(clientBox)clientBox.hidden=clientBox.disabled=f.elements.cid.value!=='new';
  if(f.elements.counter){
   f.elements.counter.disabled=f.elements.cid.value==='new';
   if(f.elements.counter.disabled)f.elements.counter.checked=false
  }
  updateHandoff(f)
 }
 f.addEventListener('input',e=>{
  const field=e.target,item=field.closest('.reserveItem');
  if(field.name==='cid')chooseClient();
  if(item){
   if(field.name==='day'){
    for(const [key,factor] of Object.entries({half:.75,week:4,month:12})){
     const target=$('[name="'+key+'"]',item);
     if(!target.dataset.edited)target.value=field.value?Math.max(.01,Math.round(Number(field.value)*factor*100)/100):''
    }
   }else if(field.name in rentalRates)field.dataset.edited=field.value?'yes':'';
   updateReviewPrice(f)
  }
  if(['start','end'].includes(field.name))reviewPeriod(f)
 });
 chooseClient();reviewPeriod(f)
}
function reviewDuration(hours){
 const f=$('form',modal);
 if(!f.elements.start.value)return;
 f.elements.end.value=shift(f.elements.start.value,Number(hours));reviewPeriod(f)
}
function reviewOrder(f){
 const e=f.elements,b=review.booking;
 return {version:b.version,tenant:review.tenant,sourceHash:review.sourceHash,start:e.start.value,end:e.end.value,
  items:$$('.reserveItem',f).map(el=>{
   const d=key=>$('[name="'+key+'"]',el);
   const item={line:Number(el.dataset.line),qty:d('qty').value};
   if(d('stock'))item.setup={stock:d('stock').value,name:d('itemName').value,cat:d('cat').value,confirmed:d('confirmed').checked,
    ...Object.fromEntries(Object.keys(rentalRates).map(k=>[k,d(k).value]))};
   return item
  })}
}
const periodChecks=new WeakMap();
async function reviewPeriod(f){
 const request=reviewOrder(f),check={};
 periodChecks.set(f,check);updateReviewPrice(f);
 if(!request.start||!request.end||request.start>=request.end)return;
 try{
  const {result}=await call('review.availability',{...request,items:request.items.map(({line})=>({line}))});
  if(!f.isConnected||periodChecks.get(f)!==check)return;
  check.stock=result.stock;
  updateReviewPrice(f)
 }catch(e){if(f.isConnected&&periodChecks.get(f)===check)error(e)}
}
function updateReviewPrice(f){
 const o=reviewOrder(f),b=review.booking,span=(Date.parse(o.end+'Z')-Date.parse(o.start+'Z'))/3600000;
 const days=Math.floor(span/24)+(span%24>4?1:0),half=span%24>0&&span%24<=4?1:0;
 let total=0,complete=true;
 $$('.reserveItem',f).forEach((el,i)=>{
  const item=o.items[i],key=el.dataset.group,p=b.linked[key]||Object.fromEntries(Object.keys(rentalRates).map(k=>[k,Math.round(item.setup[k]*100)]));
  const free=item.setup?item.setup.stock:periodChecks.get(f)?.stock?.[key],label=$('.free',el);
  label.textContent=free===''?'Stock à confirmer':free==null?'Disponibilité à vérifier':free+' disponible(s) pour cette période';
  label.classList.toggle('danger',free!=null&&free!==''&&Number(free)<Number(item.qty));
  if(!Number(item.qty)||!Object.keys(rentalRates).every(k=>p[k]>0))complete=false;
  total+=item.qty*rentalPrice(p,days,half)
 });
 $('#estimate',f).textContent=!(span>0)?'Vérifiez la période.':complete?'Total estimé avec taxes · '+money(total+Math.round(total*b.tax/100)):'Complétez les tarifs pour estimer le total.'
}
async function submitReview(f){
 if(busy)return;
 const b=review.booking,e=f.elements,fields=Object.fromEntries(new FormData(f));
 const order={...reviewOrder(f),jobLanguage:fields.jobLanguage,handoff:fields.handoff,destination:fields.destination,delivery:fields.delivery,driver:fields.driver,note:fields.note};
 if(e.cid.value==='new'){
  order.client=Object.fromEntries(['kind','language','name','email','phone','street','city','province','postal'].map(k=>[k,fields[k]]))
 }else order.cid=Number(e.cid.value.slice(1));
 if(!b.delegated){
  await save('review.reserve',{...order,counter:fields.counter,realOrder:fields.realOrder,paymentMode:data.mode},r=>showJob(r.id),'Réservation enregistrée');
  return
 }
 busy=true;
 try{
  const {result}=await call('review.reserve',order);
  show('Réservation L-'+result.id+' enregistrée','<p>'+esc(review.company)+' · '+money(result.total)+' avec taxes</p>'+
   '<p>Le personnel de cette entreprise retrouvera la réservation dans la section Réservations.</p>'+
   btn('Retour à l’inventaire complet','review','','package'))
 }finally{busy=false}
}
