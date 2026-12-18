'use strict';
function handoffFields(record={},publicForm=false){
 const t=catalogText;
 const mode=record.handoff||(record.delivery?'delivery':'pickup');
 const choice=record.destination||(record.delivery?'other':'customer');
 const option=(value,name)=>'<label><input type="radio" name="handoff" value="'+value+'" '+(mode===value?'checked':'')+' required><span>'+name+'</span></label>';
 return '<fieldset class="handoff"><legend>'+t('Mode de remise','Pickup or delivery')+'</legend><div class="handoffOptions">'+option('pickup',t('Ramassage au comptoir','Pickup at the counter'))+option('delivery',t('Livraison','Delivery'))+'</div>'+
  '<div class="deliveryOptions">'+select(t('Lieu de livraison','Delivery location'),'destination',{customer:publicForm?t('Mon adresse','My address'):'Adresse du client',other:t('Autre adresse','Other address')},choice)+
  '<div class="clientAddress"></div><div class="otherAddress">'+input(t('Adresse complète de livraison','Full delivery address'),'delivery',choice==='other'?record.delivery:'','text','maxlength="200" placeholder="'+t('Rue, ville, province et code postal','Street, city, province and postal code')+'"')+'</div>'+
  (publicForm?'':input('Camion et chauffeur (facultatif)','driver',record.driver,'text','maxlength="80"'))+'</div></fieldset>'
}
function updateHandoff(f){
 if(!f?.elements.handoff)return;
 const e=f.elements,delivery=e.handoff.value==='delivery',other=e.destination.value==='other';
 const online=f.dataset.task==='inquiry';
 const cid=e.cid?.value.slice(1)||f.dataset.customer;
 const newContact=f.dataset.task==='reviewReserve' && e.cid.value==='new';
 const address=online||newContact?contactLine(e):customer(cid)?.address;
 const preview=$('.clientAddress',f);
 $('.deliveryOptions',f).hidden=!delivery;
 e.destination.disabled=!delivery;
 if(e.driver)e.driver.disabled=!delivery;
 $('.otherAddress',f).hidden=!other;
 e.delivery.disabled=!delivery||!other;e.delivery.required=delivery&&other;
 preview.hidden=other;
 preview.textContent=address||(online?catalogText('Votre adresse ci-dessus sera utilisée.','We will use the address above.'):cid?'Adresse absente. Choisissez « Autre adresse » ou complétez la fiche client.':'Sélectionnez le client pour afficher son adresse.');
 preview.classList.toggle('danger',!online&&!!cid&&!address);
 e.destination.setCustomValidity(delivery&&!other&&cid&&!address?'Indiquez une autre adresse ou complétez la fiche client.':'');
 if(online){
  const custom=e.period.value==='custom';
  e.days.disabled=!custom;e.days.required=custom;e.days.closest('label').hidden=!custom;
  $('#pickupLabel',f).textContent=delivery?catalogText('Date de livraison souhaitée','Preferred delivery date'):catalogText('Date de ramassage souhaitée','Preferred pickup date')
 }
}
function handoffText(r){
 return r.handoff==='delivery'||!r.handoff&&r.delivery?'Livraison · '+(r.delivery||'Adresse à confirmer'):'Ramassage au comptoir'
}
function scheduleInquiry(){
 const t=catalogText;
 return handoffFields({},true)+fields(input('<span id="pickupLabel">'+t('Date de ramassage souhaitée','Preferred pickup date')+'</span>','pickupDate','','date','required min="'+day(data.now)+'"')+
  input(t('Heure souhaitée (Toronto)','Preferred time (Toronto)'),'pickupTime','08:00','time','required')+
  select(t('Durée souhaitée','Rental period'),'period',{'':t('Choisir une durée','Choose a duration'),half:t('Demi-journée (4 h)','Half day (4 h)'),day:t('1 journée','1 day'),week:t('1 semaine','1 week'),month:t('4 semaines (28 jours)','4 weeks (28 days)'),custom:t('Autre durée en jours','Custom number of days')},'','required')+
  input(t('Nombre de jours','Number of days'),'days',2,'number','min="1" max="1092" step="1"'))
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
