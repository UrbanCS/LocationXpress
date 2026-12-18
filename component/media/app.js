'use strict';
const $ = (s,r=document)=>r.querySelector(s), $$=(s,r=document)=>Array.from(r.querySelectorAll(s));
const {root,admin:flag,token:csrf,user,area,company=''}=document.body.dataset, admin=flag==='1',demo=area==='demo',staff=area==='staff';
const catalogURL=id=>root+'index.php?option=com_locationxpress'+(id?'&company='+encodeURIComponent(id):'');
const publicURL=demo?root+'gestion/demo/?catalogue':catalogURL(company);
const returnKey=company?'lx-return-'+company:'lx-return';
const endpoint=!admin?publicURL:demo?root+'gestion/demo/':staff?root+'gestion/':root+'administrator/index.php?option=com_locationxpress';
const media=root+'media/com_locationxpress/', app=$('#app'), modal=$('#dialog');
const values=o=>Object.values(o||{}), esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const fold=v=>String(v).normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();
const icon=(name,size=19)=>`<svg aria-hidden="true" width="${size}" height="${size}"><use href="${media}icons.svg#${name}"/></svg>`;
const money=n=>(n/100).toLocaleString('fr-CA',{style:'currency',currency:'CAD'});
const tz='America/Toronto', day=t=>new Date(t*1000).toLocaleDateString('en-CA',{timeZone:tz}), time=t=>new Date(t*1000).toLocaleTimeString('fr-FR',{timeZone:tz,hour:'2-digit',minute:'2-digit'});
const date=(t,clock=false)=>new Date(t*1000).toLocaleDateString('fr-CA',{timeZone:tz,day:'numeric',month:'short'})+(clock?' · '+time(t):'');
const local=t=>day(t)+'T'+time(t);
const btn=(label,op,arg='',ic='',cl='')=>`<button type="button" class="btn ${cl}" data-op="${op}" data-arg="${esc(arg)}">${ic?icon(ic,18):''}${esc(label)}</button>`;
const ib=(label,op,ic,arg='')=>`<button type="button" title="${esc(label)}" aria-label="${esc(label)}" class="ib" data-op="${op}" data-arg="${esc(arg)}">${icon(ic,22)}</button>`;
function pic(p){
 // Contract lines store the product ID and illustration, not the catalogue URL.
 const photo=p.photo||(p.pid&&data?.products?.[p.pid]?.photo);
 if(photo)return `<img class="pic livePic" referrerpolicy="no-referrer" loading="lazy" src="${esc(photo)}" alt="${esc(p.name)}">`;
 return p.pic<6?`<span role="img" aria-label="${esc(p.name)}" class="pic art${p.pic}"></span>`:`<span class="pic generic">${icon('package',34)}</span>`
}
const tag=(label,cl='')=>`<span class="tag ${cl}">${esc(label)}</span>`;
const sum=(list,key)=>list.reduce((n,x)=>n+x[key],0),totalPaid=j=>sum(j.payments,'amount'),balance=j=>j.total-totalPaid(j);
const nav={dashboard:['Tableau de bord','house'],rentals:['Locations','calendar-days'],clients:['Clients','users'],inventory:['Inventaire / Outils','hammer'],bookings:['Réservations','calendar-check'],routes:['Livraisons / cueillettes','truck'],orders:['Commandes et devis','clipboard-list'],service:['Entretien et service','wrench'],billing:['Facturation','file-text'],leads:['Demandes','inbox'],messages:['Communications','messages-square'],reports:['Rapports','chart-no-axes-column'],settings:['Paramètres','settings']};
const logo=`<div class="logo">${icon('calendar-check',47)}<div>LOCATION<br><strong>XPRESS</strong></div></div>`;
const colors=['#2382e5','#ff8a0d','#24c78e','#8764d5','#f84e4e','#acb4bd','#12a5b0'];
let data,page='dashboard',products,archivedProducts,jobs,customers,active,booked,requests,messages,query='',filter='',selection=new Set(),category='',busy=false,timer,returnView=null;
const portal=()=>{const [key,id,token]=location.hash.slice(1).split('/');return !admin&&key==='dossier'?{id,token}:{}};
const link=j=>location.origin+publicURL+'#dossier/'+j.id+'/'+j.token;
const job=id=>data.jobs[id], customer=id=>data.customers[id], client=j=>customer(j.cid);
function toast(text){clearTimeout(timer);$('#toast').textContent=text;$('#toast').classList.add('visible');timer=setTimeout(()=>$('#toast').classList.remove('visible'),4500)}
function error(e){let box=$('.error',modal);if(modal.open&&box){box.textContent=e.message;box.scrollIntoView({block:'nearest'})}else toast(e.message)}
let expiry;
function scheduleLock(){
 if(!staff&&!demo)return;
 clearTimeout(expiry);expiry=setTimeout(()=>location.reload(),(demo?7201:1801)*1000)
}
async function call(action,input={}){
 const response=await fetch(endpoint,{method:'POST',headers:{'Content-Type':'application/json','X-LX-Token':csrf},body:JSON.stringify({version:data?.version,...input,...portal(),action})});
 if((staff||demo)&&response.status===401){location.reload();throw Error('Session expirée.')}
 scheduleLock();
 if(!response.headers.get('content-type')?.includes('application/json'))throw Error('Session expirée. Reconnectez-vous et actualisez la page.');
 const payload=await response.json();if(payload.error)throw Error(payload.error);return payload
}
function apply(d){
 data=d;
 const stock=values(data.products);
 products=stock.filter(p=>!p.archivedAt);
 prepareCatalog();
 archivedProducts=stock.filter(p=>p.archivedAt).sort((a,b)=>b.archivedAt-a.archivedAt);
 if(!admin)for(const id of selection)if(!data.products?.[id])selection.delete(id);
 jobs=values(data.jobs).reverse();customers=values(data.customers).sort(clientCompare);
 active=jobs.filter(j=>j.state==='active');booked=jobs.filter(j=>j.state==='booked').sort((a,b)=>a.start-b.start);
 requests=values(data.requests).reverse();messages=values(data.messages).reverse();
}
async function save(action,input={},next=null,note='Enregistré'){
 if(busy)return;busy=true;document.body.classList.add('busy');
 try{
   const r=await call(action,input);apply(r.data);
   if(r.result.redirect){
     if(action==='checkout'&&!admin)sessionStorage.setItem(returnKey,location.hash);
     location.assign(r.result.redirect);return
   }
   modal.close();render();
   if(next)next(r.result);
   toast(r.result.notice||(!admin&&data.job?.language==='en'&&note==='Enregistré'?'Saved':note))
 }catch(e){error(e)}finally{busy=false;document.body.classList.remove('busy')}
}
function show(title,body,wide=false){
 modal.className=wide?'wide':'';
 modal.innerHTML=`<div class="dialoghead"><h2>${esc(title)}</h2>${ib(catalogText('Fermer','Close'),'close','x')}</div><div class="dialogbody"><div role="alert" class="error"></div>${body}</div>`;
 protectControls(modal);if(!modal.open)modal.showModal();modal.scrollTop=0
}
function screen(k,f=''){page=k;filter=f;query='';category='';document.body.classList.remove('menu');render();window.scrollTo(0,0)}
function render(){
 if(!admin){renderPublic();return}
 if(data.driver){driverScreen();return}
 const newRequests=requests.filter(r=>!r.handled).length;
 app.innerHTML=`<div class="shade" data-op="menu"></div><aside>${logo}<nav>${Object.entries(nav).map(([k,[label,ic]])=>`<button data-op="page" data-arg="${k}" class="${k===page?'here':''}">${icon(ic)}${label}${k==='leads'&&newRequests?'<b>'+newRequests+'</b>':''}</button>`).join('')}</nav>
 <div class="foot"><a href="${publicURL}" target="_blank" rel="noopener">${icon('external-link',17)} Catalogue public</a><small>${esc(data.square)}</small></div></aside>
 <div class="main"><header>${ib('Menu','menu','menu')}<h1>Système de location <span>d’outils</span></h1>
 <label class="search">${icon('search')}<input id="search" placeholder="Rechercher un client, un outil, une location…" aria-label="Recherche globale" value="${esc(query)}"></label>
 <div class="bell">${ib('Alertes','alerts','bell')}<b>${alerts().filter(x=>x[0]).length}</b></div>
 <button class="account" aria-label="Mon espace · ${esc(user||'Administrateur')}" data-op="profile"><i>${icon('user',20)}</i><strong>${esc(user||'Administrateur')}</strong>${icon('chevron-down',15)}</button></header>
 ${demo?'<div class="demobar"><div><b>Démo</b> · Données fictives, paiements et envois simulés</div>'+btn('Quitter','logout','','x')+'</div>':''}
 <main id="content"></main></div>`;
 draw()
}
const section=(title,ic,body,action='',cls='')=>`<section class="card ${cls}"><div class="sectiontitle"><h2>${icon(ic,21)}${esc(title)}</h2>${action}</div>${body}</section>`;
const cells=(rows,fields,cls='')=>rows.length?`<div class="gridtable ${cls}"><div class="tr head">${fields.map(f=>'<div>'+f+'</div>').join('')}</div>${rows.join('')}</div>`:empty();
const row=(op,id,arr)=>`<button class="tr" data-op="${op}" data-arg="${id}">${arr.map(x=>'<div>'+x+'</div>').join('')}</button>`;
const empty=(s='Aucun résultat pour le moment.')=>`<p class="empty">${esc(s)}</p>`;
const clientName=c=>`<span class="person"><i title="${esc(data.types[c.type])}" class="dot ${c.type}"></i>${esc(c.name)}</span>`;
const late=j=>j.state==='active'&&j.end<data.now;
function clientFormats(english){
 const t=(fr,en)=>english?en:fr;
 const cash=n=>english?(n/100).toLocaleString('en-CA',{style:'currency',currency:'CAD'}):money(n);
 const stamp=(at,clock=false)=>english?new Date(at*1000).toLocaleDateString('en-CA',{timeZone:tz,day:'numeric',month:'short',year:'numeric'})+(clock?' · '+time(at):''):date(at,clock);
 const method=v=>english?({Comptant:'Cash',Virement:'Transfer','Terminal externe':'External terminal'}[v]||v):v;
 return {t,cash,stamp,method}
}
const status=j=>late(j)?tag(!admin&&j.language==='en'?'Overdue':'En retard','red'):tag(j.state==='active'?(!admin&&j.language==='en'?'Active':'En cours'):data.labels[j.state],({active:'green',booked:'blue',quote:'yellow',sale:'green'})[j.state]);
const tool=j=>`<span class="tool">${pic(j.lines[0])}<span>${esc(j.lines[0].name)}${j.lines.length>1?' +'+(j.lines.length-1):''}</span></span>`;
function listing(list,mini=false){
 return cells(list.map(j=>row('job',j.id,['L-'+j.id,clientName(client(j)),tool(j),date(j.start,!mini),j.sale?'—':date(j.end,!mini),status(j)])),['Nº','Client','Outil / Équipement','Début','Retour prévu','Statut'],'contract '+(mini?'mini':''))
}
function cats(includeArchivedRentals=false){
 const groups={};
 for(const p of products){const key='c'+p.cat;groups[key]??={name:p.cat,p,free:0,n:0};groups[key].free+=p.free}
 if(includeArchivedRentals)for(const j of active)for(const l of j.lines){
  const name=data.products[l.pid].cat;
  const g=groups['c'+name]??={name,n:0};
  g.n+=l.qty
 }
 return values(groups)
}
function alerts(){return [
 [active.filter(late).length,'retour(s) en retard','triangle-alert','rentals','late'],
 [sum(products,'service'),'outil(s) en entretien','wrench','service',''],
 [active.filter(j=>day(j.end)===day(data.now+86400)).length,'retour(s) prévus demain','calendar-days','rentals','tomorrow'],
 [requests.filter(r=>!r.handled).length,'demande(s) à traiter','inbox','leads',''],
 [active.filter(j=>j.reminders>=2&&!j.response).length,'contrat(s) sans réponse','bell','rentals','silent'],
 [active.filter(j=>j.response==='Ramassage demandé').length,'ramassage(s) demandé(s)','truck','rentals','pickup']
]}
function alertList(all=false){
 const rows=alerts().filter(x=>x[0]).map(([n,text,ic,p,f])=>`<button class="alertrow" data-op="filter" data-arg="${p}/${f}">${icon(ic)}<span><b>${n}</b> ${text.replaceAll('(s)',n>1?'s':'')}</span>${icon('arrow-right',16)}</button>`);
 return rows.length?rows.slice(0,all?rows.length:3).join(''):empty('Aucune alerte.')
}
function ring(){
 const groups=cats(true).filter(g=>g.n).sort((a,b)=>b.n-a.n), total=sum(groups,'n');let at=0;
 const stops=groups.map((g,i)=>{const start=at;at+=g.n*100/total;return colors[i%colors.length]+' '+start+'% '+at+'%'}).join(',');
 return `<div class="split"><div class="ring" style="background:${total?'conic-gradient('+stops+')':'#eee'}"><div><b>${total}</b>outils</div></div><div class="legend">${groups.map((g,i)=>`<div><i class="dot" style="background:${colors[i%colors.length]}"></i>${esc(g.name)}<b>${Math.round(100*g.n/total)} %</b></div>`).join('')}</div></div>`
}
function chart(){
 const dots=Array.from({length:30},(_,i)=>{let t=data.now-(29-i)*86400;return {t,n:jobs.filter(j=>['active','done'].includes(j.state)&&day(j.start)===day(t)).length}});
 const max=2*Math.ceil(Math.max(4,...dots.map(d=>d.n))/2);
 return `<div class="graph"><div class="axis"><span>${max}</span><span>${max/2}</span><span>0</span></div><div class="bars">${dots.map(({t,n},i)=>`<div title="${date(t)} · ${n} départs" style="height:${100*n/max}%">${i%5===0?'<small>'+date(t)+'</small>':''}</div>`).join('')}</div></div>`
}
function dashboard(){
 const stats=[['Locations en cours',active.length,'calendar-days','rentals'],['Réservations à venir',booked.length,'clock','bookings'],['Outils en entretien',sum(products,'service'),'wrench','service'],['Disponibles',sum(products,'free'),'layers','inventory']];
 return `<div class="stats">${stats.map(([l,n,ic,k])=>`<button class="card metric" data-op="page" data-arg="${k}"><i>${icon(ic,32)}</i><span>${l}<b>${n}</b></span></button>`).join('')}</div>
 <div class="pair top">${section('Locations actives','circle-play',listing(active.slice(0,4),true),btn('Voir toutes','page','rentals','arrow-right','text'))}
 ${section('Actions rapides','zap',`<div class="quick">${btn('Nouvelle location','new','active','calendar-plus','primary')+btn('Nouvelle réservation','new','booked','calendar-check')+btn('Ajouter un outil','product','','wrench')+btn('Ajouter un client','customer','','user-plus')+btn('Créer une facture','chooseBill','','file-plus-2')}</div>`)}</div>
 <div class="pair middle">${section('Inventaire – Disponibilité','layers',`<div class="tiles">${cats().slice(0,6).map(g=>`<button data-op="category" data-arg="${esc(g.name)}">${pic(g.p)}<b>${esc(g.name)}</b>${tag(g.free+' dispo'+(g.free>1?'s':''),g.free?'green':'red')}</button>`).join('')}</div>`,btn('Voir l’inventaire','page','inventory','arrow-right','text'))}
 ${section('Répartition des locations','chart-no-axes-column',ring())}</div>
 <div class="pair bottom">${section('Locations (30 derniers jours)','chart-no-axes-column',chart())}${section('Alertes et suivis','bell',alertList(),ib('Toutes les alertes','alerts','chevron-right'))}</div>`
}
const input=(label,name,v='',type='text',attr='')=>`<label>${label}<input type="${type}" name="${name}" value="${esc(v)}" ${attr}></label>`;
const select=(label,name,opts,v,attr='')=>`<label>${label}<select name="${name}" ${attr}>${Object.entries(opts).map(([k,t])=>`<option value="${esc(k)}" ${String(v)===k?'selected':''}>${esc(t)}</option>`).join('')}</select></label>`;
const choices=(a,fn)=>Object.fromEntries(a.map(p=>[p.id,fn(p)]));
const amount=(label,name,v,step='0.01')=>input(label,name,v,'number','min="0" required step="'+step+'"');
const form=(task,body,label='Enregistrer',id='')=>`<form data-task="${task}" data-id="${id}">${body}<div class="actions"><button class="btn primary" type="submit">${icon('check',17)}${esc(label)}</button>${btn(catalogText('Annuler','Cancel'),task==='settings'?'resetSettings':task==='newCustomer'?'resumeOrder':'close')}</div></form>`;
const fields=body=>'<div class="fields">'+body+'</div>';
const toolbar=(title,b='')=>`<div class="toolbar"><h2>${esc(title)}</h2><div class="actions">${b}</div></div>`;
const primary=(l,o,a='',i='plus')=>btn(l,o,a,i,'primary');
const table=(rows,titles)=>cells(rows,titles,'simple');
const matches=(...items)=>fold(items.join(' ')).includes(fold(query));
function inventory(list){
 return table(list.map(p=>{
  const other=p.fr?.name||p.en?.name;
  const title=esc(p.name)+(other&&other!==p.name?'<small>'+esc(other)+'</small>':'');
  return row('product',p.id,[`<span class="tool">${pic(p)}<span>${title}<small>${esc(p.sku)}</small>${p.reviewLine||p.hidden?tag('Hors catalogue','blue'):''}</span></span>`,esc(p.cat),tag(p.free+' / '+p.stock,p.free?'green':'red'),p.service+' en entretien',rentalOffer(p)])
 }),['Équipement','Catégorie','Disponible','Service','Tarif'])
}
function people(list){
 return table(list.map(c=>row('client',c.id,[clientName(c),esc(c.email),esc(c.phone),tag(data.types[c.type],c.type),jobs.filter(j=>j.cid===c.id).length+' dossiers'])),['Client','Courriel','Téléphone','Paiement','Historique'])
}
function invoices(){
 return jobs.flatMap(j=>j.bills.map(b=>({...b,j}))).sort((a,b)=>b.at-a.at)
}
function bills(list){
 return table(list.map(b=>row('bill',b.j.id+':'+b.number,[esc(b.number),clientName(client(b.j)),date(b.at),esc(b.title),money(b.amount)])),['Facture','Client','Émise le','Nature','Montant'])
}
let squareEnv=location.hash.startsWith('#paiements/production')?'production':'sandbox';
const channels={simulation:'Simulation',test:'Destination de test',client:'Clients autorisés · production'};
const modes={counter:'Paiement au comptoir',simulation:'Simulation',production:'Paiements réels',sandbox:'Square Sandbox',paused:'Paiements suspendus'};
const channelLabels={email:'Courriel',sms:'SMS'};
const channelButton=()=>data.canManageChannels?btn('Configurer les avis','channels','','messages-square'):'';
const remindersLabel=()=>data.reminderChannels.length?data.reminderChannels.map(k=>channelLabels[k]).join(' et ')+' · 5 h et 1 h avant le retour':'Simulation';
let channelTarget='',channelState;
function channelName(){
 return channelTarget?peopleAccess.find(p=>p.login===channelTarget)?.name:data.config.company
}
async function loadChannels(target,op='info',params={}){
 if(busy)return;
 busy=true;
 try{
   const response=await call('channels.'+op,{...params,target,revision:channelState?.revision});
   channelTarget=target;channelState=response.result;
   showChannels();
   if(!target&&['save','invoiceProfile','inbox'].includes(op)){apply((await call('read')).data);render()}
 }finally{busy=false}
}
function showChannels(){
 const s=channelState;
 const line=key=>{
   const c=s[key],live=c.mode==='client',sms=key==='sms';
   const buttons=[];
   if(sms&&!live)buttons.push(btn(c.configured?'Modifier Twilio':'Configurer Twilio','twilio','','settings'));
   if(sms&&!live&&c.configured)buttons.push(btn('Retirer Twilio','removeTwilio'));
   if(c.configured)buttons.push(btn(sms?'Tester le SMS':'Tester le courriel','testChannel',key,'send'));
   if(c.confirmable)buttons.push(primary('Confirmer la réception','receivedChannel',key,'check'));
   if(c.confirmed)buttons.push(btn(live?'Gérer les envois':'Activer les envois','editChannel',key,'bell',live?'':'primary'));
   return '<div class="channel"><h3>'+channelLabels[key]+' '+tag(live?'Envois actifs':c.configured?'Inactif':'À configurer',live?'green':'blue')+'</h3>'+
    (c.sender?'<p>Expéditeur · '+esc(c.sender)+'</p>':'<p>Utilisez le numéro et les identifiants Twilio de cette entreprise.</p>')+
    (c.confirmed?'<p>Réception confirmée le '+date(c.confirmed,true)+'</p>':'')+
    (c.reference?'<p>Test '+esc(c.reference)+' transmis le '+date(c.tested,true)+(c.confirmable?' · réception à confirmer':' · délai dépassé')+'</p>':'')+
    '<p>Rappels de retour · '+(c.reminders?'Actifs':'Inactifs')+'</p><div class="actions">'+buttons.join('')+'</div></div>'
 };
 const p=peopleAccess.find(x=>x.login===channelTarget);
 show('Avis · '+channelName(),'<p>Les confirmations, factures et rappels suivent le canal et l’accord inscrits sur la fiche client. Les dossiers de démonstration restent en simulation.</p>'+
   '<div class="fields">'+line('email')+line('sms')+'</div>'+servicePanel(s)+
   '<h3>Rappels automatiques</h3><p>Un rappel 5 h avant le retour, puis un autre 1 h avant si le client n’a pas répondu. Les deux envois sont espacés d’au moins une heure.</p>'+
   '<p class="hint">'+(s.cron?'Dernière vérification du serveur le '+date(s.cron,true):'La première vérification du serveur suivra l’enregistrement des réglages.')+'</p>'+
   '<h3>Ventes par lien individuel</h3><p>'+esc(modes[s.sales])+' · '+(s.sales==='production'?'Créez une vente et copiez le lien privé de son dossier.':'Le responsable doit connecter Square et activer la production dans Paramètres → Paiements.')+'</p>'+
   '<div class="actions">'+(p?(p.square?btn(s.delegated?'Retirer la gestion des avis':'Autoriser la gestion des avis','delegateChannels','','users'):'')+btn('Retour aux accès','accounts'):btn('Fermer','close'))+'</div>',true)
}
function channelForm(title,task,body,submit,key){
 show(title+' · '+channelName(),form('channel.'+task,body,submit,key).replace(btn('Annuler','close'),btn('Retour','channelBack')))
}
function channelDialog(op,key){
 const s=channelState,c=s[key],sms=key==='sms';
 switch(op){
 case 'twilio':
   channelForm('Configurer Twilio','twilio','<p>Utilisez les identifiants du compte de cette entreprise. Une modification désactive la validation précédente.</p>'+
     input('Account SID','sid','','text','required maxlength="34" autocomplete="off"')+
     input('Auth Token','auth','','password','required autocomplete="new-password"')+
     input('Numéro Twilio','from','','tel','required placeholder="+16135550100" autocomplete="off"')+
     '<p class="hint">Les identifiants restent chiffrés sur le serveur. Aucun SMS ne part lors de l’enregistrement.</p>','Enregistrer Twilio','sms');break;
 case 'removeTwilio':
   channelForm('Retirer Twilio','remove','<p>Les identifiants enregistrés et la validation du SMS seront retirés de cet espace.</p>','Retirer les réglages','sms');break;
 case 'testChannel':
   channelForm('Test de réception','test',input(sms?'Numéro de test':'Adresse de test','to','',sms?'tel':'email','required autocomplete="off"')+
     '<p>Un seul message réel sera envoyé à ce destinataire. Il ne contient aucun renseignement client ni lien de dossier.'+(sms?' Des frais Twilio peuvent s’appliquer.':'')+'</p>',sms?'Envoyer le SMS de test':'Envoyer le courriel de test',key);break;
 case 'receivedChannel':
   channelForm('Réception du test','confirm','<label class="check"><input type="checkbox" name="received" required> Je confirme avoir reçu le test '+esc(c.reference)+' par '+(sms?'SMS':'courriel')+'.</label>','Confirmer le test',key);break;
 case 'editChannel':
   channelForm(channelLabels[key]+' automatique','save','<p>Ces réglages s’appliquent aux dossiers réels du comptoir et de Square, avec le consentement du client. Les anciens messages ne seront pas renvoyés.</p>'+
     '<label class="check"><input type="checkbox" name="enabled" '+(c.mode==='client'?'checked':'')+'> Activer les envois transactionnels par '+(sms?'SMS':'courriel')+'</label>'+
     '<label class="check"><input type="checkbox" name="reminders" '+(c.reminders?'checked':'')+'> Inclure les rappels de retour</label>','Enregistrer les envois',key);break;
 case 'delegateChannels':
   channelForm('Gestion des avis','delegate',s.delegated?'<p>Retirer l’accès aux réglages de communication de cette entreprise ? Les envois configurés resteront actifs.</p>':
    '<label class="check"><input type="checkbox" name="enabled" required> Autoriser cette entreprise à configurer ses avis, à ajouter son propre compte Twilio et à envoyer des tests dans son espace.</label>',s.delegated?'Retirer ce droit':'Autoriser cet espace','');break
 }
}
function squarePanel(){
 const cfg=data.payments;
 if(demo)return section('Paiements','wallet',tag('Simulation','blue')+'<p>Les paiements sont simulés dans cette démo. Aucun compte Square n’est connecté.</p>');
 if(!cfg)return section('Paiements','wallet',tag(data.square,'blue')+'<p class="hint">Demandez au responsable du site de vous autoriser à gérer Square dans un espace d’entreprise distinct.</p>');
 const k=squareEnv,x=cfg[k],live=k==='production',enabled=data.mode===k;
 const current=x.connected?(x.location?(enabled?'Actif':'Établissement choisi'):'Compte connecté'):(x.configured?'Prêt à connecter':'À configurer');
 const tab=(env,l)=>btn(l,'sqTab',env,'',k===env?'dark':'');
 const tasks=jobs.filter(j=>j.pending?.env===k);
 return section('Paiements','wallet',`
   <div class="sqtop"><div class="sqbrand"><span class="sqlogo"></span><b>Square</b></div>
   <div class="actions">${tab('sandbox','Sandbox')}${tab('production','Production')}</div></div>
   ${company?'<p><strong>'+esc(data.config.company)+'</strong> · Cette connexion Square concerne uniquement votre entreprise.</p>':''}
   <p class="hint">Mode des nouveaux dossiers · <strong>${esc(data.square)}</strong>. Les contrats existants conservent leur mode de paiement.</p>
   <div class="sqsteps">
    <div><strong>1. Application</strong>${tag(x.configured?'Configurée':'À configurer',x.configured?'green':'yellow')}
    <p>${x.configured?'Les clés sont enregistrées sur le serveur.':'Enregistrez les clés de votre application Square pour cet environnement.'}</p>
    ${!x.connected?btn(x.configured?'Modifier les clés':'Configurer l’application','sqSetup',k,'settings'):btn('Gérer la signature','sqSignature',k,'settings')}</div>
    <div><strong>2. Compte marchand</strong>${tag(x.connected?'Connecté':'Non connecté',x.connected?'green':'')}
    <p>${x.connected?'Marchand · '+esc(x.merchant):'Le commerçant donne son autorisation sur Square.'}</p>
    ${x.configured?btn(x.connected?'Renouveler la connexion':'Connecter mon compte Square','sqConnect',k,'external-link',x.connected?'':'primary'):'<button type="button" class="btn" disabled>Connecter mon compte Square</button>'}</div>
    <div><strong>3. Établissement</strong>${tag(enabled?'Actif':(x.location?'Sélectionné':'À sélectionner'),enabled?'green':'')}
    <p>${x.location?esc(x.locations[x.location]):'Choisir un établissement actif en dollars canadiens.'}</p>
    ${x.connected?btn('Choisir l’établissement','sqChoose',k,'map-pin'):'<button type="button" class="btn" disabled>Choisir l’établissement</button>'}</div>
   </div>
   ${x.warning?'<p class="error">'+esc(x.warning)+'</p>':''}
   <div class="actions">
   ${x.connected?btn('Vérifier la connexion','sqCheck',k,'refresh-cw'):''}
   ${x.connected&&x.location&&!enabled?primary(live?'Activer les paiements réels':'Activer le Sandbox','sqActivate',k,'wallet'):''}
   ${enabled?btn('Suspendre les paiements','sqPause',k):''}
   ${data.mode!=='simulation'?btn('Mode simulation','sqDemo',k):''}
   ${x.connected||x.merchant?btn('Déconnecter','sqDisconnect',k,'x','danger'):''}
   </div>
   <details><summary>Adresses à inscrire dans Square Developer</summary>${squareUrls(x)}
   <div class="actions">${x.configured?btn('Modifier la clé de signature','sqSignature',k):''}</div></details>
   ${x.connected?summary([['Dernière vérification',x.checked?date(x.checked,true):'À effectuer'],['Expiration de l’accès',day(x.expires)],['Notifications Square',x.signed?(x.lastHook?date(x.lastHook,true):'Signature configurée'):'Vérification automatique par le serveur']]):''}
   ${tasks.length?'<h3>Paiements en attente</h3>'+tasks.map(j=>btn('L-'+j.id+' · '+money(j.pending.amount)+(j.pending.review?' · À vérifier':''),'job',j.id)).join(' '):''}
   `,tag(current,enabled?'green':'blue'),'square')
}
function squareUrls(x){
 return '<p class="hint">Utilisez les valeurs de l’environnement sélectionné dans la <a href="https://developer.squareup.com/apps" target="_blank" rel="noopener noreferrer">console Square</a>.</p>'+
 input('OAuth · URL de redirection','oauthURL',x.callback,'text','readonly')+
 input('Webhooks · URL de notification','hookURL',x.webhook,'text','readonly')+
 '<p class="hint">Événements · payment.created, payment.updated et oauth.authorization.revoked. Le serveur vérifie aussi les paiements toutes les cinq minutes.</p>'
}
function squareDialog(op,k){
 const x=data.payments[k],env=k==='production'?'Production':'Sandbox';
 const hidden='<input type="hidden" name="env" value="'+k+'">';
 if(op==='sqSetup'||op==='sqSignature'){
   const first=op==='sqSetup';
   show('Square · '+env,squareUrls(x)+form(first?'square.configure':'square.signature',hidden+
     (first?input('Identifiant de l’application Square','client','','text','required autocomplete="off"')+input('Secret de l’application OAuth','secret','','password','required minlength="12" autocomplete="new-password"'):'')+
     input('Clé de signature des webhooks'+(first?' (facultative)':''),'signature','','password','autocomplete="new-password"'+(first?'':' required'))+
     '<p class="hint">Saisissez les clés de votre application Square. Ne saisissez jamais un mot de passe marchand ou un numéro de carte.</p>','Enregistrer la configuration'));return
 }
 if(op==='sqChoose'){
   if(data.mode===k){toast('Suspendez les paiements avant de changer d’établissement.');return}
   if(!values(x.locations).length){toast('Aucun établissement admissible. Vérifiez la connexion.');return}
   show('Choisir l’établissement',form('square.select',hidden+select('Établissement Square en CAD','location',x.locations,x.location,'required'),'Enregistrer le choix'));return
 }
 if(op==='sqActivate'){
   show('Activation · '+env,form('square.activate',hidden+input('Marchand','merchant',x.merchant,'text','readonly')+'<input type="hidden" name="location" value="'+esc(x.location)+'">'+
    '<p>Établissement · <strong>'+esc(x.locations[x.location])+'</strong></p>'+
    (k==='production'?'<label class="check"><input type="checkbox" name="consent" required> Les nouveaux dossiers permettront des paiements réels en CAD sur ce compte.</label>'+input('Saisir ACTIVER pour confirmer','confirmation','','text','required pattern="ACTIVER" autocomplete="off"'):'<p>Les transactions seront traitées dans le Sandbox de Square. Aucun débit réel.</p>'),'Activer'));return
 }
 const [label,info,a]={
 sqDisconnect:['Déconnecter Square','Cette action révoque l’autorisation du compte pour cette application. Les paiements en cours doivent être traités au préalable.','disconnect'],
 sqDemo:['Revenir à la simulation','Les nouveaux dossiers seront simulés. Les anciens contrats Square ne pourront pas être payés en simulation. Les liens de paiement déjà émis restent valides jusqu’à leur résolution.','demo'],
 sqPause:['Suspendre les paiements','Les liens déjà émis restent valides jusqu’à leur résolution. La création de nouveaux dossiers sera suspendue.','pause']}[op];
 confirmBox(label,info,'sqConfirm',k+':'+a)
}

function draw(){
 if(data.driver){driverScreen();return}
 let html='';const box=$('#content');
 if(page==='inventory'&&filter==='archives'){box.innerHTML=archiveList();protectControls(box);return}
 if(query){
   html=toolbar('Résultats',btn('Effacer','clear','','x'))+
   section('Clients','users',people(customers.filter(c=>matches(c.name,c.email,c.phone))))+
   section('Outils','wrench',inventory(orderedInventory(products.filter(p=>matches(p.name,p.sku,p.cat,p.fr?.name,p.en?.name,p.fr?.cat)),inventoryOrder)),inventorySort())+
   section('Dossiers','calendar-days',listing(jobs.filter(j=>matches('L-'+j.id,client(j).name,...j.lines.map(l=>l.name+' '+l.sku),...j.bills.map(b=>b.number)))));
 }else switch(page){
 case 'dashboard':html=dashboard();break;
 case 'routes':html=routeBoard();break;
 case 'rentals':case 'bookings':case 'orders':{
   let list=page==='rentals'?active:page==='bookings'?booked:jobs.filter(j=>['quote','order','sale'].includes(j.state));
   if(filter==='late')list=list.filter(late);
   if(filter==='silent')list=list.filter(j=>j.reminders>=2&&!j.response);
   if(filter==='pickup')list=list.filter(j=>j.response==='Ramassage demandé');
   if(filter==='tomorrow')list=list.filter(j=>day(j.end)===day(data.now+86400));
   if(filter==='history')list=jobs.filter(j=>['done','cancel'].includes(j.state));
   const type=page==='rentals'?'active':page==='bookings'?'booked':'quote';
   html=toolbar(nav[page][0],(page==='rentals'?btn(filter?'Toutes les locations':'Historique','filter',filter?'rentals':'rentals/history','clock'):page==='orders'?btn('Commande','new','order','clipboard-list')+btn('Vente','new','sale','shopping-cart'):'')+primary('Nouvelle '+({active:'location',booked:'réservation',quote:'soumission'})[type],'new',type))+
    section(list.length+' dossier'+(list.length>1?'s':''),'calendar-days',listing(list));
   if(page==='bookings')html+=section('Livraisons et ramassages','truck',listing([...booked,...active].filter(j=>j.delivery||j.response==='Ramassage demandé')));
   break}
 case 'clients':html=toolbar('Clients',groupBar()+primary('Ajouter un client','customer'))+section('Fiches clients','users',people(customers));break;
 case 'inventory':case 'service':{
   const list=products.filter(p=>(!category||p.cat===category)&&(page!=='service'||p.service)&&(filter!=='internal'||offCatalog(p)));
   html=toolbar(nav[page][0],(staff&&(data.reviewAccess||company&&(data.payments||allowed('rentals')))?btn('Inventaire complet','review','','package'):'')+(area==='joomla'&&data.payments?btn('Catalogue J. Connelly','catalogFile','','package'):'')+btn('Importer','import','','upload')+btn('Exporter','export','stock','download')+primary('Ajouter un outil','product'))+
    section(category||(page==='inventory'?'Équipements':list.length+' produits'),'package',
     (page==='inventory'&&!category?inventoryFilters():'')+inventory(page==='inventory'?orderedInventory(list,inventoryOrder):list),
     page==='inventory'?'<div class="actions">'+(category?btn('Tout voir','page','inventory','x'):'')+inventorySort()+'</div>':'');
   if(page==='service')html+=section('Travaux prévus','wrench',list.map(p=>'<p><strong>'+esc(p.name)+'</strong> · '+esc(p.serviceNote||'À préciser')+'</p>').join('')+btn('Gérer le parc','page','inventory','arrow-right'));
   break}
 case 'billing':{
   const list=invoices().filter(b=>filter==='all'||b.at>=data.now-90*86400);
   html=toolbar('Facturation',btn('Exporter','export','bills','download')+primary('Créer une facture','chooseBill'))+
   financePanel()+section('Soldes à recevoir','wallet',listing(jobs.filter(j=>billed(j)>totalPaid(j))))+
   section(filter==='all'?'Toutes les factures':'Factures des 90 derniers jours','receipt',bills(list),btn(filter?'Voir 90 jours':'Tout voir','filter',filter?'billing':'billing/all','clock'));
   break}
 case 'leads':html=toolbar('Demandes d’information',btn('Catalogue public','public','','external-link'))+
  section('Suivi des demandes','inbox',table(requests.map(r=>row('lead',r.id,[clientName(customer(r.cid)),esc(r.pids.map(id=>data.products[id].name).join(', ')),date(r.at,true),esc(r.source),tag(r.handled?'Traitée':'À traiter',r.handled?'green':'yellow')])),['Client','Produits','Date','Source','État']));break;
 case 'messages':html=toolbar('Communications',channelButton()+btn('Actualiser','refresh','','refresh-cw'))+
  mailHistory()+section('Confirmations, soumissions et rappels','mail','<p class="hint">Courriels · '+channels[data.deliveryModes.email]+' — SMS · '+channels[data.deliveryModes.sms]+'. Les dossiers de démonstration ne génèrent aucun envoi direct au client.</p>'+
  table(messages.map(m=>row('message',m.key,[esc(m.subject),esc(m.to),date(m.at,true),m.channel==='email'?'Courriel':'SMS',tag(m.status,m.status==='Simulé'?'blue':'yellow')])),['Objet','Destinataire prévu','Date','Canal','Statut']));break;
 case 'reports':{
 const invoices30=invoices().filter(b=>b.at>=data.now-30*86400), rec=jobs.flatMap(j=>j.payments).filter(p=>p.at>=data.now-30*86400);
 html=toolbar('Rapports',(!demo&&allowed('audit')?btn('Historique des modifications','audit','','clock'):'')+btn('Exporter les factures','export','bills','download'))+
 '<div class="pair bottom">'+section('Départs sur 30 jours','chart-no-axes-column',chart())+section('Parc en location','layers',ring())+'</div>'+
 section('Activité sur 30 jours','file-text',summary([['Factures émises',invoices30.length],['Montant facturé',money(sum(invoices30,'amount'))],['Paiements bruts',money(sum(rec,'amount'))],['Remboursements confirmés',money(sum(jobs.flatMap(credits).filter(r=>r.at>=data.now-30*86400),'amount'))],['Dépôts détenus',money(jobs.reduce((v,j)=>v+heldAmount(j),0))],['Demandes reçues',requests.filter(r=>r.at>=data.now-30*86400).length]]));break}
 case 'settings':{
 const c=data.config;
 html=toolbar('Paramètres',channelButton()+(area==='joomla'&&data.payments?btn('Adresses Google','placesSettings','','search')+btn('Sauvegardes','maintenance','info','layers'):''))+squarePanel()+staffPanel()+brandPanel()+section('Entreprise et tarification','settings',form('settings',fields(input('Entreprise','company',c.company,'text','required')+input('Adresse','address',c.address)+amount('Taxe (%)','tax',c.tax)+amount('Retard par heure commencée (% du jour)','percent',c.percent))+
 '<p class="hint">Les nouveaux contrats utilisent ces taux. Une demi-journée dure 4 h, une journée 24 h et un mois 28 jours. L’heure locale est celle de Toronto.</p>'))+
 section('Services','messages-square',summary([['Paiement en ligne',data.square],['Courriel',channels[data.deliveryModes.email]],['SMS',channels[data.deliveryModes.sms]],['Rappels de retour',remindersLabel()],['Boutique publique','Désactivée · vente par lien privé']]));
 break}
 }
 box.innerHTML=html;protectControls(box)
}
const billed=j=>sum(j.bills,'amount');
const summary=rows=>'<dl>'+rows.map(([l,v])=>'<div><dt>'+esc(l)+'</dt><dd>'+esc(v)+'</dd></div>').join('')+'</dl>';
function customerForm(id='',resume=false){
 const c=id?customer(id):{};
 show(id?'Modifier le client':'Nouveau client',form(resume?'newCustomer':'customer',kindField(c.kind||(id?'other':''))+contactFields(c,false)+
 fields(select('Type de client','type',data.types,c.type||'cash')+select('Avis de location','channel',{email:'Courriel',sms:'SMS',both:'Courriel et SMS',none:'Aucun'},c.channel))+
 '<label class="check"><input type="checkbox" name="consent" '+(c.consent?'checked':'')+'> Coordonnées vérifiées et accord du client pour les avis de transaction et les rappels</label>'+ '<label class="check"><input type="checkbox" name="mailOptIn" '+(c.mailOptIn?'checked':'')+'> Autorisation distincte pour les envois de groupe par courriel</label>'+input('Note interne','note',c.note),'Enregistrer',id))
 if(c.email){
   const f=$('form',modal);
   f.elements.email.addEventListener('input',()=>{if(f.elements.email.value.trim().toLowerCase()!==c.email.toLowerCase())f.elements.mailOptIn.checked=false})
 }
 bindAddressSearch($('form',modal))
}
function productForm(id=''){
 const p=id?data.products[id]:{stock:1};
 const dollars=(l,f)=>amount(l,f,(p[f]||0)/100);
 if(p.archivedAt)return archivedProduct(id);
 show(id?'Modifier l’équipement':'Ajouter un outil',archiveControls(p)+(p.reviewLine?'<p>'+tag('Hors catalogue','blue')+' Inventaire complet · Ligne '+p.reviewLine+'</p>':'')+form('product',
 '<section class="photoEditor" aria-label="Photos de l’équipement"></section>'+equipmentEditor(p)+'<h3>Inventaire et tarifs</h3>'+fields(
 input('Code','sku',p.sku,'text',p.reviewLine?'readonly':'required')+
 input('Catégorie','cat',p.cat,'text','required list="categories"')+'<datalist id="categories">'+cats().map(g=>'<option>'+esc(g.name)+'</option>').join('')+'</datalist>'+
 select('Illustration','pic',['Mini-pelle','Nacelle','Génératrice','Scie','Plaque','Perforateur','Générique'],p.pic??6)+
 amount('Unités de location','stock',p.stock,1)+amount('En entretien','service',p.service||0,1)+
 dollars('Demi-journée ($)','half')+dollars('Journée ($)','day')+dollars('Semaine ($)','week')+dollars('28 jours ($)','month')+
 (p.reviewLine?'':dollars('Prix de vente ($)','price')+amount('Stock de vente','saleStock',p.saleStock||0,1)))+
 descriptionEditor(p)+input('Travaux à prévoir','serviceNote',p.serviceNote),'Enregistrer',id),true);
 mountPhotoEditor(p);mountEquipmentEditor(p)
}
function showClient(id){
 const c=customer(id);
 show(c.name,`<div class="actions">${tag(data.types[c.type],c.type)}${btn('Modifier','customer',id,'pencil')}${primary('Nouvelle réservation','new','booked:'+id)}</div>`+
 summary([['Type de compte',partyKinds[c.kind||'other']],['Langue de communication',languageNames[c.language||'fr']],['Courriel',c.email],['Téléphone',c.phone],['Adresse',c.address],['Note',c.note],['Solde facturé',money(jobs.filter(j=>j.cid==id).reduce((n,j)=>n+Math.max(0,billed(j)-totalPaid(j)),0))]])+
 '<h3>Historique</h3>'+listing(jobs.filter(j=>j.cid==id))+'<h3>État de compte</h3>'+bills(invoices().filter(b=>b.j.cid==id))+btn('Imprimer','print','','printer'),true)
}
function lead(id){
 const r=data.requests[id],c=customer(r.cid),items=r.pids.map(pid=>data.products[pid]),missing=items.filter(p=>!p.stock&&!p.archivedAt),archived=items.filter(p=>p.archivedAt);
 show('Demande nº '+id,summary([['Client',c.name],['Type de compte',partyKinds[c.kind||'other']],['Langue de communication',languageNames[c.language||'fr']],['Coordonnées',c.email+' '+c.phone],['Adresse du client',r.address||c.address||'À confirmer'],
 ['Remise',r.handoff?handoffText(r):'À confirmer'],['Début souhaité',r.start?local(r.start).replace('T',' '):'À confirmer'],['Durée',r.duration||'À confirmer'],
 ['Retour prévu',r.end?local(r.end).replace('T',' '):'À confirmer'],['Avis à l’équipe',r.notice||'Aucun envoi'],['Produits',r.pids.map(pid=>data.products[pid].name).join(', ')],['Demande',r.body],['Avis de disponibilité',r.ready?'Préparé':r.watch?'Demandé':'Non']])+
 (archived.length?'<p class="flowHint">Équipement archivé · '+esc(archived.map(p=>p.name).join(', '))+'. Restaurez la fiche avant de préparer la soumission.</p>':'')+
 (missing.length?'<p class="hint">Confirmez les unités et les quatre tarifs de chaque article avant de préparer la soumission.</p>'+missing.map(p=>btn(p.name,'product',p.id)).join(''):'')+
 '<div class="actions">'+(missing.length||archived.length?'':primary('Préparer une soumission','new','quote:'+c.id+':'+id))+btn('Voir la fiche','client',c.id)+(!r.handled?btn('Marquer comme traitée','handle',id):'')+'</div>')
}
function lineHTML(sale,pid='',qty=1){
 const options=Object.fromEntries([['','Sélectionner un outil'],...products.filter(p=>sale?p.saleStock:p.stock).map(p=>['p'+p.id,p.name+(p.reviewLine?' · '+p.sku+' · Hors catalogue':'')+' · '+(sale?money(p.price):p.offer?rentalOffer(p):money(p.day)+' / j')])]);
 return `<div class="line">${select('Équipement','pid',options,pid?'p'+pid:'','required')}${input('Qté','qty',qty,'number','min=1 required')}${ib('Retirer','remove','x')}<small class="free"></small></div>`
}
function readOrder(){
 const f=$('form[data-task="create"]',modal), o=Object.fromEntries(new FormData(f));
 o.state=f.dataset.state;o.rid=f.dataset.rid;
 o.lines=$$('.line',f).map(l=>({pid:Number($('select',l).value.slice(1)),qty:Number($('input',l).value)}));return o
}
function newJob(state,cid='',rid='',draft=null){
 const sale=state==='sale', r=data.requests[rid],start=draft?.start||(r?.start?local(r.start):local(state==='active'?Math.floor(Date.now()/1000):data.now+86400)),end=draft?.end||(r?.end?local(r.end):shift(start,24));
 const choice=customerPicker(cid);
 const lines=draft?.lines||r?.pids.map(pid=>({pid,qty:1}))||[{pid:'',qty:1}];
 show(({active:'Nouvelle location',quote:'Nouvelle soumission',booked:'Nouvelle réservation',order:'Commande client',sale:'Vente par lien privé'})[state],
 form('create',`<p>${tag(data.square,data.mode==='production'?'red':'blue')}</p>
 ${data.mode==='production'?'<label class="check"><input type="checkbox" name="realOrder" required> Ce dossier pourra recevoir de vrais paiements Square et envoyer les avis autorisés.</label>':''}
 ${!sale&&data.mode==='simulation'&&values(data.deliveryModes).includes('client')?'<label class="check"><input type="checkbox" name="counter"> Dossier réel au comptoir · envoyer les avis autorisés, sans paiement en ligne</label>':''}
 ${state==='active'?'<p class="flowHint">La location démarre maintenant. Pour un départ futur, choisissez « Nouvelle réservation ».</p>':state==='booked'?'<p class="flowHint">Le matériel sera réservé pour la période choisie. Démarrez la location lors de la remise au client.</p>':''}
 ${choice}${jobLanguageField(draft?.jobLanguage)}
 ${sale?'<p class="hint">La vente retire les articles du stock de vente. '+(data.mode==='production'?'Le client pourra payer avec son lien privé.':'Ce lien est réservé aux essais. Pour encaisser, activez Square en production avant de créer la vente.')+'</p>':fields(input('Début','start',start,'datetime-local','required')+input('Retour prévu','end',end,'datetime-local','required'))+
 '<div class="actions presets">'+[[4,'½ journée'],[24,'1 jour'],[168,'7 jours'],[240,'10 jours'],[672,'28 jours']].map(([n,t])=>btn(t,'length',n)).join('')+'</div>'}
 <div id="lines">${lines.map(l=>lineHTML(sale,l.pid,l.qty)).join('')}</div>
 ${btn('Ajouter un équipement','addLine','','plus','text')}<div id="orderExtras"></div><div id="estimate"></div>
 ${handoffFields(draft||r)}
 ${input('Note interne','note',draft?.note||r?.body,'text','maxlength=500')}`,state==='active'?'Démarrer la location':'Enregistrer'),true);
 const f=$('form',modal);f.dataset.state=state;f.dataset.rid=rid;updateHandoff(f);estimate()
}
function shift(start,h){
 const t=new Date(start+'Z');if(!Number.isFinite(t.valueOf()))return '';
 return new Date(+t+h*3600000).toISOString().slice(0,16)
}
let counter=0;
function rentalPrice(p,days,half){
 return Math.floor(days/28)*p.month+Math.min(p.month,Math.floor(days%28/7)*p.week+Math.min(p.week,days%7*p.day+half*p.half))
}
async function estimate(){
 const n=++counter, o=readOrder(),sale=o.state==='sale';orderExtras($('form[data-task="create"]',modal));
 const span=(Date.parse(o.end+'Z')-Date.parse(o.start+'Z'))/3600000;
 const form=$('form[data-task="create"]',modal),chosen=o.lines.map(l=>data.products[l.pid]).filter(Boolean);
 const presets=$$('.presets button',form);
 for(const b of presets){
   const h=Number(b.dataset.arg);
   b.hidden=(h===240&&!chosen.some(p=>p.term==='ten'))||chosen.some(p=>priceForPeriod(p,h)==null)
 }
 let net=0,missing=null;
 for(const l of o.lines){
   const p=data.products[l.pid];if(!p)continue;
   const price=sale?p.price:priceForPeriod(p,span);
   if(price==null){missing=p;break}
   net+=l.qty*price
 }
 const alert=!sale&&!(span>0)?'Vérifiez la période.':missing?'Durée sans tarif pour '+missing.name+'. '+periodHint(missing):'';
 if(!sale)form.elements.end.setCustomValidity(alert);
 $('#estimate').textContent=alert||'Total estimé avec taxes · '+money(net+Math.round(net*data.config.tax/100));
 try{
   const stock=sale?null:(await call('availability',{start:o.start,end:o.end})).stock;
   if(counter!==n||!$('#lines'))return;
   $$('.line',modal).forEach((l,i)=>{
      const {pid,qty}=o.lines[i], p=data.products[pid],count=sale?p?.saleStock:stock[pid];
      const msg=$('.free',l);
      msg.textContent=p?count+(count===1?' disponible':' disponibles')+(sale?' à la vente':' pour cette période'+(p.source?' · '+periodHint(p):'')):'';
      msg.classList.toggle('danger',count<qty)
   })
 }catch(e){if(counter===n&&$('#estimate'))$('#estimate').textContent=e.message}
}
const stateActions={quote:{order:'Transformer en commande',booked:'Réserver'},order:{booked:'Réserver',active:'Démarrer'},booked:{active:'Démarrer la location'}};
function documentBody(j){
 const c=data.config,{t,cash,stamp,method}=clientFormats(!admin&&j.language==='en');
 return `<div class="paper"><div class="paperhead"><div>${brandLogo(c)}<h2>${esc(c.company)}</h2><small>${esc(c.address)}</small></div><div>${status(j)}<small>L-${j.id}</small></div></div>
 ${admin?'<h3>'+esc(client(j).name)+'</h3><p>'+esc(client(j).address)+'</p>':''}
 ${j.sale?'':summary([[t('Début','Start'),local(j.start).replace('T',' ')],[t('Retour prévu','Due back'),local(j.end).replace('T',' ')],...(j.returned?[[t('Retour réel','Returned'),local(j.returned).replace('T',' ')]]:[])])}
 <h3>${t('Équipements','Equipment')}</h3>
 ${j.lines.map(l=>`<div class="orderline">${pic(l)}<span>${l.qty} × ${esc(l.name)}<small>${esc(l.sku)}</small></span><b>${cash(l.amount)}</b></div>`).join('')}
 ${summary([...j.extensions.map(e=>[t('Prolongation · ','Extension · ')+(e.kind==='day'?t('1 journée','1 day'):t('½ journée','Half day')),cash(e.net)]),...(j.late?[[t('Retard · ','Late fee · ')+j.hours+t(' h à ',' h at ')+j.percent+t(' %','%'),cash(j.late)]]:[]),[t('Sous-total','Subtotal'),cash(j.net)],['Taxes ('+j.tax+t(' %)','%)'),cash(j.total-j.net)],[t('Total du contrat','Contract total'),cash(j.total)]])}
 <h3>${t('Paiements','Payments')}</h3>${j.payments.length?summary(j.payments.map(p=>[stamp(p.at,true)+' · '+method(p.method)+' · '+p.ref,cash(p.amount)])):empty(t('Aucun paiement enregistré.','No payments recorded.'))}
 ${summary([[t('Solde du contrat','Contract balance'),cash(balance(j))]])}${financeRows(j)}
 ${j.bills.length?'<h3>'+t('Factures','Invoices')+'</h3>'+j.bills.map(b=>`<button class="bill" data-op="bill" data-arg="${j.id}:${b.number}">${esc(b.number)} · ${stamp(b.at)} · ${esc(b.title)}<b>${cash(b.amount)}</b></button>`).join(''):''}
 </div>`
}
function showJob(id){
 const j=job(id),st=j.state, canPay=['booked','active','done','sale'].includes(st),enabled=st!=='cancel';
 const blocked=['quote','order'].includes(st)&&j.lines.some(l=>data.products[l.pid]?.archivedAt);
 let actions=blocked?'<p class="flowHint">Restaurez les équipements archivés pour confirmer ce dossier.</p>':Object.entries(stateActions[st]||{}).map(([k,v])=>primary(v,'move',id+':'+k)).join('');
 if(st==='active')actions+=primary('Enregistrer le retour','return',id,'package-check');
 if(canPay&&j.total>billed(j))actions+=btn('Facturer','invoice',id,'receipt');
 if(canPay&&balance(j)>0)actions+=btn('Saisir un paiement','payment',id,'banknote');
 const canSend=client(j).consent&&Object.keys(channelLabels).some(k=>[k,'both'].includes(client(j).channel)&&data.deliveryModes[k]==='client');
 if(enabled)actions+=btn(st==='quote'?'Envoyer la soumission':j.payable&&canSend?'Envoyer le lien de paiement':'Préparer l’avis','send',id,'send')+btn('Vue client','portal',id,'eye')+
   (j.payable?primary('Copier le lien de paiement','copy',id,'external-link'):btn(j.sale&&['simulation','sandbox'].includes(j.gateway?.env)?'Copier le lien de test':'Copier le lien','copy',id,'external-link'));
 actions+=financeButtons(j)+btn('Imprimer','print','','printer');
 if(['active','booked','order'].includes(st))actions+=btn('Livraison ou ramassage','dispatch',id,'truck');
 if(['quote','order','booked','sale'].includes(st)&&!paidAny(j))actions+=btn('Annuler le dossier','cancel',id,'x','danger');
 if(enabled)actions+=btn('Renouveler le lien','rotate',id,'rotate-ccw');
 if(j.pending)actions=btn('Vérifier le paiement','verifyAdmin',id,'refresh-cw')+btn('Annuler le lien en attente','cancelPay',id,'x')+btn('Vue client','portal',id,'eye');
 show(data.labels[st]+' · L-'+id,`<p>${tag(modes[j.gateway?.env||'simulation'],j.gateway?.env==='production'?'red':'blue')}</p><div class="actions">${actions}</div><p class="hint">${esc([data.types[client(j).type],languageNames[j.language||client(j).language||'fr'],j.note,handoffText(j),j.driver,j.response,j.pending?'Paiement à vérifier dans la vue client':''].filter(Boolean).join(' · '))}</p>`+proofButtons(j)+documentBody(j))
}
function paidAny(j){return billed(j)||totalPaid(j)||heldAmount(j)}
function confirmBox(title,body,op,id,label='Confirmer'){
 show(title,'<p>'+esc(body)+'</p><div class="actions">'+primary(label,op,id,'check')+btn(!admin&&(data.job?.language==='en'||statement?.language==='en')?'Close':'Fermer','close')+'</div>')
}
function renderPublic(){
 const j=data.job,{t,cash}=clientFormats((j?.language||catalogLocale)==='en');
 document.documentElement.lang=t('fr-CA','en-CA');
 if(bilingual)document.title=t('Catalogue d’équipement','Equipment catalogue')+' · LocationXpress';
 app.innerHTML=`<div class="public"><div class="publichead"><div><a href="${demo?endpoint.split('?')[0]:root}" aria-label="${t('Retour au site','Back to site')}">${logo}</a><span>${esc(data.config.company)} · ${data.mode==='counter'?t('Location au comptoir','In-store rental'):data.mode==='production'?t('Location et vente','Rentals and sales'):t('Démonstration','Demo')}</span>${!demo&&!j?btn(t('Mon compte','My account'),'myAccount','','user'):''}${j?btn(t('Imprimer','Print'),'print','','printer'):btn(t('Ma demande (','My request (')+selection.size+')','inquiry','','clipboard-list','primary')}</div></div><main id="catalog"></main></div>`;
 const box=$('#catalog');
 if(j){
   const buttons=j.pending?`<a class="btn primary" href="${esc(j.pending.url)}">${t('Reprendre le paiement','Resume payment')}</a>${btn(t('Vérifier le paiement Square','Check Square payment'),'verify',j.id,'refresh-cw')}`:values(data.options).map(o=>btn(({day:t('Prolonger de 1 jour','Extend by 1 day'),half:t('Prolonger de 4 h','Extend by 4 hours'),balance:t('Payer le solde','Pay balance')})[o.kind]+' · '+cash(o.amount),'checkout',o.kind,'wallet',o.kind==='balance'?'primary':'')).join('');
   box.className='portal';box.innerHTML=section(data.labels[j.state]+' · L-'+j.id,'file-text',
    (j.state==='active'?'<div class="actions">'+btn(t('Confirmer le retour','Confirm return'),'confirm',j.id,'calendar-check')+btn(t('Demander un ramassage','Request pickup'),'pickup',j.id,'truck')+'</div><p>'+esc(j.response==='Ramassage demandé'?t(j.response,'Pickup requested'):j.response==='Retour confirmé'?t(j.response,'Return confirmed'):j.response)+'</p>':'')+
    '<div class="actions">'+buttons+'</div><p class="hint">'+(data.mode==='counter'?t('Paiement au comptoir. Contactez l’équipe pour prolonger la location.','Pay at the counter. Contact our team to extend your rental.'):data.disabled?t('Paiement indisponible. Communiquez avec le comptoir.','Payment unavailable. Please contact our team.'):data.mode==='production'?t('Paiement réel en CAD sur la page sécurisée de Square.','Real payment in CAD on Square’s secure checkout page.'):t(esc(data.square)+' · Aucun débit réel.','Test mode · No real charge.'))+'</p>'+documentBody(j));
   return
 }
 box.innerHTML=`<div class="intro catalogIntro"><div><h1>${t('Équipement de location','Rental equipment')}</h1><p>${t('Choisissez vos outils et envoyez votre demande d’information.','Select equipment to request more information.')}</p></div><div class="catalogTools">${catalogLanguageControl()}<label class="search">${icon('search')}<input id="catalogSearch" aria-label="${t('Rechercher','Search')}" placeholder="${t('Rechercher un outil','Search equipment')}" value="${esc(query)}"></label></div></div>
 <div class="actions cats notranslate" translate="no">${['',...new Set(products.map(p=>catalogProduct(p).cat))].map(k=>btn(k||t('Tout','All'),'cat',k,'',category===k?'dark':'')).join('')}</div><div class="cataloggrid notranslate" translate="no"></div><p class="hint">${data.mode==='production'?'':t('Les tarifs sont indicatifs. ','Rates are indicative. ')}${t('Aucune réservation en ligne.','Online booking is not available.')}</p>`;cards()
}
function cards(){catalogCards()}
function inquiry(){
 const t=catalogText;
 if(!selection.size){toast(t('Sélectionnez au moins un équipement.','Select at least one item.'));return}
 show(t('Demande d’information','Request information'),form('inquiry','<p class="notranslate" translate="no">'+[...selection].map(id=>esc(catalogProduct(data.products[id]).name)).join(' · ')+'</p><p class="hint">'+(demo?'Démo · Utilisez des coordonnées fictives. ':'')+t('Aucune réservation ne sera créée.','This request does not reserve equipment.')+'</p>'+
  kindField('',false)+contactFields({language:catalogLocale},true)+scheduleInquiry()+
 '<label>'+t('Votre demande','Your request')+'<textarea name="body" required maxlength="600"></textarea></label><label class="check"><input type="checkbox" name="watch"> '+t('M’aviser de la disponibilité','Notify me when available')+'</label><label class="check"><input type="checkbox" required name="consent"> '+t('J’accepte la création de ma fiche pour le suivi de cette demande.','I agree to a customer record being created to follow up on this request.')+'</label><input hidden name="website" autocomplete="off">',t('Envoyer la demande','Submit request')),true);
 bindAddressSearch($('form',modal));updateHandoff($('form',modal))
}
function csv(type){
 const columns=['Code','Nom','Catégorie','Quantité','Demi-journée','Jour','Semaine','28 jours','Prix vente','Stock vente','Détails'];
 let rows=type==='finance'?financeExport():type==='bills'?[['Facture','Contrat','Client','Date','Montant CAD'],...invoices().map(b=>[b.number,b.j.id,client(b.j).name,day(b.at),b.amount/100])]:
 [columns,...(type==='stock'?products.filter(p=>!p.reviewLine&&!p.source).map(p=>[p.sku,p.name,p.cat,p.stock,p.half/100,p.day/100,p.week/100,p.month/100,p.price/100,p.saleStock,p.details]):[['OUT-01','Outil exemple','Outillage',3,45,60,240,720,0,0,'']])];
 const text=rows.map(r=>r.map(x=>'"'+String(x).replace(/^(\s*[=+@-])/,"'$1").replaceAll('"','""')+'"').join(';')).join('\r\n');
 const a=document.createElement('a');a.href=URL.createObjectURL(new Blob(['\ufeff'+text],{type:'text/csv;charset=utf-8'}));a.download='LocationXpress-'+type+'.csv';a.click();setTimeout(()=>URL.revokeObjectURL(a.href),10000)
}
function profile(){
 let options=btn('Paramètres','page','settings','settings')+btn('Actualiser les données','refresh','','refresh-cw');
 if(staff)options+=btn('Changer mon mot de passe','pw')+btn('Se déconnecter','logout','','','dark');
 else if(demo)options+=btn('Réinitialiser la démo','resetDemo','','refresh-cw')+btn('Quitter la démo','logout');
 else options+='<a class="btn" href="'+root+'administrator/index.php">Retour à Joomla</a>';
 show('Mon espace','<p>'+esc(user)+'</p><div class="actions">'+options+'</div>')
}
function postPortal(task){
 const form=document.createElement('form');form.method='post';form.action=endpoint;
 for(const [name,value] of Object.entries({portalAction:task,csrf})){
    const input=document.createElement('input');input.type='hidden';input.name=name;input.value=value;form.append(input)
 }
 document.body.append(form);form.submit()
}
function staffPanel(){
 if(!data.payments)return '';
 if(staff)return section('Mon équipe','users','<p>Ajoutez des employés à votre entreprise et choisissez leurs droits.</p>'+primary('Gérer mon équipe','accounts','','users'));
 if(area!=='joomla')return '';
 return section('Accès du personnel','users','<p>Chaque membre de l’équipe utilise son propre identifiant sur <a class="loginlink" href="'+root+'gestion/" target="_blank" rel="noopener">/gestion/</a>.</p>'+
 '<div class="actions">'+primary('Gérer les accès','accounts','','users')+btn('Code de la démo','demoGate')+'<a class="btn" target="_blank" rel="noopener" href="'+root+'gestion/demo/">Ouvrir la démo</a></div>')
}
const demoExpiry=t=>new Date(t*1000).toLocaleString('fr-CA',{dateStyle:'long',timeStyle:'short',timeZone:tz})+' (Toronto)';
async function demoGate(op='info',args={}){
 if(busy)return;
 busy=true;
 try{
   const {result:r}=await call('demoAccess.'+op,args);
   if(r.code){
     show('Code de la démo créé','<p>Copiez ce code maintenant. Il ne sera affiché qu’une fois. Partagez-le en privé avec vos invités.</p>'+
       input('Code d’accès à la démo','demoCode',r.code,'text','readonly autocomplete="off" spellcheck="false"')+
       summary([['Lien',location.origin+root+'gestion/demo/'],['Expiration',demoExpiry(r.until)]])+
       '<div class="actions">'+primary('Terminé','close','','check')+'</div>');
     modal.addEventListener('close',()=>{if(!modal.open&&$('input[name="demoCode"]',modal))modal.replaceChildren()},{once:true});
     return
   }
   const status=r.active?'Code valide jusqu’au '+demoExpiry(r.until)+'.':'La démo est verrouillée. Aucun code actif.';
   show('Code de la démo','<p>'+esc(status)+'</p><p>Le code ouvre la démo et son catalogue de test sans compte. Chaque visiteur travaille dans une session distincte.</p>'+
     form('demoIssue',select('Durée du code','days',{1:'24 heures',7:'7 jours',30:'30 jours'},7)+
       (r.active?'<p class="hint">Le nouveau code remplacera le précédent et fermera les sessions de démo à leur prochaine requête.</p>':''),
       r.active?'Remplacer le code':'Créer le code',r.revision)+
       (r.active?btn('Révoquer le code','demoRevoke',r.revision,'','danger'):''))
 }finally{busy=false}
}
let peopleAccess=[];
async function accounts(result){
 const roster=result||(await call(teamEndpoint()+'list')).result;
 peopleAccess=roster.people;
 let list=peopleAccess.map(p=>{
   const waiting=p.until*1000>Date.now();
   const owner=peopleAccess.find(x=>x.company===p.company&&!x.employee);
   const scope=p.employee?'<small>'+esc(p.company?owner?.name||data.config.company:'Site principal')+' · '+esc(p.driver?'Livreur · tournée du jour':p.rights.map(k=>rightsLabels[k]).join(', ')||'Consultation')+'</small>':p.company?'<small>Espace distinct · '+(p.square?'Gestion Square autorisée':'Gestion Square retirée')+' · <a class="loginlink" href="'+catalogURL(p.company)+'" target="_blank" rel="noopener">Catalogue</a></small>':'<small>Espace partagé · Sans gestion Square</small>';
   const reviewer=!staff&&p.active&&!p.company&&!p.employee;
   const assigned=reviewer&&p.reviewCompany&&peopleAccess.find(x=>!x.employee&&x.company===p.reviewCompany);
   const reviewButton=reviewer&&peopleAccess.some(x=>x.company&&!x.employee)?
     btn(assigned?'Retirer le relevé':'Partager un relevé','reviewRight',p.login,'package'):'';
   const renewButton=!staff&&waiting&&!p.active?btn('Renouveler pour 24 h','renewInvite',p.login):'';
   const permission=p.employee?btn('Modifier les droits','employee',p.login,'settings'):p.square?btn('Retirer l’accès Square','squareRight',p.login,'wallet'):
      p.active||waiting?btn(p.company?'Autoriser Square':'Isoler et autoriser Square','squareRight',p.login,'wallet'):'';
   return '<div class="accessrow"><div><b>'+esc(p.name)+'</b> · '+esc(p.login)+' '+tag(p.active?'Actif':waiting?'À activer':'Inactif',p.active?'green':waiting?'yellow':'')+
     scope+(assigned?'<small>Inventaire complet · '+esc(assigned.name)+' · Consultation et validation'+(p.reviewBooking?' · Réservations autorisées':'')+'</small>':'')+(waiting?'<small>Code valide jusqu’au '+date(p.until,true)+'</small>':'')+'</div><div class="actions">'+(p.company&&!p.employee?btn('Inventaire complet','review',p.login,'package')+btn('Gérer les avis','channels',p.login,'messages-square'):'')+reviewButton+(assigned?btn(p.reviewBooking?'Retirer les réservations':'Autoriser les réservations','bookingRight',p.login,'calendar-check'):'')+permission+renewButton+btn('Nouveau code','reinvite',p.login)+
     (p.active||waiting?btn('Désactiver','disable',p.login,'','danger'):'')+'</div></div>'
 }).join('');
 show(staff?'Mon équipe':'Accès du personnel','<div class="actions">'+primary('Inviter un employé','employee','','user')+(staff?'':btn('Créer un accès','invite','','users')+btn('Code de la démo','demoGate'))+'</div><p class="hint">'+
   (staff?'Ces invitations donnent accès aux dossiers de votre entreprise uniquement.':'Pour un employé, choisissez son entreprise et ses droits. Pour un nouveau responsable, créez un accès puis isolez son entreprise avant de transmettre le code.')+'</p>'+
   (list||empty('Aucun employé invité.'))+accessHistory(roster.history),true)
}
function invite(login){
 const p=peopleAccess.find(x=>x.login===login);
 const details=p?'<p>'+esc(p.name)+' · '+esc(p.login)+'</p><p>Le nouveau code remplace le précédent. Le mot de passe actuel reste valide jusqu’à l’activation.</p>':
    input('Nom affiché','name','','text','required maxlength="60" autocomplete="off"')+
    input('Identifiant','login','','text','required minlength="3" maxlength="40" autocomplete="off" autocapitalize="none"')+
    '<p class="hint">Commencez par une lettre. Lettres sans accent, chiffres, points, tirets et traits de soulignement acceptés.</p>';
 show(p?'Nouveau code':'Créer un accès',form('invite',details+
   '<label class="check"><input type="checkbox" name="here"> C’est mon accès. Choisir mon mot de passe sur cet appareil.</label>'+
   '<p class="hint">Activation unique sous 24 h. Aucun courriel ni SMS ne sera envoyé.</p>','Préparer l’accès',login))
}
async function prepareAccess(obj,login){
 const existing=peopleAccess.find(p=>p.login===login);
 const r=await call(teamEndpoint()+'invite',{...obj,...(existing?{login,revision:existing.revision}:{})});
 if(obj.here){location.assign(root+'gestion/');return}
 const {code}=r.result;
 show('Accès préparé','<p>Remettez ce code en privé à la personne autorisée. Il est affiché une seule fois et expire dans 24 h.</p>'+
   summary([['Adresse',location.origin+root+'gestion/?activation'],['Identifiant',r.result.login]])+input('Code d’activation','code',code,'text','readonly autocomplete="off"')+btn('Terminé','accounts'))
}
async function handle(op,arg,el){
 const [id,key,rid]=arg.split(':'), reopen=()=>showJob(id);
 switch(op){
 case 'groups':groupDialog();break;
 case 'editGroup':editGroup(id);break;
 case 'kindList':show(partyKinds[id],btn('Groupes','groups')+people(customers.filter(c=>(c.kind||'other')===id)),true);break;
 case 'recipients':recipients(id);break;
 case 'copyEmails':await navigator.clipboard.writeText($('textarea',modal).value);toast('Adresses copiées');break;
 case 'pickGroup':for(const el of $$('.pickList label:not([hidden]) input',modal))el.checked=id==='yes';break;
 case 'registrations':registrations();break;
 case 'approveClient':approveClient(id);break;
 case 'denyClient':confirmBox('Désactiver ce compte','L’accès aux factures sera retiré. Les documents et la fiche client seront conservés.','disableClient',id);break;
 case 'disableClient':await save('account.disable',{id},registrations);break;
 case 'myAccount':await clientStatement();break;
 case 'clientGate':clientGate(id);break;
 case 'clientLogout':await call('account.logout');statement=null;modal.close();toast(catalogText('Déconnexion réussie','Signed out'));break;
 case 'clientInvoice':await openInvoice(statementItem(id),key,true);break;
 case 'payInvoice':confirmInvoice(id);break;
 case 'checkInvoice':case 'doPayInvoice':await payInvoice(id,op==='checkInvoice');break;
 case 'routeToday':routeFilters.date=day(data.now);draw();break;
 case 'assignRoute':assignRoute(job(id));break;
 case 'proofs':proofDialog(id,key);break;
 case 'proofView':await showProof(id,key,rid);break;
 case 'productInfo':productInfo(id);break;
 case 'extraPick':selection.has(+id)?selection.delete(+id):selection.add(+id);renderPublic();productInfo(key);break;
 case 'addExtra':$('#lines').insertAdjacentHTML('beforeend',lineHTML(readOrder().state==='sale',id));estimate();break;
 case 'compose':composeMail(id);break;
 case 'mailLog':mailLog(id);break;
 case 'reviseMail':composeMail('',el.closest('form').draft);break;
 case 'catalogFile':await catalogFile();break;
 case 'publishCatalog':await publishCatalog();break;
 case 'reviewRight':reviewRight(arg);break;
 case 'bookingRight':bookingRight(arg);break;
 case 'reviewBook':bookReview(arg);break;
 case 'reviewSelect':reviewSelect(arg);break;
 case 'reviewDuration':reviewDuration(arg);break;
 case 'review':await openReview(arg);break;
 case 'reviewImport':await reviewCall('import',{file:review.file,sourceHash:review.preview.sourceHash});break;
 case 'reviewLine':reviewLine(arg);break;
 case 'reviewList':reviewList();break;
 case 'reviewPage':review.page=Number(arg);reviewResults();$('#reviewResults').scrollIntoView({block:'start'});break;
 case 'inboxSettings':case 'inboxTest':case 'invoiceProfile':serviceDialog(op);break;
 case 'channels':await loadChannels(arg);break;
 case 'channelBack':showChannels();break;
 case 'testChannel':case 'editChannel':case 'twilio':case 'removeTwilio':case 'receivedChannel':case 'delegateChannels':channelDialog(op,arg);break;
 case 'menu':document.body.classList.toggle(innerWidth<=1000?'menu':'folded');break;
 case 'profile':profile();break;
 case 'logout':postPortal('logout');break;
 case 'resetDemo':confirmBox('Réinitialiser la démo','Les changements effectués dans la démo sur ce navigateur seront effacés.','doResetDemo','','Réinitialiser');break;
 case 'doResetDemo':postPortal('reset');break;
 case 'pw':show('Changer mon mot de passe',form('password',input('Mot de passe actuel','current','','password','required autocomplete="current-password"')+input('Nouveau mot de passe','password','','password','required minlength="12" maxlength="72" autocomplete="new-password"')+input('Confirmer le nouveau mot de passe','repeat','','password','required minlength="12" maxlength="72" autocomplete="new-password"')+'<p class="hint">Au moins 12 caractères, jusqu’à 72 octets. Les autres sessions seront fermées.</p>'));break;
 case 'accounts':await accounts();break;
 case 'placesSettings':await placesSettings();break;
 case 'placesTarget':await placesSettings(arg);break;
 case 'placesClear':confirmBox('Retirer la clé Google','Les suggestions seront désactivées dans cet espace. La recherche externe dans Google Maps et la saisie manuelle resteront disponibles.','placesRemove',arg,'Retirer la clé');break;
 case 'placesRemove':await placesSettings(id,'clear',{revision:key});break;
 case 'demoGate':await demoGate();break;
 case 'demoRevoke':confirmBox('Révoquer le code','Les sessions seront bloquées à leur prochaine requête. La démo restera verrouillée jusqu’à la création d’un nouveau code.','confirmDemoRevoke',arg,'Révoquer');break;
 case 'confirmDemoRevoke':await demoGate('revoke',{revision:arg});break;
 case 'maintenance':await maintenance(arg);break;
 case 'migrate':show('Activer MySQL',form('migrate','<p>Une copie privée de tous les espaces sera créée, restaurée et comparée avant la migration. Les anciens fichiers resteront intacts.</p>'+input('Saisir MYSQL','confirm','','text','required pattern="MYSQL" autocomplete="off"'),'Vérifier et migrer'));break;
 case 'audit':auditDialog();break;
 case 'employee':employeeDialog(arg);break;
 case 'logo':show('Logo de l’entreprise',form('branding',input('Fichier PNG ou JPEG','image','','file','accept="image/png,image/jpeg" required'),'Utiliser ce logo'));break;
 case 'dropLogo':confirmBox('Retirer le logo','Les prochains documents et courriels utiliseront uniquement le nom de l’entreprise.','confirmDropLogo','');break;
 case 'confirmDropLogo':await save('branding',{remove:true});break;
 case 'deposit':case 'chooseRefund':case 'refund':case 'refundCheck':financeDialog(op,job(id),key);break;
 case 'invite':case 'reinvite':invite(arg);break;
 case 'renewInvite':{
   const p=peopleAccess.find(x=>x.login===arg);
   confirmBox('Renouveler l’invitation · '+p.name,'Le code actuel de '+p.login+' restera valide pendant 24 heures à compter de la confirmation. Aucun message ne sera envoyé.','confirmRenewInvite',arg,'Renouveler pour 24 h');break}
 case 'confirmRenewInvite':{
   const p=peopleAccess.find(x=>x.login===arg);
   const result=(await call('access.renewInvite',{login:arg,revision:p.revision})).result;
   await accounts(result);
   toast('Même code valide jusqu’au '+date(result.people.find(x=>x.login===arg).until,true));break}
 case 'squareRight':{
   const p=peopleAccess.find(x=>x.login===arg);
   const message=p.square?'La personne conservera ses dossiers séparés. Les connexions Square et les paiements déjà configurés resteront en place.':
     p.company?'Cette personne pourra gérer la connexion Square de son entreprise.':
     'Un espace indépendant sera créé avec des exemples fictifs. Ce compte quittera les dossiers partagés et pourra configurer son propre Square. Aucun dossier existant ne sera transféré.';
   confirmBox((p.square?'Retirer Square · ':'Autoriser Square · ')+p.name,message+' Le code d’activation reste valable et toute session ouverte devra se reconnecter.',p.square?'revokeSquare':'grantSquare',arg,p.square?'Retirer le droit':'Autoriser Square');break}
 case 'grantSquare':case 'revokeSquare':{
   const p=peopleAccess.find(x=>x.login===arg);
   await accounts((await call('access.'+op,{login:arg,revision:p.revision})).result);break}
 case 'disable':confirmBox('Désactiver cet accès','Les sessions et le code de '+arg+' seront invalidés.','doDisable',arg,'Désactiver');break;
 case 'doDisable':{
   const p=peopleAccess.find(x=>x.login===arg);
   await accounts((await call(teamEndpoint()+'disable',{login:arg,revision:p.revision})).result);break}
 case 'page':case 'clear':modal.close();screen(op==='page'?arg:page);break;
 case 'refresh':await save('read',{},null,'Données actualisées');break;
 case 'filter':modal.close();screen(...arg.split('/'));break;
 case 'category':screen('inventory');category=arg;draw();break;
 case 'alerts':show('Alertes et suivis',alertList(true));break;
 case 'resetSettings':draw();break;
 case 'resumeOrder':newJob(returnView.state,returnView.cid.slice(1),returnView.rid,returnView);break;
 case 'close':modal.close();break;
 case 'print':window.print();break;
 case 'public':window.open(publicURL,'_blank','noopener');break;
 case 'lead':lead(id);break;
 case 'handle':await save(op,{id});break;
 case 'message':{
   const m=data.messages[id];show(m.subject,tag(m.status,'blue')+'<p>'+esc(m.channel+' · '+m.to)+'</p><p class="pre">'+esc(m.body)+'</p>'+(m.id?btn('Ouvrir le document','portal',m.id,'external-link')+btn('Contrat','job',m.id):''));break}
 case 'customer':customerForm(arg);break;
 case 'client':showClient(id);break;
 case 'product':productForm(arg);break;
 case 'archivedProduct':archivedProduct(id);break;
 case 'askArchive':case 'cancelArchive':archivePrompt(id,op==='askArchive');break;
 case 'doArchive':case 'doRestore':await save(op==='doArchive'?'product.archive':'product.restore',{id:+id});break;
 case 'new':newJob(id,key,rid);break;
 case 'newCustomer':returnView=readOrder();customerForm('',true);break;
 case 'length':{
   const f=$('form',modal);f.elements.end.value=shift(f.elements.start.value,Number(arg));estimate();break}
 case 'addLine':$('#lines').insertAdjacentHTML('beforeend',lineHTML(readOrder().state==='sale'));estimate();break;
 case 'remove':if($$('.line',modal).length>1){el.closest('.line').remove();estimate()}break;
 case 'job':showJob(id);break;
 case 'bill':{
    const j=admin?job(id):data.job;
    await openInvoice(j,key);break}
 case 'invoicePDF':await exportInvoice();break;
 case 'chooseBill':show('Créer une facture','<p>Sélectionnez le contrat à facturer.</p>'+listing(jobs.filter(j=>['booked','sale','active','done'].includes(j.state)&&j.total>billed(j))),true);break;
 case 'move':await save('move',{id,dest:key},reopen);break;
 case 'cancel':confirmBox('Annuler L-'+id,'Le stock sera libéré.','move',id+':cancel','Annuler le dossier');break;
 case 'send':{
    const j=job(id),c=client(j);
    if(['production','counter'].includes(j.gateway?.env)&&c.consent&&Object.keys(channelLabels).some(k=>[k,'both'].includes(c.channel)&&data.deliveryModes[k]==='client')){
      confirmBox('Envoi au client','Confirmer l’envoi à '+c.name+' selon le canal choisi sur sa fiche ?','confirmSend',id,'Envoyer');break
    }
    await save('send',{id},()=>screen('messages'),'Avis ajouté aux communications');break}
 case 'confirmSend':await save('send',{id},()=>screen('messages'),'Consultez le statut de transmission');break;
 case 'invoice':confirmBox('Facturer L-'+id,'Solde à facturer · '+money(job(id).total-billed(job(id))),'doInvoice',id);break;
 case 'doInvoice':await save('invoice',{id},reopen);break;
 case 'return':{
   const j=job(id),hours=Math.max(0,Math.ceil((Math.floor(Date.now()/1000)-j.end)/3600)),fee=Math.round(j.lines.reduce((a,l)=>a+l.qty*l.day,0)*hours*j.percent/100);
   confirmBox('Retour · L-'+id,'Retour maintenant. Retard estimé de '+hours+' h, frais avant taxes de '+money(fee)+'. '+(hours&&j.lines.some(l=>!l.day)?'Aucuns frais automatiques pour les articles sans tarif journalier. ':'')+'Le solde non facturé sera facturé.','doReturn',id,'Confirmer le retour');break}
 case 'doReturn':await save('return',{id},reopen);break;
 case 'rotate':confirmBox('Nouveau lien privé','Le lien précédent cessera de fonctionner.','doRotate',id);break;
 case 'doRotate':await save('rotate',{id},reopen);break;
 case 'payment':show('Saisir un paiement',form('payment',amount('Montant reçu ($)','value',balance(job(id))/100)+select('Mode','method',{'Comptant':'Comptant','Virement':'Virement','Terminal externe':'Terminal externe'})+'<p class="hint">Inscription d’un paiement reçu séparément. Aucun débit.</p>','Inscrire au dossier',id));break;
 case 'dispatch':{
   show('Livraison ou ramassage',form('dispatch',handoffFields(job(id)),'Enregistrer',id));
   const f=$('form',modal);f.dataset.customer=job(id).cid;updateHandoff(f);break}
 case 'portal':window.open(link(job(id)),'_blank','noopener');break;
 case 'copy':try{await navigator.clipboard.writeText(link(job(id)));toast('Lien privé copié')}catch{show('Lien privé',input('Lien du dossier','url',link(job(id)),'text','readonly'))}break;
 case 'export':csv(arg);break;
 case 'import':show('Importer l’inventaire',form('import',
 '<p>'+(demo?'CSV de test · 100 Ko et 250 produits au total.':'CSV ou XLSX · 5 Mo et 2 000 lignes maximum.')+' La première feuille doit contenir Code, Nom, Catégorie, Quantité et Jour. Un code existant met à jour le produit.</p><p class="hint">Tarifs omis · demi-journée à 75 %, semaine à 4 journées, 28 jours à 12 journées. Le stock doit couvrir les engagements.</p>'+
 btn('Modèle CSV','export','modele','download')+input('Fichier','file','','file',demo?'accept=".csv" required':'accept=".xlsx,.csv" required'),'Importer le fichier'));break;
 case 'catalogLanguage':chooseCatalogLanguage(arg);break;
 case 'cat':category=arg;renderPublic();break;
 case 'pick':modal.close();selection.has(+id)?selection.delete(+id):selection.add(+id);renderPublic();break;
 case 'inquiry':inquiry();break;
 case 'confirm':case 'pickup':await save('confirm',{pickup:op==='pickup'});break;
 case 'checkout':{
   const o=data.options.find(x=>x.kind===arg);
   const {t,cash}=clientFormats(data.job.language==='en');
   confirmBox(t('Paiement · '+data.square,'Payment · '+(data.mode==='simulation'?'Simulation':'Square')),cash(o.amount)+(arg==='balance'?'':t(' · Nouveau retour le ',' · New return time ')+local(o.until).replace('T',' '))+(data.mode==='production'?t(' · Paiement réel auprès de Square.',' · Real payment with Square.'):t(' · Aucun débit réel.',' · No real charge.')),'pay',arg,data.mode==='simulation'?t('Simuler le paiement','Simulate payment'):t('Continuer avec Square','Continue with Square'));break}
 case 'pay':{
   const o=data.options.find(x=>x.kind===arg);
   await save('checkout',{kind:arg,amount:o.amount,end:data.job.end,simulate:data.mode==='simulation',paymentMode:data.mode},null,data.job.language==='en'?'Payment confirmed':'Paiement confirmé');break}
 case 'verify':await save('verify');break;
 case 'verifyAdmin':await save('verify',{id},reopen);break;
 case 'cancelPay':confirmBox('Annuler le lien de paiement','Le paiement sera vérifié auprès de Square avant toute libération du créneau.','cancelLink',id);break;
 case 'cancelLink':await save('cancelLink',{id},reopen);break;
 case 'sqTab':squareEnv=arg;draw();break;
 case 'sqSetup':case 'sqSignature':case 'sqChoose':case 'sqActivate':case 'sqPause':case 'sqDemo':case 'sqDisconnect':squareDialog(op,arg);break;
 case 'sqCheck':await save('square.locations',{env:arg},null,'Connexion vérifiée');break;
 case 'sqConnect':await save('square.connect',{env:arg});break;
 case 'sqConfirm':await save('square.'+key,{env:id});break;
 }
}
document.addEventListener('click',e=>{const b=e.target.closest('[data-op]');if(b&&!busy)handle(b.dataset.op,b.dataset.arg||'',b).catch(error)});
document.addEventListener('change',e=>{
 if(e.target.id==='inventorySort'){
  inventoryOrder=e.target.value;draw();$('#inventorySort')?.focus({preventScroll:true})
 }
 if(e.target.id==='reviewSort'){
  reviewSortOrder=e.target.value;review.page=0;reviewResults()
 }
});
document.addEventListener('input',e=>{
 if(e.target.id==='reviewQuery'||e.target.id==='reviewFilter'){
  review.query=$('#reviewQuery').value;review.filter=$('#reviewFilter').value;review.page=0;reviewResults()
 }
 if(e.target.id==='search'){query=e.target.value;draw()}
 if(e.target.id==='catalogSearch'){query=e.target.value;cards()}
});
modal.addEventListener('close',()=>{if(!modal.open){review=null;currentInvoice=null;modal.replaceChildren()}});
modal.addEventListener('input',e=>{if(['street','city','province','postal'].includes(e.target.name))updateHandoff(e.target.form)});
modal.addEventListener('change',e=>{
 if(['cid','handoff','destination','period'].includes(e.target.name))updateHandoff(e.target.form);
 if(e.target.closest('[data-task="create"]')&&['pid','qty','start','end'].includes(e.target.name))estimate()
});
document.addEventListener('submit',async e=>{
 e.preventDefault();const f=e.target, a=f.dataset.task,id=f.dataset.id;
 const obj=Object.fromEntries(new FormData(f));
 try{
   if(a==='demoIssue'){await demoGate('issue',{days:Number(obj.days),revision:id});return}
   if(a==='placesSave'){await placesSettings(id,'save',obj);return}
   if(a==='migrate'){await maintenance('migrate',obj);return}
   if(a==='mailDraft'){await previewMail(f);return}
   if(a==='mailConfirm'){await submitMail(f);return}
   if(a==='unsubscribe'){await unsubscribe(f);return}
   if(a==='crm.group'){obj.members=new FormData(f).getAll('members').map(Number);await save(a,{...obj,id},groupDialog);return}
   if(a==='account.approve'){
    await save(a,{...obj,id,newClient:obj.cid==='new',cid:obj.cid==='new'?0:Number(obj.cid.slice(1))},r=>r.approved?
      show('Accès aux factures validé','<p>Le client pourra ouvrir son état de compte et ses factures à sa prochaine connexion avec son mot de passe.</p>'+btn('Terminé','registrations')):
      show('Activation du compte client',
      '<p>Remettez ce code en privé. Le client ouvre le catalogue de cette entreprise puis Mon compte → J’ai un code. Le code expire dans 24 heures.</p>'+
      input('Catalogue', 'catalogLink',location.origin+publicURL,'text','readonly')+input('Code à usage unique','code',r.code,'text','readonly autocomplete="off"')+btn('Terminé','registrations')));return
   }
   if(a?.startsWith('client.')){await clientLogin(a,obj,f);return}
   if(a==='proof.add'){
     const [number,leg]=id.split(':'),image=f.elements.photo.ready;
     if(!image)throw Error('Attendez l’aperçu de la photo avant de confirmer.');
     await save(a,{id:number,leg,image},()=>proofDialog(number,leg),'Photo enregistrée');return
   }
   if(a==='route.assign'){await save(a,{...obj,id},()=>showJob(id));return}
   if(a==='employee'){
     obj.driver=obj.driverRole==='driver';
     if(busy)return;busy=true;
     try{
       const rights=new FormData(f).getAll('rights');
       if(id){
         const p=peopleAccess.find(p=>p.login===id);
         await accounts((await call(teamEndpoint()+'rights',{login:id,rights,driver:obj.driver,revision:p.revision})).result)
       }else await prepareAccess({...obj,employee:true,rights},'')
     }finally{busy=false}
     return
   }
   if(a==='catalogFile'){await catalogPreview(obj);return}
   if(a==='product'){
     obj.texts=f.readTexts();
     const gallery=f.readGallery();
     if(gallery)obj.gallery=gallery;
     if(f.onlyTexts()){await save(gallery?'product.photos':'product.translate',{id:Number(id),texts:obj.texts,...(gallery?{gallery}:{})});return}
     obj.accessories=new FormData(f).getAll('accessories').map(Number);
     delete obj.extraSearch
   }
   if(a==='branding'){
     if(obj.image.size>1048576)throw Error('Choisissez un logo de 1 Mo maximum.');
     const image=await new Promise((res,rej)=>{const reader=new FileReader();reader.onload=()=>res(reader.result.split(',')[1]);reader.onerror=rej;reader.readAsDataURL(obj.image)});
     await save(a,{image});return
   }
   if(a?.startsWith('channel.')){
     if(a==='channel.invoiceProfile'){
       if(obj.image.size>1048576)throw Error('Choisissez un logo de 1 Mo maximum.');
       obj.image=obj.image.size?await new Promise((res,rej)=>{const fr=new FileReader();fr.onload=()=>res(fr.result.split(',')[1]);fr.onerror=rej;fr.readAsDataURL(obj.image)}):''
     }
     await loadChannels(channelTarget,a.slice(8),{...obj,channel:id});return
   }
   if(a==='invite'||a==='password'){
     if(busy)return;busy=true;
     try{
       if(a==='invite')await prepareAccess(obj,id);
       else {await call('password',obj);location.reload()}
     } finally{busy=false}
     return
   }
   if(a==='reviewReserve'){await submitReview(f);return}
   if(['grantReview','revokeReview','allowBooking','denyBooking'].includes(a)){
     if(busy)return;
     busy=true;
     try{
       const p=peopleAccess.find(x=>x.login===id);
       await accounts((await call('access.'+a,{login:id,revision:p.revision,target:obj.target})).result);
       toast(staffAction[a])
     }finally{busy=false}
     return
   }
   if(a==='reviewCheck'){
     await reviewCall('check',{line:id,checked:!!obj.checked,note:obj.note,revision:review.revision,sourceHash:review.sourceHash});return
   }
   if(a==='import'||a==='reviewPreview'){
     const current=review;
     if(demo&&obj.file.size>100000)throw Error('Choisissez un CSV de 100 Ko maximum.');
     if(obj.file.size>5000000)throw Error('Fichier trop volumineux.');
     const file=await new Promise((res,rej)=>{const fr=new FileReader();fr.onload=()=>res(fr.result.split(',')[1]);fr.onerror=rej;fr.readAsDataURL(obj.file)});
     if(a==='reviewPreview'){
       if(current&&review===current)await reviewCall('preview',{file});
       return
     }
     await save(a,{file});return
   }
   if(a==='create'){let o=readOrder();o.cid=o.cid.slice(1);o.paymentMode=data.mode;await save(a,o,r=>showJob(r.id));return}
   if(a==='newCustomer'){await save('customer',obj,r=>newJob(returnView.state,r.id,returnView.rid,returnView));return}
   if(a==='inquiry'){
     if(!selection.size)throw Error("Sélectionnez au moins un équipement.");
      obj.pids=[...selection];obj.source=new URLSearchParams(location.search).get('utm_source')?.slice(0,90)||'Catalogue';
      await save(a,obj,()=>{selection.clear();renderPublic();if(obj.language==='en')return show('Request received','<p>Your request has been recorded. No equipment has been reserved.</p>'+btn('Back to catalogue','close'));show('Demande enregistrée','<p>Votre demande est enregistrée. Aucun outil n’a été réservé.</p>'+btn('Retour au catalogue','close'))});return
   }
   await save(a,{...obj,id},['payment','dispatch','deposit','refund','refundCheck'].includes(a)?()=>showJob(id):null)
 }catch(err){error(err)}
});
async function init(){
 try{
  // Strip the fragment before loading the catalogue. Only a submitted password
  // form can use the secret, so mail scanners and link previews cannot activate it.
  const activation=!admin&&!demo&&location.hash.startsWith('#activer/');
  const secret=activation?location.hash.slice('#activer/'.length):'';
  if(activation)history.replaceState(null,'',location.pathname+location.search);
  const returned=!admin&&new URLSearchParams(location.search).get('lx')==='return';
  if(returned){
    const target=sessionStorage.getItem(returnKey)||'';
    sessionStorage.removeItem(returnKey);
    history.replaceState(null,'',endpoint+(target==='#compte'?'#compte':/^#dossier\/\d+\/[a-f0-9]{48}$/.test(target)?target:''));
  }
  const oauth=admin&&location.hash.startsWith('#paiements');
  const manage=admin&&area==='joomla'&&location.hash==='#acces';
  const backups=admin&&area==='joomla'&&location.hash==='#sauvegardes';
  const addresses=admin&&area==='joomla'&&location.hash==='#adresses';
  const privateCount=admin&&!demo&&location.hash.split('/')[0]==='#inventaire';
  if(privateCount)page=staff?'inventory':'settings';
  if(backups||addresses)page='settings';
  const communications=admin&&location.hash==='#communications';
  if(communications)page='messages';
  if(manage)page='settings';
  if(oauth)page='settings';
  const r=await call('read');apply(r.data);render();
  if(activation){
    if(/^[a-f0-9]{64}$/.test(secret))clientGate('confirm',secret);
    else clientGate('resend');
    return
  }
  if(manage&&data.payments)await accounts();
  if(admin&&area==='joomla'&&data.payments&&location.hash==='#catalogue')await catalogFile();
  if(privateCount&&(data.payments||data.reviewAccess||staff&&company&&allowed('rentals')))await openReview(staff?'':location.hash.split('/')[1]);
  if(backups&&data.payments)await maintenance();
  if(addresses&&data.payments)await placesSettings();
  if(communications&&data.canManageChannels)await loadChannels('');
  if(oauth){
    const msg={failed:'Autorisation invalide ou expirée. Relancez la connexion.',refused:'Autorisation refusée.',check:'Compte connecté. Actualisez les établissements.',connected:'Compte connecté. Choisissez votre établissement.'}[location.hash.split('/')[2]];
    if(msg)toast(msg);history.replaceState(null,'',endpoint+'#paiements');
  }
  if(!admin&&!demo&&location.hash.startsWith('#desabonner/')){unsubscribePrompt();return}
  if(!admin&&!demo&&location.hash==='#compte'){await clientStatement();return}
  if(returned&&!data.job)toast('Le serveur vérifiera le paiement. Utilisez votre lien de dossier pour consulter le solde.');
  if(!admin&&data.job?.pending)await save('verify');
 }catch(e){app.innerHTML='<p class="loading">'+esc(e.message)+' <a href="'+endpoint+'">Recharger</a></p>'}
}
if(staff||demo)window.addEventListener('pageshow',e=>{if(e.persisted)location.reload()});
window.addEventListener('hashchange',()=>{modal.close();init()});
window.addEventListener('focus',()=>{if(admin&&!busy&&!modal.open&&data&&!query)call('read').then(r=>{if(!busy&&!modal.open&&!query){apply(r.data);draw()}}).catch(error)});
init();
