'use strict';
function handoffFields(record={},publicForm=false){
 const mode=record.handoff||(record.delivery?'delivery':'pickup');
 const choice=record.destination||(record.delivery?'other':'customer');
 const option=(value,name)=>'<label><input type="radio" name="handoff" value="'+value+'" '+(mode===value?'checked':'')+' required><span>'+name+'</span></label>';
 return '<fieldset class="handoff"><legend>Mode de remise</legend><div class="handoffOptions">'+option('pickup','Ramassage au comptoir')+option('delivery','Livraison')+'</div>'+
  '<div class="deliveryOptions">'+select('Lieu de livraison','destination',{customer:publicForm?'Mon adresse':'Adresse du client',other:'Autre adresse'},choice)+
  '<div class="clientAddress"></div><div class="otherAddress">'+input('Adresse complète de livraison','delivery',choice==='other'?record.delivery:'','text','maxlength="200" placeholder="Rue, ville, province et code postal"')+'</div>'+
  (publicForm?'':input('Camion et chauffeur (facultatif)','driver',record.driver,'text','maxlength="80"'))+'</div></fieldset>'
}
function updateHandoff(f){
 if(!f?.elements.handoff)return;
 const e=f.elements,delivery=e.handoff.value==='delivery',other=e.destination.value==='other';
 const online=f.dataset.task==='inquiry';
 const cid=e.cid?.value.slice(1)||f.dataset.customer;
 const address=online?[e.street.value,e.city.value,e.province.value,e.postal.value].filter(Boolean).join(', '):customer(cid)?.address;
 const preview=$('.clientAddress',f);
 $('.deliveryOptions',f).hidden=!delivery;
 e.destination.disabled=!delivery;
 if(e.driver)e.driver.disabled=!delivery;
 $('.otherAddress',f).hidden=!other;
 e.delivery.disabled=!delivery||!other;e.delivery.required=delivery&&other;
 preview.hidden=other;
 preview.textContent=address||(online?'Votre adresse ci-dessus sera utilisée.':cid?'Adresse absente. Choisissez « Autre adresse » ou complétez la fiche client.':'Sélectionnez le client pour afficher son adresse.');
 preview.classList.toggle('danger',!online&&!!cid&&!address);
 e.destination.setCustomValidity(delivery&&!other&&cid&&!address?'Indiquez une autre adresse ou complétez la fiche client.':'');
 if(online){
  const custom=e.period.value==='custom';
  e.days.disabled=!custom;e.days.required=custom;e.days.closest('label').hidden=!custom;
  $('#pickupLabel',f).textContent=delivery?'Date de livraison souhaitée':'Date de ramassage souhaitée'
 }
}
function handoffText(r){
 return r.handoff==='delivery'||!r.handoff&&r.delivery?'Livraison · '+(r.delivery||'Adresse à confirmer'):'Ramassage au comptoir'
}
function scheduleInquiry(){
 return fields(input('Numéro et rue, appartement si applicable','street','','text','required autocomplete="street-address" maxlength="90"')+
  input('Ville','city','','text','required autocomplete="address-level2" maxlength="50"')+
  input('Province ou État','province','','text','required autocomplete="address-level1" maxlength="35"')+
  input('Code postal','postal','','text','required autocomplete="postal-code" maxlength="15"'))+
  handoffFields({},true)+fields(input('<span id="pickupLabel">Date de ramassage souhaitée</span>','pickupDate','','date','required min="'+day(data.now)+'"')+
  input('Heure souhaitée (Toronto)','pickupTime','08:00','time','required')+
  select('Durée souhaitée','period',{'':'Choisir une durée',half:'Demi-journée (4 h)',day:'1 journée',week:'1 semaine',month:'4 semaines (28 jours)',custom:'Autre durée en jours'},'','required')+
  input('Nombre de jours','days',2,'number','min="1" max="1092" step="1"'))
}
function servicePanel(s){
 const dest=s.inbox||{},profile=s.invoiceProfile;
 const manager=area==='joomla';
 return '<div class="channel"><h3>Demandes du catalogue '+tag(dest.enabled?'Avis actifs':'Sans envoi',dest.enabled?'green':'')+'</h3>'+
   '<p>'+esc(dest.email||'Aucune adresse configurée')+'</p>'+
   '<p class="hint">Chaque demande reste dans le logiciel. L’avis contient le nom de l’espace et le numéro de demande.</p>'+
   (s.inboxTest?'<p>Essai transmis le '+date(s.inboxTest,true)+'</p>':'')+
   (manager?'<div class="actions">'+btn('Régler les avis du catalogue','inboxSettings')+(dest.enabled?btn('Tester l’avis du catalogue','inboxTest'):'')+'</div>':'')+
   '<h3>En-tête des factures</h3>'+(profile?brandLogo(profile)+'<p>'+esc([profile.company,profile.address,profile.phone,profile.email].join(' · '))+'</p>':'')+
   btn('Personnaliser les factures','invoiceProfile','','file-text')+'</div>'
}
function serviceDialog(op){
 const s=channelState,box=s.inbox||{};
 if(op==='inboxSettings')return channelForm('Demandes du catalogue','inbox',
  input('Adresse de réception','email',box.email,'email','maxlength="150"')+
  '<label class="check"><input type="checkbox" name="enabled" '+(box.enabled?'checked':'')+'> Envoyer un avis à chaque nouvelle demande</label>'+
  '<p class="hint">Les coordonnées et les adresses des clients restent dans le logiciel. La démo sans compte n’envoie aucun avis.</p>','Enregistrer le destinataire','email');
 if(op==='inboxTest')return channelForm('Avis fictif','inboxTest','<p>Envoyer un seul avis de test à '+esc(box.email)+' ? Aucun dossier ne sera créé.</p>','Envoyer un avis fictif','email');
 const c=s.invoiceProfile||{company:channelName()};
 channelForm('En-tête des factures','invoiceProfile',brandLogo(c)+
   input('Nom sur les factures','company',c.company,'text','required maxlength="80"')+
   input('Adresse du comptoir','address',c.address,'text','required maxlength="180"')+
   fields(input('Téléphone de facturation','phone',c.phone,'tel','required maxlength="32"')+
   input('Courriel de facturation','email',c.email,'email','required maxlength="150"'))+
   input('Logo PNG ou JPEG (1 Mo maximum)','image','','file','accept="image/png,image/jpeg"')+
   (c.logo?'<label class="check"><input name="remove" type="checkbox"> Retirer ce logo</label>':'')+
   '<p class="hint">Ces renseignements apparaîtront sur les factures'+(!channelTarget&&!company?' et dans la démo publique':'')+'. Ils ne changent pas la configuration de paiement.</p>','Enregistrer l’en-tête','email')
}
