'use strict';
const partyKinds={business:'Entreprise',person:'Particulier',other:'Autre'};
const kindField=(kind='',other=true)=>select('Type de compte','kind',{'':'Choisir un type',...(other?partyKinds:{business:'Entreprise',person:'Particulier'})},kind,'required');
const canApprove=()=>!demo&&['customers','billing','links'].every(allowed);
function groupBar(){
 const pending=values(data.registrations).filter(a=>a.state==='pending').length;
 return (!demo&&canApprove()?btn('Comptes à valider ('+pending+')','registrations','','users'):'')+
  (allowed('customers')?btn('Groupes et envois','groups','','messages-square'):'')
}
function groupDialog(){
 const list=values(data.groups);
 show('Groupes et envois',primary('Créer un groupe','editGroup')+
  '<p class="hint">Les catégories de compte se mettent à jour à partir des fiches clients. Créez un groupe personnalisé pour sélectionner ses membres.</p>'+
  Object.entries(partyKinds).map(([k,n])=>btn(n+' ('+customers.filter(c=>(c.kind||'other')===k).length+')','kindList',k)).join(' ')+
  '<h3>Groupes personnalisés</h3>'+ (list.map(g=>'<div class="extraRow"><span><b>'+esc(g.name)+'</b><small>'+g.members.length+' membres · '+(g.mailing?'Groupe d’envoi':'Groupe CRM')+'</small></span>'+
   btn('Modifier','editGroup',g.id)+(g.mailing?btn('Destinataires','recipients',g.id)+(canMail()?primary('Rédiger un courriel','compose',g.id,'mail'):''):'')+'</div>').join('')||empty()))
}
function editGroup(id){
 const g=data.groups?.[id]||{members:[]};
 show('Groupe de clients',form('crm.group',input('Nom du groupe','name',g.name,'text','required maxlength="70"')+
  '<label class="check"><input type="checkbox" name="mailing" '+(g.mailing?'checked':'')+'> Groupe d’envoi par courriel</label>'+
  '<p class="hint">Seules les fiches avec autorisation d’envoi de groupe seront incluses dans la liste de diffusion.</p>'+
  select('Filtrer les clients','filterKind',{'':'Tous',...partyKinds})+input('Rechercher un client','filterName','','search')+
  '<div class="actions">'+btn('Cocher les résultats','pickGroup','yes')+btn('Décocher les résultats','pickGroup','no')+'</div>'+
  '<div class="pickList">'+customers.map(c=>'<label class="check" data-kind="'+(c.kind||'other')+'"><input name="members" type="checkbox" value="'+c.id+'" '+(g.members.includes(c.id)?'checked':'')+'>'+esc(c.name+' · '+(c.email||'Sans courriel'))+'</label>').join('')+'</div>','Enregistrer le groupe',id))
}
document.addEventListener('input',e=>{
 if(['filterKind','filterName'].includes(e.target.name)){
  const f=e.target.form.elements;
  for(const l of $$('.pickList label',modal))l.hidden=!!(f.filterKind.value&&l.dataset.kind!==f.filterKind.value)||!fold(l.textContent).includes(fold(f.filterName.value))
 }
});
function recipients(id){
 const g=data.groups[id],emails=[...new Set(g.members.map(customer).filter(c=>c?.mailOptIn&&c.email).map(c=>c.email))];
 show(g.name,'<p>'+emails.length+' destinataire(s) autorisé(s) sur '+g.members.length+' membres. Les doublons sont retirés. Utilisez le champ Cci pour préserver la confidentialité.</p>'+
  '<textarea rows="6" readonly>'+esc(emails.join('; '))+'</textarea>'+(emails.length?btn('Copier les adresses','copyEmails'):''))
}
function registrations(){
 const accounts=values(data.registrations).reverse();
 show('Comptes clients', '<p>Vérifiez l’identité et le mandat de la personne par un canal connu avant de relier une fiche. Le courriel seul ne suffit pas.</p>'+
  (accounts.map(a=>'<div class="extraRow"><div><strong>'+esc(a.name)+'</strong><small>'+esc([partyKinds[a.kind],a.email,a.phone].join(' · '))+'</small>'+
   tag(({pending:'À vérifier',invited:'Code créé',active:'Actif',disabled:'Désactivé'})[a.state],a.state==='active'?'green':'yellow')+
   (a.cid?'<small>Fiche '+a.cid+' · '+esc(customer(a.cid).name)+'</small>':'')+'</div>'+
   (a.state!=='disabled'?btn(a.state==='pending'?'Valider':'Nouveau code','approveClient',a.id)+btn('Désactiver','denyClient',a.id):'')+'</div>').join('')||empty('Aucune inscription pour le moment.')),true)
}
function approveClient(id){
 const a=data.registrations[id];
 show('Valider le compte',form('account.approve',summary([['Demandeur',a.name],['Type',partyKinds[a.kind]],['Courriel',a.email],['Téléphone',a.phone]])+
  select('Fiche donnant accès aux factures','cid',{'':'Choisir une fiche',new:'Créer une nouvelle fiche sans historique',...Object.fromEntries(customers.map(c=>['c'+c.id,'Nº '+c.id+' · '+c.name+' · '+c.email]))},a.cid?'c'+a.cid:'','required')+
  '<label class="check"><input type="checkbox" name="verified" required> J’ai vérifié l’identité du demandeur et son autorisation à consulter et régler les factures de cette fiche.</label>'+
  '<p class="hint">Ce code invalide tout accès précédent de cette inscription. Transmettez-le directement à la personne vérifiée.</p>','Générer le code de 24 h',id))
}
function clientGate(step='login'){
 const email=input('Courriel','email','','email','maxlength="150" required autocomplete="email"');
 const password=input('Mot de passe','password','','password','required minlength="12" maxlength="72" autocomplete="'+(step==='activate'?'new':'current')+'-password"');
 const body=step==='register'?kindField('',false)+input('Nom ou entreprise','name','','text','required maxlength="100"')+email+input('Téléphone','phone','','tel','required maxlength="24"')+
  '<input hidden name="website" autocomplete="off"><label class="check"><input type="checkbox" name="consent" required> J’accepte que l’équipe vérifie mon identité et mon droit d’accès aux factures.</label>':
  email+(step==='activate'?input('Code fourni par l’équipe','code','','text','required autocomplete="one-time-code"')+password+
   input('Confirmer le mot de passe','repeat','','password','required minlength="12" maxlength="72" autocomplete="new-password"')+'<p class="hint">Au moins 12 caractères.</p>':password);
 show(({register:'Créer un compte',login:'Mon compte',activate:'Activer mon accès'})[step],form('client.'+step,body,({register:'Demander mon accès',activate:'Activer',login:'Me connecter'})[step])+
  '<div class="actions">'+(step==='login'?btn('Créer un compte','clientGate','register')+btn('J’ai un code','clientGate','activate'):btn('Déjà inscrit','clientGate','login'))+'</div>'+
  '<p class="hint">Après vérification, l’équipe vous remettra un code personnel. Pour un nouveau code ou un mot de passe oublié, contactez le comptoir.</p>')
}
let statement=null;
async function clientStatement(){
 const s=(await call('account.statement')).result;statement=s;
 if(!s.signedIn)return clientGate();
 const rows=s.entries.map(j=>{
  const mode=j.mode==='counter'?'Au comptoir':j.mode==='production'?'Square · CAD':'Essai · Aucun débit réel';
  const pay=j.pending?'<a class="btn" rel="noreferrer" href="'+esc(j.pending)+'">Reprendre le paiement</a>'+btn('Vérifier le paiement','checkInvoice',j.id):
   j.busy?'Paiement en cours':j.due>0?(j.payable?primary(j.mode==='simulation'?'Simuler le paiement':'Payer le solde facturé','payInvoice',j.id,'wallet'):'Contactez le comptoir pour régler ce solde.'):'';
  return '<section class="reserveItem"><h3>Contrat L-'+j.id+'</h3>'+
   j.bills.map(b=>'<button class="bill" data-op="clientInvoice" data-arg="'+j.id+':'+esc(b.number)+'"><span>'+esc(b.number)+' · '+date(b.at)+'</span><b>'+money(b.amount)+'</b></button>').join('')+
   summary([['Total facturé',money(billed(j))],['Paiements',money(totalPaid(j))],['Solde facturé',money(j.due)]])+
   '<div class="actions">'+tag(mode)+' '+pay+'</div></section>'
 }).join('');
 show('État de compte · '+s.name,'<div class="actions">'+btn('Actualiser','myAccount')+btn('Imprimer','print')+btn('Déconnexion','clientLogout')+'</div>'+
  '<h3>Solde facturé · '+money(sum(s.entries,'due'))+'</h3>'+(rows||empty('Aucune facture disponible.')),true)
}
async function clientLogin(a,obj){
 if(busy)return;busy=true;
 try{
  await call('account.'+a.split('.')[1],obj);
  if(a==='client.register')show('Demande transmise','<p>Pour une nouvelle inscription, l’équipe vérifiera votre demande avant de vous remettre un code. Un compte existant conserve son accès.</p>'+btn('Fermer','close'));
  else await clientStatement()
 }finally{busy=false}
}
function statementItem(id){return statement.entries.find(x=>x.id==id)}
function confirmInvoice(id){
 const j=statementItem(id);
 confirmBox('Régler le solde facturé','L-'+id+' · '+money(j.due)+' · '+(j.mode==='production'?'Paiement réel en CAD sur la page sécurisée de Square.':'Simulation sans débit réel.'),'doPayInvoice',id,j.mode==='simulation'?'Simuler':'Continuer avec Square')
}
async function payInvoice(id,verify){
 if(busy)return;busy=true;
 try{
  const j=statementItem(id);
  const {result}=await call(verify?'account.verify':'account.pay',{id,mode:j.mode,amount:j.due,simulate:j.mode==='simulation',version:statement.version});
  if(result.redirect){sessionStorage.setItem(returnKey,'#compte');location.assign(result.redirect);return}
  await clientStatement()
 }finally{busy=false}
}

const frenchNames=new Intl.Collator('fr-CA',{sensitivity:'base',numeric:true});
function clientCompare(a,b){
 return frenchNames.compare(a.name.trim(),b.name.trim())||a.id-b.id
}
function matchingClients(list,term){
 const search=fold(term).trim().split(/\s+/);
 return list.filter(c=>{
  const phone=c.phone||'',text=fold(c.name+' '+(c.email||'')+' '+phone);
  return search.every(x=>text.includes(x)||(/^[\d+().-]*\d[\d+().-]*$/.test(x)&&phone.replace(/\D/g,'').includes(x.replace(/\D/g,''))))
 })
}
function clientOptions(list,extra){
 const opts={'':'Choisir un client'};
 if(extra)opts.new='Nouvelle fiche client';
 for(const c of list)opts['c'+c.id]=c.name+' · '+data.types[c.type]+' · nº '+c.id;
 return opts
}
function customerPicker(cid='',reviewMode=false){
 const extra=reviewMode&&allowed('customers');
 return '<div class="customerPicker" data-extra="'+Number(extra)+'"><div class="clientpick">'+
  '<label>Rechercher un client<input class="findCustomer" type="search" placeholder="Nom, courriel ou téléphone" autocomplete="off" aria-controls="clientChoice"></label>'+
  select('Client','cid',clientOptions(customers,extra),cid?'c'+cid:'','id="clientChoice" required')+
  (!reviewMode&&allowed('customers')?btn('Nouveau','newCustomer','','user-plus'):'')+
  '</div><small role="status" aria-live="polite"></small></div>'
}
function pickCustomer(field){
 field.dispatchEvent(new Event('input',{bubbles:true}));
 field.dispatchEvent(new Event('change',{bubbles:true}))
}
document.addEventListener('input',e=>{
 if(!e.target.matches('.findCustomer'))return;
 const box=e.target.closest('.customerPicker'),field=$('select',box),prev=field.value;
 const list=matchingClients(customers,e.target.value),opts=clientOptions(list,box.dataset.extra==='1');
 if(e.target.value.trim())opts['']=list.length?'Choisir parmi les résultats':'Aucun client trouvé';
 field.replaceChildren(...Object.entries(opts).map(([id,text])=>new Option(text,id,false,id===prev)));
 if(prev!==field.value)pickCustomer(field);
 $('small',box).textContent=!e.target.value.trim()?'':list.length===1?'Un résultat · Entrée pour sélectionner '+list[0].name:list.length?list.length+' résultats':'Aucun résultat'
});
document.addEventListener('keydown',e=>{
 if(!e.target.matches('.findCustomer')||e.key!=='Enter'||e.isComposing)return;
 e.preventDefault();
 const field=$('select',e.target.closest('.customerPicker')),options=[...field.options].filter(x=>x.value.startsWith('c'));
 if(options.length===1){field.value=options[0].value;pickCustomer(field)}
 field.focus()
});
