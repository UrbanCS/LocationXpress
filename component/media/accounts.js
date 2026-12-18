'use strict';
const partyKinds={business:'Entreprise',person:'Particulier',other:'Autre'};
const languageNames={fr:'Français',en:'English'};
const languageField=(c={},online=false)=>select(online?'Langue de communication / Preferred language':'Langue de communication','language',languageNames,c.language||'fr','required');
const jobLanguageField=(v='')=>select('Langue des communications du dossier','jobLanguage',{'':'Selon la fiche client',...languageNames},v);
const kindField=(kind='',other=true)=>select(catalogText('Type de compte','Account type'),'kind',{'':catalogText('Choisir un type','Select a type'),...(other?partyKinds:{business:catalogText('Entreprise','Business'),person:catalogText('Particulier','Individual')})},kind,'required');
const canApprove=()=>!demo&&['customers','billing','links'].every(allowed);
function groupBar(){
 const pending=values(data.registrations).filter(a=>['pending','confirmed'].includes(a.state)).length;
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
function registrationStatus(a){
 if(a.state==='unverified'){
  if(a.mailStatus==='failed')return tag('Échec d’envoi · lien à redemander','red');
  if(a.until<=data.now)return tag('Lien expiré','yellow');
  return tag(a.mailStatus==='sent'?'Courriel envoyé · à confirmer':'Envoi à vérifier','yellow')
 }
 return tag(({pending:'À vérifier',confirmed:'Courriel confirmé · accès à valider',invited:'Code créé',active:'Actif',disabled:'Désactivé'})[a.state],a.state==='active'?'green':'yellow')
}
function registrations(){
 const accounts=values(data.registrations).reverse();
 show('Comptes clients', '<p>Vérifiez l’identité et le mandat de la personne par un canal connu avant de relier une fiche. Le courriel seul ne suffit pas.</p>'+
  (accounts.map(a=>'<div class="extraRow"><div><strong>'+esc(a.name)+'</strong><small>'+esc([partyKinds[a.kind],a.email,a.phone].join(' · '))+'</small>'+
   registrationStatus(a)+
   (a.cid?'<small>Fiche '+a.cid+' · '+esc(customer(a.cid).name)+'</small>':'')+'</div>'+
   (a.state==='unverified'?'<small>Le client peut redemander le lien dans Mon compte.</small>':
    a.state==='disabled'?'':btn(['pending','confirmed'].includes(a.state)?'Valider':'Nouveau code','approveClient',a.id))+
   (a.state!=='disabled'?btn('Désactiver','denyClient',a.id):'')+'</div>').join('')||empty('Aucune inscription pour le moment.')),true)
}
function approveClient(id){
 const a=data.registrations[id],confirmed=a.state==='confirmed';
 show('Valider le compte',form('account.approve',summary([['Demandeur',a.name],['Type',partyKinds[a.kind]],['Courriel',a.email],['Téléphone',a.phone]])+
  ((a.state==='pending'||confirmed)&&a.language?'<p>Langue à appliquer à la fiche après validation · '+esc(languageNames[a.language])+'</p>':'')+
  select('Fiche donnant accès aux factures','cid',{'':'Choisir une fiche',new:'Créer une nouvelle fiche sans historique',...Object.fromEntries(customers.map(c=>['c'+c.id,'Nº '+c.id+' · '+c.name+' · '+c.email]))},a.cid?'c'+a.cid:'','required')+
  '<label class="check"><input type="checkbox" name="verified" required> J’ai vérifié l’identité du demandeur et son autorisation à consulter et régler les factures de cette fiche.</label>'+
  (confirmed?'<p class="hint">Le client a confirmé son adresse et choisi son mot de passe. Il pourra consulter et régler les factures de cette fiche à sa prochaine connexion.</p>':
  '<p class="hint">Ce code invalide tout accès précédent de cette inscription. Transmettez-le directement à la personne vérifiée.</p>'),confirmed?'Autoriser l’accès aux factures':'Générer le code de 24 h',id))
}
const accountLinks=new WeakMap();
function clientGate(step='login',secret=''){
 const t=catalogText;
 const email=input(t('Courriel','Email'),'email','','email','maxlength="150" required autocomplete="email"');
 const honeypot='<input hidden name="website" autocomplete="off">';
 const resend=btn(t('Renvoyer le lien d’activation','Resend activation link'),'clientGate','resend');
 if(step==='resend'){
  show(t('Renvoyer le lien d’activation','Resend activation link'),form('client.resend',
   '<p>'+t('Entrez le courriel utilisé pour votre inscription. Attendez deux minutes entre les demandes. Seul le dernier lien est valide.','Enter your registration email. Allow two minutes between requests. Only the latest link is valid.')+'</p>'+email+honeypot,
   t('Demander un nouveau lien','Request a new link')));
  return
 }
 const password=input(t('Mot de passe','Password'),'password','','password','required minlength="12" maxlength="72" autocomplete="'+(step==='login'?'current':'new')+'-password"');
 const repeat=input(t('Confirmer le mot de passe','Confirm password'),'repeat','','password','required minlength="12" maxlength="72" autocomplete="new-password"')+'<p class="hint">'+t('Au moins 12 caractères.','At least 12 characters.')+'</p>';
 if(step==='confirm'){
  show(t('Activer mon compte','Activate my account'),form('client.confirm',
   '<p>'+t('Entrez l’adresse où vous avez reçu le lien et créez votre mot de passe. L’équipe vérifiera ensuite votre accès aux factures.','Enter the email address where you received the link and create your password. Our team will then review your access to invoices.')+'</p>'+
   email+password+repeat,t('Confirmer mon courriel','Confirm my email'))+'<div class="actions">'+resend+btn(t('Me connecter','Sign in'),'clientGate','login')+'</div>');
  accountLinks.set($('form',modal),secret);
  return
 }
 const body=step==='register'?kindField('',false)+languageField({language:catalogLocale},true)+input(t('Nom ou entreprise','Name or company'),'name','','text','required maxlength="100"')+email+input(t('Téléphone','Phone'),'phone','','tel','required maxlength="24"')+
  honeypot+'<label class="check"><input type="checkbox" name="consent" required> '+t('J’accepte que l’équipe vérifie mon identité et mon droit d’accès aux factures.','I agree to the team verifying my identity and right to access invoices.')+'</label>':
  email+(step==='activate'?input(t('Code fourni par l’équipe','Code from our team'),'code','','text','required autocomplete="one-time-code"')+password+repeat:password);
 show(({register:t('Créer un compte','Create account'),login:t('Mon compte','My account'),activate:t('Activer mon accès','Activate my account')})[step],form('client.'+step,body,({register:t('Demander mon accès','Request access'),activate:t('Activer','Activate'),login:t('Me connecter','Sign in')})[step])+
  '<div class="actions">'+(step==='login'?btn(t('Créer un compte','Create account'),'clientGate','register')+btn(t('J’ai un code','I have a code'),'clientGate','activate'):btn(t('Déjà inscrit','Already registered'),'clientGate','login'))+'</div>'+
  (step==='login'?resend:'')+
  '<p class="hint">'+t('Les nouvelles inscriptions reçoivent un lien d’activation valable 24 h. L’accès aux factures exige une validation par l’équipe. Si vous avez oublié votre mot de passe, contactez le comptoir.','New registrations receive a 24-hour activation link. Our team must approve access to invoices. Contact us if you forgot your password.')+'</p>')
}
let statement=null;
async function clientStatement(){
 const s=(await call('account.statement')).result;statement=s;
 if(!s.signedIn)return clientGate();
 const {t,cash,stamp}=clientFormats(s.language==='en');
 if(s.awaitingApproval)return show(t('Courriel confirmé','Email confirmed'),
  '<p>'+t('Votre compte est activé. Votre accès aux factures et aux paiements est en attente de validation par notre équipe. Reconnectez-vous après la validation.','Your account is active. Our team must approve access to invoices and payments. Sign in again after approval.')+'</p>'+
  '<div class="actions">'+btn(t('Fermer','Close'),'close')+btn(t('Déconnexion','Sign out'),'clientLogout')+'</div>');
 const rows=s.entries.map(j=>{
  const mode=j.mode==='counter'?t('Au comptoir','At the counter'):j.mode==='production'?'Square · CAD':t('Essai · Aucun débit réel','Test · No real charge');
  const pay=j.pending?'<a class="btn" rel="noreferrer" href="'+esc(j.pending)+'">'+t('Reprendre le paiement','Resume payment')+'</a>'+btn(t('Vérifier le paiement','Check payment'),'checkInvoice',j.id):
   j.busy?t('Paiement en cours','Payment in progress'):j.due>0?(j.payable?primary(j.mode==='simulation'?t('Simuler le paiement','Simulate payment'):t('Payer le solde facturé','Pay invoice balance'),'payInvoice',j.id,'wallet'):t('Contactez le comptoir pour régler ce solde.','Contact our team to pay this balance.')):'';
  return '<section class="reserveItem"><h3>'+t('Contrat L-','Contract L-')+j.id+'</h3>'+
   j.bills.map(b=>'<button class="bill" data-op="clientInvoice" data-arg="'+j.id+':'+esc(b.number)+'"><span>'+esc(b.number)+' · '+stamp(b.at)+'</span><b>'+cash(b.amount)+'</b></button>').join('')+
   summary([[t('Total facturé','Total invoiced'),cash(billed(j))],[t('Paiements','Payments'),cash(totalPaid(j))],[t('Solde facturé','Outstanding balance'),cash(j.due)]])+
   '<div class="actions">'+tag(mode)+' '+pay+'</div></section>'
 }).join('');
 show(t('État de compte · ','Account statement · ')+s.name,'<div class="actions">'+btn(t('Actualiser','Refresh'),'myAccount')+btn(t('Imprimer','Print'),'print')+btn(t('Déconnexion','Sign out'),'clientLogout')+'</div>'+
  '<h3>'+t('Solde facturé · ','Outstanding balance · ')+cash(sum(s.entries,'due'))+'</h3>'+(rows||empty(t('Aucune facture disponible.','No invoices available.'))),true)
}
async function clientLogin(a,obj,f){
 if(busy)return;busy=true;
 try{
  if(a==='client.confirm')obj.code=accountLinks.get(f);
  const {result}=await call('account.'+a.split('.')[1],obj);
  if(a==='client.register'||a==='client.resend'){
   const {t}=clientFormats((obj.language||catalogLocale)==='en');
   show(t('Demande reçue','Request received'),'<p>'+(result.automatic?
    t('Si votre adresse est en attente de confirmation, vérifiez vos courriels et vos pourriels. Ouvrez le dernier lien reçu dans les 24 h pour créer votre mot de passe. Un compte déjà activé garde son accès.','If your email needs confirmation, check your inbox and spam folder. Open the latest link within 24 hours to set your password. Existing accounts keep their access.'):
    t('Le comptoir vous remettra un code après vérification.','Our team will provide a code after verification.'))+'</p><div class="actions">'+
    (result.automatic?btn(t('Renvoyer le lien','Resend link'),'clientGate','resend'):'')+btn(t('Fermer','Close'),'close')+'</div>');
  }else{
   accountLinks.delete(f);
   await clientStatement()
  }
 }finally{busy=false}
}
function statementItem(id){return statement.entries.find(x=>x.id==id)}
function confirmInvoice(id){
 const j=statementItem(id),{t,cash}=clientFormats(statement.language==='en');
 confirmBox(t('Régler le solde facturé','Pay invoice balance'),'L-'+id+' · '+cash(j.due)+' · '+(j.mode==='production'?t('Paiement réel en CAD sur la page sécurisée de Square.','Real payment in CAD on Square’s secure checkout page.'):t('Simulation sans débit réel.','Simulation with no real charge.')),'doPayInvoice',id,j.mode==='simulation'?t('Simuler','Simulate'):t('Continuer avec Square','Continue with Square'))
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
