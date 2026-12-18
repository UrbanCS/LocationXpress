'use strict';
const canMail=()=>allowed('customers')&&allowed('links');
const mailStatuses={queued:'En attente',uncertain:'Transmission à vérifier',transmitted:'Transmis au service',failed:'Échec de transmission',simulated:'Simulé',skipped:'Exclu avant envoi'};
function mailCounts(m){
 return Object.entries(m.counts).map(([status,count])=>tag(count+' · '+mailStatuses[status],['failed','uncertain'].includes(status)?'red':status==='transmitted'?'green':'blue')).join(' ')
}
function mailVersions(m){
 return ['','En'].filter(k=>m['subject'+k]).map(k=>'<div class="mailPreview"><small>'+languageNames[k?'en':'fr']+'</small><b>'+esc(m['subject'+k])+'</b><p class="pre">'+esc(m['body'+k])+'</p></div>').join('')
}
function mailHistory(){
 if(!canMail())return '';
 const list=values(data.mailings).reverse();
 if(!list.length&&!values(data.groups).some(g=>g.mailing))return '';
 return section('Courriels de groupe','mail',list.length?table(list.map(m=>row('mailLog',m.id,[esc(m.subject||m.subjectEn),esc(values(m.groups).join(', ')),date(m.at,true),Object.keys(m.targets).length,mailCounts(m)])),['Objet','Groupes','Date','Destinataires','Statut']):empty('Aucun courriel de groupe.'),btn('Groupes et envois','groups'))
}
function mailLog(id){
 const m=data.mailings[id];
 show('Courriel de groupe',mailCounts(m)+
  summary([['Groupes',values(m.groups).join(', ')],['Date',date(m.at,true)]])+
  mailVersions(m)+'<h3>Destinataires</h3><div class="pickList">'+
  Object.entries(m.targets).map(([email,status])=>'<div class="extraRow"><span>'+esc(email)+' · '+languageNames[m.languages?.[email]||'fr']+'</span>'+tag(mailStatuses[status])+'</div>').join('')+'</div>'+
  '<p class="hint">Un statut de transmission confirme la prise en charge par le service de courriel. La réception en boîte de courriel reste à vérifier.</p>'+
  (m.counts.queued?'<p>Les envois en attente sont traités par la tâche planifiée. Actualisez les communications pour en suivre la progression.</p>':'')+
  '<div class="actions">'+btn('Communications','page','messages')+btn('Fermer','close')+'</div>',true)
}
function composeMail(id,draft={}){
 const choices=values(data.groups).filter(g=>g.mailing),selected=draft.groups||[+id];
 const enabled=!demo&&data.deliveryModes.email==='client';
 show('Rédiger un courriel',form('mailDraft',
  '<fieldset class="mailChoices"><legend>Groupes d’envoi</legend>'+choices.map(g=>'<label class="check"><input type="checkbox" name="groups" value="'+g.id+'" '+(selected.includes(g.id)?'checked':'')+'>'+esc(g.name)+' · '+g.members.length+' membre'+(g.members.length>1?'s':'')+'</label>').join('')+'</fieldset>'+
  '<p class="hint">Chaque adresse autorisée recevra un seul courriel individuel, même si elle appartient à plusieurs groupes.</p>'+
  '<p class="hint">Rédigez les versions nécessaires selon la langue des destinataires. Les textes ne sont pas traduits automatiquement.</p>'+
  input('Objet en français','subject',draft.subject||'','text','maxlength="140"')+
  '<label>Message en français<textarea rows="5" maxlength="6000" name="body" lang="fr-CA">'+esc(draft.body)+'</textarea></label>'+
  input('Objet en anglais','subjectEn',draft.subjectEn||'','text','maxlength="140" lang="en-CA"')+
  '<label>Message en anglais<textarea rows="5" maxlength="6000" name="bodyEn" lang="en-CA">'+esc(draft.bodyEn)+'</textarea></label>'+
  (enabled?select('Mode','mode',{simulation:'Simulation · aucun courriel envoyé',client:'Envoi réel aux clients'},draft.real?'client':'simulation'):
   '<p class="flowHint">Simulation uniquement. '+(demo?'La démo ne transmet aucun courriel.':'L’équipe doit d’abord activer le canal de courriel client dans Communications.')+'</p>'),
  'Vérifier le message et les destinataires'),true)
}
async function previewMail(f){
 if(busy)return;busy=true;
 try{
  const input=new FormData(f);
  const draft={groups:input.getAll('groups').map(Number),subject:input.get('subject'),body:input.get('body'),subjectEn:input.get('subjectEn'),bodyEn:input.get('bodyEn'),real:input.get('mode')==='client'};
  const m=(await call('mail.preview',draft)).result;
  if(!f.isConnected)return;
  const n=m.addresses.length;
  show('Vérifier le courriel',form('mailConfirm',
   tag(m.real?'Envoi réel':'Simulation · aucun envoi',m.real?'red':'blue')+
   summary([['Groupes',values(m.groups).join(', ')],['Membres distincts',m.members],['Adresses autorisées sans doublon',n]])+
   '<details class="mailChoices" open><summary>Destinataires ('+n+')</summary><div class="mailList">'+m.addresses.map(email=>esc(email)+' · '+languageNames[m.languages[email]]).join('<br>')+'</div></details>'+
   mailVersions(m)+'<div class="mailPreview"><small class="pre">'+esc(m.footer)+'</small><small>Lien individuel de désabonnement</small></div>'+
   btn('Modifier le message','reviseMail')+
   '<label class="check"><input type="checkbox" name="confirmed" required>'+ (m.real?'Je confirme le contenu et l’envoi réel à '+(n===1?'cette adresse autorisée.':'ces '+n+' adresses autorisées.'):'J’ai vérifié les destinataires de la simulation.')+'</label>',
   m.real?'Envoyer à '+n+' destinataire'+(n===1?'':'s'):'Simuler l’envoi'),true);
  const confirm=$('form',modal);confirm.draft=draft;confirm.fingerprint=m.confirm
 }finally{busy=false}
}
async function submitMail(f){
 await save('mail.send',{...f.draft,confirmed:f.elements.confirmed.checked,confirm:f.fingerprint},r=>mailLog(r.id),f.draft.real?'Consultez les statuts de transmission.':'Simulation terminée.')
}
function unsubscribePrompt(){
 show('Courriels de groupe / Group emails',form('unsubscribe','<p>Voulez-vous cesser de recevoir les courriels de groupe de '+esc(data.config.company)+' ? Les avis de location et de facturation restent inchangés.</p><p lang="en">Unsubscribe from group emails from '+esc(data.config.company)+'? Rental and billing notices will continue.</p>','Se désabonner / Unsubscribe'));
 $('form',modal).code=location.hash.split('/')[1]
}
async function unsubscribe(f){
 if(busy)return;busy=true;
 try{
  await call('mail.unsubscribe',{code:f.code});
  history.replaceState(null,'',publicURL);
  show('Désabonnement confirmé','<p>Vous ne recevrez plus les courriels de groupe de cette entreprise.</p><p lang="en">You have unsubscribed from group emails from this company.</p>'+btn('Fermer / Close','close'))
 }finally{busy=false}
}
