'use strict';
const rightsLabels={
 customers:'Modifier les fiches et les demandes',rentals:'Gérer les locations et les ventes',inventory:'Modifier et importer le stock',
 billing:'Facturer, encaisser et gérer les dépôts',links:'Partager les liens et les avis',settings:'Modifier les tarifs et le logo',
 refunds:'Rembourser des paiements',audit:'Consulter l’historique'
};
function allowed(key){return !admin||demo||!data?.rights||data.rights.includes(key)}
function protectControls(box){
 if(!admin||demo)return;
 const operations={new:'rentals',move:'rentals',cancel:'rentals',return:'rentals',dispatch:'rentals',customer:'customers',newCustomer:'customers',
   import:'inventory',invoice:'billing',payment:'billing',chooseBill:'billing',verifyAdmin:'billing',cancelPay:'billing',
   send:'links',copy:'links',portal:'links',rotate:'links'};
 for(const button of $$('[data-op]',box)){
   const key=operations[button.dataset.op];
   if(key&&!allowed(key))button.hidden=true
 }
 for(const [task,key] of Object.entries({settings:'settings',customer:'customers',product:'inventory'})){
   const f=$('form[data-task="'+task+'"]',box);
   if(f&&!allowed(key))for(const e of $$('input,select,textarea,button[type="submit"]',f))e.disabled=true
 }
}
function employeeDialog(login=''){
 const p=peopleAccess.find(x=>x.login===login);
 const companies=Object.fromEntries([['','Site principal'],...peopleAccess.filter(x=>x.company&&!x.employee).map(x=>[x.login,x.name])]);
 const checks=Object.entries(rightsLabels).map(([k,label])=>'<label class="check"><input type="checkbox" name="rights" value="'+k+'" '+(p?.rights?.includes(k)?'checked':'')+'> '+label+'</label>').join('');
 const details=p?'<p>'+esc(p.name)+' · '+esc(login)+'</p>':(staff?'<p>'+esc(data.config.company)+'</p>':select('Entreprise','attach',companies,''))+
    fields(input('Nom','name','','text','required maxlength="60"')+input('Identifiant','login','','text','required minlength="3" maxlength="40" autocomplete="off"'));
 show(p?'Droits de l’employé':'Inviter un employé',form('employee',details+
   select('Profil','driverRole',{employee:'Employé',driver:'Livreur · tournée du jour uniquement'},p?.driver?'driver':'employee')+
   '<p class="hint">Un livreur voit uniquement ses arrêts du jour, leurs coordonnées et les photos des étapes qui lui sont attribuées.</p>'+
   '<div class="employeePermissions"><h3>Autorisations</h3><p class="hint">Chaque employé peut consulter les dossiers, les coordonnées et les soldes de cette entreprise. Choisissez les actions permises. Seul le responsable gère les accès et les fournisseurs.</p>'+
   '<div class="fields">'+checks+'</div></div><p class="hint">'+(p?'Les sessions de cet employé seront fermées.':'Un code individuel valable 24 h sera affiché une seule fois. Aucun message automatique.')+'</p>',
   p?'Enregistrer les droits':'Créer l’invitation',login),true);driverToggle($('form',modal))
}
const teamEndpoint=()=>staff?'team.':'access.';
const staffAction={allowBooking:'Réservations autorisées',denyBooking:'Droit de réservation retiré',renewInvite:'Invitation renouvelée pour 24 h',grantReview:'Accès au relevé privé',revokeReview:'Retrait du relevé privé',invite:'Invitation',rights:'Autorisations',disable:'Désactivation',grantSquare:'Accès Square',revokeSquare:'Retrait Square'};
function accessHistory(events){
 if(!events?.length)return '';
 return '<details class="history"><summary>Historique des accès</summary>'+[...events].reverse().map(e=>
   '<p>'+date(e.at,true)+' · '+esc(e.actor)+' · '+esc(staffAction[e.op]||e.op)+' · '+esc(e.login)+
   (e.reviewTarget?' · '+esc(e.reviewTarget):'')+
   (e.op==='rights'?' · '+esc(e.rights.map(x=>rightsLabels[x]).join(', ')||'Consultation'):'')+'</p>').join('')+'</details>'
}
const eventNames={'product.photos':'Photos d’un équipement','product.translate':'Traduction d’un équipement','product.archive':'Archivage d’un équipement','product.restore':'Restauration d’un équipement','mail.send':'Courriel de groupe','mail.unsubscribe':'Désabonnement des courriels de groupe','route.assign':'Attribution de tournée','proof.add':'Photo du contrat','catalog.photos':'Hébergement des photos','catalog.stock':'Stock et noms du catalogue','catalog.publish':'Publication du catalogue','crm.group':'Groupe de clients','crm.members':'Membres du groupe','account.link':'Lien d’activation demandé','account.confirm':'Courriel client confirmé','account.approve':'Validation d’un compte','account.disable':'Retrait d’un compte','review.reserve':'Réservation depuis l’inventaire complet','review.product':'Création d’un équipement hors catalogue','review.import':'Import de l’inventaire complet','review.check':'Suivi de l’inventaire complet',automatic:'Traitement automatique',create:'Création du dossier',product:'Fiche produit',import:'Import du stock',customer:'Fiche client',
 settings:'Tarification et entreprise',invoice:'Facture',payment:'Paiement',refund:'Remboursement',refundStart:'Demande à Square',refundCheck:'Suivi du remboursement',
 branding:'Logo',deposit:'Dépôt de garantie',checkout:'Paiement en ligne',move:'État du contrat',return:'Retour',dispatch:'Livraison',rotate:'Lien renouvelé',
 send:'Avis',confirm:'Réponse client',inquiry:'Demande publique',handle:'Suivi de demande',verify:'Vérification',cancelLink:'Annulation du paiement'};
const fieldNames={state:'état',payments:'paiements',refunds:'remboursements',deposits:'dépôts',bills:'factures',lines:'articles',start:'début',end:'retour',consent:'consentement',phone:'téléphone',type:'type',email:'courriel',channel:'canal',name:'nom',address:'adresse',note:'note',reminders:'rappels',stock:'stock',price:'prix',saleStock:'stock de vente',percent:'retard',tax:'taxe',company:'entreprise',logo:'logo',service:'entretien',response:'réponse',handoff:'mode de remise',destination:'lieu de livraison',delivery:'livraison',driver:'chauffeur'};
function auditDialog(){
 const events=[...(data.events||[])].reverse();
 const rows=events.map(e=>{
   const source=e.op.split('.')[0];
   const label=eventNames[e.op]||({channels:'Communication',square:'Square'}[source]||'Opération')+' · '+e.op.split('.').pop();
   const detail=e.fields.map(k=>fieldNames[k]).filter(Boolean).join(', ');
   return '<div class="auditrow"><div><b>'+esc(label)+(e.id?' · nº '+e.id:'')+'</b><small>'+esc(detail)+'</small></div><div>'+esc(e.actor)+'<small>'+date(e.at,true)+'</small></div></div>'
 }).join('');
 show('Historique des modifications','<p class="hint">Les 500 dernières opérations de cet espace. Les modifications des droits figurent dans la gestion des accès.</p>'+(rows||empty('Aucune modification enregistrée.')),true)
}
async function maintenance(op='info',input={}){
 if(busy)return;
 busy=true;
 try{
   const r=(await call('backup.'+op,input)).result;
   const stamp=t=>t?date(t,true):'À effectuer';
   show('Stockage et sauvegardes','<p>'+tag(r.sql?'MySQL actif':'Stockage par fichiers',r.sql?'green':'yellow')+' '+tag(r.spaces+' espace(s)','blue')+'</p>'+
     summary([['Copies chiffrées',r.count],['Dernière copie automatique',stamp(r.daily)],['Dernière sauvegarde',stamp(r.saved)],['Contrôle de restauration SQL',stamp(r.verified)],['Dossiers dans la copie',r.records??'—']])+
     '<p class="hint">'+(r.sql?'Une sauvegarde quotidienne est réalisée par le serveur. Les 30 dernières copies quotidiennes, les archives manuelles et la copie de migration restent sur cet hébergement.':'La migration vérifie une copie chiffrée avant la bascule. Les fichiers existants sont conservés.')+'</p>'+
     (r.file?'<p class="hint">Archive · '+esc(r.file)+'</p>':'')+
     '<div class="actions">'+(!r.sql&&r.available?primary('Migrer vers MySQL','migrate','','layers'):'')+
     btn('Sauvegarder maintenant','maintenance','manual','download')+(r.file&&r.sql?btn('Tester la restauration','maintenance','verify','refresh-cw'):'')+'</div>'+
     '<p class="hint">Le test restaure une copie isolée et annule les écritures de test. Pour une reprise après perte du serveur, conservez aussi une copie externe et la clé de récupération séparée.</p>'+
     (op!=='info'?'<p role="status">'+tag('Opération terminée','green')+'</p>':''))
 }finally{busy=false}
}
function brandLogo(c){
 return c.logo?'<img class="companylogo" alt="Logo de l’entreprise" src="data:image/jpeg;base64,'+esc(c.logo)+'">':''
}
function brandPanel(){
 if(demo||!allowed('settings'))return '';
 return section('Logo de l’entreprise','file-text',brandLogo(data.config)+
   '<p class="hint">Le logo s’affiche sur les documents imprimés et dans les courriels. PNG ou JPEG, 1 Mo maximum.</p><div class="actions">'+
   btn('Choisir un logo','logo','','upload')+(data.config.logo?btn('Retirer le logo','dropLogo','','x'):'')+'</div>')
}
const deposits={receive:'Dépôt reçu',release:'Dépôt rendu',retain:'Retenue sur dépôt'};
const refundLabels={pending:'En vérification',complete:'Remboursé',failed:'Refusé'};
function heldAmount(j){return (j.deposits||[]).reduce((n,d)=>n+(d.op==='receive'?d.amount:-d.amount),0)}
function credits(j){return (j.refunds||[]).filter(r=>r.status==='complete')}
function refundable(j,p){return p.amount-sum(credits(j).filter(r=>r.ref===p.ref),'amount')}
function financeRows(j){
 const en=!admin&&j.language==='en',{t,cash,stamp,method}=clientFormats(en);
 const creditsText=en?{pending:'Pending',complete:'Refunded',failed:'Declined'}:refundLabels;
 const depositText=en?{receive:'Deposit received',release:'Deposit returned',retain:'Deposit retained'}:deposits;
 const refunds=j.refunds||[],moves=j.deposits||[];
 return (refunds.length?'<h3>'+t('Remboursements et avoirs','Refunds and credits')+'</h3>'+summary(refunds.map(r=>[[r.credit||creditsText[r.status],stamp(r.at),method(r.method),admin?r.reason:''].filter(Boolean).join(' · '),cash(r.amount)]))+
   summary([[t('Encaissement net','Net payments'),cash(totalPaid(j)-sum(credits(j),'amount'))]]):'')+
  (moves.length?'<h3>'+t('Dépôt de garantie','Security deposit')+'</h3>'+summary(moves.map(d=>[[d.ref,depositText[d.op],stamp(d.at),method(d.method),admin?d.reason:''].filter(Boolean).join(' · '),cash(d.amount)]))+
    summary([[t('Dépôt encore détenu','Deposit held'),cash(heldAmount(j))]]):'')
}
function financeButtons(j){
 let buttons='';
 if(allowed('billing')&&!j.sale&&(['booked','active'].includes(j.state)||heldAmount(j)>0))buttons+=btn('Dépôt de garantie','deposit',j.id,'wallet');
 const pending=(j.refunds||[]).find(r=>r.status==='pending');
 if(allowed('refunds')&&pending)buttons+=btn(pending.provider?'Vérifier le remboursement':'Reprendre le remboursement','refundCheck',j.id,'refresh-cw');
 else if(allowed('refunds')&&j.payments.some(p=>refundable(j,p)>0))buttons+=btn('Rembourser','chooseRefund',j.id,'banknote');
 return buttons
}
function financeDialog(op,j,index){
 const id=j.id, note=input('Motif interne','reason','','text','required maxlength="120"');
 if(op==='deposit'){
   const opts=Object.fromEntries(Object.entries(deposits).filter(([k])=>k==='receive'?j.state!=='done':heldAmount(j)>0));
   show('Dépôt de garantie · L-'+id,form('deposit',summary([['Dépôt détenu',money(heldAmount(j))]])+
    select('Mouvement','operation',opts)+amount('Montant ($)','value','')+
    select('Mode','method',{'Comptant':'Comptant','Virement':'Virement','Terminal externe':'Terminal externe'})+note+
    '<p class="hint">Le dépôt est distinct de la facture. Enregistrez un mouvement effectué séparément au comptoir.</p><label class="check"><input type="checkbox" required name="confirmed"> Je confirme ce mouvement de fonds.</label>','Inscrire le mouvement',id));return
 }
 if(op==='chooseRefund'){
   show('Paiement à rembourser · L-'+id,'<div class="actions">'+j.payments.map((p,i)=>refundable(j,p)>0?btn(p.method+' · '+date(p.at,true)+' · '+money(refundable(j,p)),'refund',id+':'+i):'').join('')+'</div>');return
 }
 if(op==='refundCheck'){
   const r=j.refunds.find(r=>r.status==='pending');
   show('Remboursement · L-'+id,form('refundCheck','<p>'+money(r.amount)+' · '+esc(r.method)+'</p>'+(r.provider?'<p>Interroger Square sur cette demande.</p>':
     '<p>Vérifiez d’abord dans Square. Cette reprise peut déclencher un remboursement avec la même référence.</p>'+input('Saisir REMBOURSER','confirmation','','text','required pattern="REMBOURSER" autocomplete="off"')),'Continuer',id));return
 }
 const p=j.payments[index],sq=p.method.startsWith('Square'),max=refundable(j,p)/100;
 show('Remboursement · L-'+id,form('refund',summary([['Paiement',p.method],['Disponible',money(refundable(j,p))]])+
   '<input type="hidden" name="ref" value="'+esc(p.ref)+'">'+input('Montant ($)','value',max,'number','required step="0.01" min="0.01" max="'+max+'"')+note+
   (sq?input('Saisir REMBOURSER pour confirmer','confirmation','','text','required pattern="REMBOURSER" autocomplete="off"'):'')+
   '<p class="hint">Un avoir sera inscrit après confirmation. Le stock et les dates restent inchangés.</p><label class="check"><input type="checkbox" name="confirmed" required> '+
    (sq?(p.method==='Square'?'Je demande un remboursement réel auprès de Square.':'Je confirme le test Sandbox.'):p.method==='Simulation'?'Simuler le remboursement.':'J’ai déjà remis les fonds au client.')+'</label>',sq?'Demander à Square':'Enregistrer',id))
}
function financePanel(){
 const list=jobs.filter(j=>j.deposits?.length||j.refunds?.length);
 if(!list.length)return '';
 return section('Dépôts et remboursements','wallet',table(list.map(j=>row('job',j.id,['L-'+j.id,clientName(client(j)),money(heldAmount(j)),money(sum(credits(j),'amount')),tag(j.refunds?.some(r=>r.status==='pending')?'À vérifier':'Inscrit',j.refunds?.some(r=>r.status==='pending')?'yellow':'green')])),['Dossier','Client','Dépôt détenu','Remboursé','État']),btn('Exporter','export','finance','download'))
}
function financeExport(){
 return [['Dossier','Date','Mouvement','Méthode','Pièce','Montant CAD','État'],...jobs.flatMap(j=>[
    ...j.payments.map(p=>[j.id,day(p.at),'Encaissement',p.method,p.ref,p.amount/100,'Inscrit']),
    ...(j.deposits||[]).map(d=>[j.id,day(d.at),deposits[d.op],d.method,d.ref,d.amount/100,'Inscrit']),
    ...(j.refunds||[]).map(r=>[j.id,day(r.at),'Remboursement',r.method,r.credit||'',r.amount/100,refundLabels[r.status]])
 ])]
}
