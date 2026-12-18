'use strict';
const addressNames=['street','city','province','postal'];
function pastedAddress(value){
 // Split from the end, so apartment numbers and commas in the street survive.
 const parts=value.trim().replace(/[\r\n]+/g,', ').split(/\s*,\s*/).filter(Boolean);
 if(/^(?:Canada|United States(?: of America)?|États-Unis|USA|US)$/i.test(parts.at(-1)))parts.pop();
 const last=parts.pop()||'';
 const match=last.match(/^(?:(.+?)\s+)?([A-Z]\d[A-Z]\s?\d[A-Z]\d|\d{5}(?:-\d{4})?)$/i);
 if(!match)return null;
 const region=match[1]||parts.pop()||'';
 let city=parts.pop()||'',province=region;
 // Google Maps sometimes returns "Ottawa ON K1A 0B1" with no comma before ON.
 const combined=region.match(/^(.+)\s+([A-Z]{2})$/i);
 if(combined){if(city)parts.push(city);city=combined[1];province=combined[2]}
 const street=parts.join(', '),postal=match[2].toUpperCase().replace(/^([A-Z]\d[A-Z])\s?(\d[A-Z]\d)$/,'$1 $2');
 if(!street||!city||!province||province.length>35||city.length>50||/\d/.test(province))return null;
 return {street,city,province,postal}
}
function savedAddress(c){
 if('street' in c)return c;
 const raw=c.address||'',parts=pastedAddress(raw);
 // Only split a legacy line when it round-trips exactly. Never destroy a unit or other free text.
 return parts&&[parts.street,parts.city,parts.province+' '+parts.postal].join(', ')===raw?parts:{street:raw}
}
function mapSearchUrl(text){
 return 'https://www.google.com/maps/search/?api=1&query='+encodeURIComponent(text.trim())
}
function contactFields(c,online){
 const t=catalogText;
 const at=savedAddress(c),auto=document.body.dataset.places==='1',required=online?'required ':'';
 const details=input(t('Nom ou entreprise','Name or company'),'name',c.name,'text','required maxlength="100" autocomplete="name"')+
   fields(input(t('Courriel','Email'),'email',c.email,'email',required+'maxlength="150" autocomplete="email"')+
   input(t('Téléphone (facultatif)','Phone (optional)'),'phone',c.phone,'tel','maxlength="24" autocomplete="tel"'));
 const guide=catalogLocale==='en'?(auto?'Your search is sent to Google. Choose a suggestion or enter the address manually. <a href="https://maps.google.com/help/terms_maps/" target="_blank" rel="noopener noreferrer">Terms</a> · <a href="https://policies.google.com/privacy" target="_blank" rel="noopener noreferrer">Privacy</a>':'Enter a street and open Google Maps. Copy the full address including the postal code, then paste it here to fill the fields.'):auto?'Votre recherche est transmise à Google. Choisissez une suggestion ou saisissez l’adresse manuellement. <a href="https://maps.google.com/help/terms_maps/" target="_blank" rel="noopener noreferrer">Conditions</a> · <a href="https://policies.google.com/privacy" target="_blank" rel="noopener noreferrer">Confidentialité</a>':
   'Entrez une rue et ouvrez Google Maps. Copiez l’adresse complète avec le code postal, puis collez-la ici pour remplir les champs.';
 const lookup='<section class="addressLookup"><label for="addressSearch">'+t('Rechercher une adresse (facultatif)','Look up an address (optional)')+'</label>'+
   '<div class="addressTools"><input id="addressSearch" type="search" autocomplete="off" maxlength="240" aria-describedby="addressGuide" placeholder="'+t('Numéro, rue ou adresse complète','Street or full address')+'" '+
   (auto?'role="combobox" aria-autocomplete="list" aria-controls="addressOptions" aria-expanded="false"':'')+'>'+
   '<a class="btn openMaps" target="_blank" rel="noopener noreferrer" aria-label="'+t('Rechercher dans Google Maps (nouvel onglet)','Search in Google Maps (new tab)')+'" href="https://www.google.com/maps">'+icon('external-link',16)+'Google Maps</a></div>'+
   '<div class="addressMatches" hidden><div id="addressOptions" role="listbox" aria-label="'+t('Suggestions d’adresse','Address suggestions')+'"></div><span class="mapsCredit" translate="no">Google Maps</span></div>'+
   '<p class="hint" id="addressGuide">'+guide+'</p><button type="button" class="btn applyAddress" hidden>'+t('Remplir les champs','Fill address fields')+'</button>'+
   '<p class="addressFeedback" role="status" aria-live="polite"></p></section>';
 return languageField(c,online)+details+lookup+fields(
   input(t('Numéro et rue, appartement si applicable','Street number, street and unit if applicable'),'street',at.street,'text',required+'autocomplete="street-address" maxlength="'+(online?90:200)+'"')+
   input(t('Ville','City'),'city',at.city,'text',required+'autocomplete="address-level2" maxlength="50"')+
   input(t('Province ou État','Province or state'),'province',at.province,'text',required+'autocomplete="address-level1" maxlength="35"')+
   input(t('Code postal','Postal code'),'postal',at.postal,'text',required+'autocomplete="postal-code" maxlength="15" autocapitalize="characters"'))
}
function bindAddressSearch(formEl){
 const t=catalogText;
 const get=s=>$(s,formEl),find=get('#addressSearch'),link=get('.openMaps'),box=get('.addressMatches'),list=get('#addressOptions');
 const note=get('.addressFeedback'),applyBtn=get('.applyAddress'),entries=formEl.elements;
 const auto=find.hasAttribute('role');
 let timer,seq=0,session='',items=[],current=-1,blocked=false;
 const refreshLink=()=>{
   const text=find.value.trim()||contactLine(entries);
   link.href=text?mapSearchUrl(text):'https://www.google.com/maps'
 };
 function closeOptions(){
   clearTimeout(timer);seq++;items=[];current=-1;box.hidden=true;list.replaceChildren();
   if(auto){find.setAttribute('aria-expanded','false');find.removeAttribute('aria-activedescendant')}
 }
 function complete(parts){
   closeOptions();session='';
   if(!parts||addressNames.some(k=>typeof parts[k]!=='string'||parts[k].length>entries[k].maxLength)){
     note.textContent=t('Adresse non reconnue. Remplissez les champs ci-dessous.','Unrecognized address. Complete the fields below.');return
   }
   for(const key of addressNames)entries[key].value=parts[key];
   find.value='';applyBtn.hidden=true;refreshLink();updateHandoff(formEl);
   const missing=addressNames.find(k=>!parts[k]);
   note.textContent=missing?t('Adresse partielle. Complétez les renseignements manquants.','Partial address. Complete the missing fields.'):t('Adresse ajoutée. Vérifiez les champs et ajoutez le numéro d’appartement au besoin.','Check the address and add the unit number if applicable.');
   if(missing)entries[missing].focus()
 }
 const fallback=()=>{
   blocked=true;closeOptions();session='';
   note.textContent=t('Suggestions indisponibles. Ouvrez Google Maps et collez l’adresse complète ici ou saisissez-la ci-dessous.','Suggestions unavailable. Paste the full address from Google Maps or enter it below.')
 };
 async function choose(i){
   const item=items[i];if(!item)return;
   closeOptions();const id=seq,token=session;session='';note.textContent=t('Lecture de l’adresse…','Reading address…');
   try{
     const reply=await call('places.details',{session:token,place:item.place,signature:item.signature});
     if(id===seq&&find.isConnected)complete(reply.result)
   }catch{if(id===seq&&find.isConnected)fallback()}
 }
 function highlight(i){
   current=i;
   Array.from(list.children).forEach((x,n)=>x.setAttribute('aria-selected',String(i===n)));
   find.setAttribute('aria-activedescendant',list.children[i].id);
   list.children[i].scrollIntoView({block:'nearest'})
 }
 async function suggest(text,id){
   if(id!==seq||!find.isConnected||document.activeElement!==find)return;
   try{
     session||=crypto.randomUUID();
     const {result}=await call('places.suggest',{query:text,session});
     if(id!==seq||!find.isConnected||document.activeElement!==find)return;
     items=result;
     if(!items.length){note.textContent=t('Aucun résultat. Précisez la ville ou entrez l’adresse manuellement.','No results. Add the city or enter the address manually.');return}
     items.forEach((item,i)=>{
       const option=document.createElement('div');option.id='addrOpt'+i;option.setAttribute('role','option');
       option.setAttribute('aria-selected','false');option.textContent=item.text;
       option.addEventListener('mousedown',e=>e.preventDefault());
       option.addEventListener('click',()=>choose(i));list.append(option)
     });
     box.hidden=false;find.setAttribute('aria-expanded','true');note.textContent=t('Sélectionnez une adresse dans la liste.','Select an address from the list.')
   }catch{if(id===seq&&find.isConnected)fallback()}
 }
 function search(e){
   closeOptions();note.textContent='';refreshLink();
   const text=find.value.trim(),parts=pastedAddress(text);
   applyBtn.hidden=!parts;
   if(parts){
     if(addressNames.every(k=>!entries[k].value.trim()))complete(parts);
     else note.textContent=t('Vérifiez l’adresse, puis choisissez « Remplir les champs » pour remplacer les valeurs actuelles.','Check the address and select “Fill address fields” to replace the current values.');
     return
   }
   if(!text){session='';return}
   if(e.inputType==='insertFromPaste')note.textContent=t('Pour le remplissage, incluez la rue, la ville, la province et le code postal.','Include the street, city, province and postal code.');
   if(!auto||blocked||text.length<4||text.length>160||e.isComposing)return;
   const id=seq;timer=setTimeout(()=>suggest(text,id),360)
 }
 find.addEventListener('paste',e=>{
   const text=e.clipboardData?.getData('text/plain');
   if(!text||text.length>240||!pastedAddress(text))return;
   e.preventDefault();
   find.value=text.trim().replace(/[\r\n]+/g,', ');
   search({inputType:'insertFromPaste'})
 });
 find.addEventListener('input',search);
 find.addEventListener('keydown',e=>{
   if(e.key==='Escape'&&!box.hidden){e.preventDefault();e.stopPropagation();closeOptions();note.textContent='';return}
   if(e.key==='Enter'){
     e.preventDefault();
     if(!applyBtn.hidden)applyBtn.click();
     else if(items.length)choose(Math.max(0,current));
     else if(find.value.trim()&&(!auto||blocked))link.click();
     return
   }
   if(!items.length||!['ArrowDown','ArrowUp'].includes(e.key))return;
   e.preventDefault();highlight(e.key==='ArrowDown'?(current+1)%items.length:current<=0?items.length-1:current-1)
 });
 applyBtn.addEventListener('click',()=>complete(pastedAddress(find.value)));
 formEl.addEventListener('focusin',e=>{if(e.target!==find){closeOptions();note.textContent=''}});
 formEl.addEventListener('submit',e=>{
   if(find.value.trim()&&(!applyBtn.hidden||!entries.street.value.trim())){
     e.preventDefault();e.stopPropagation();find.focus();
     note.textContent=!applyBtn.hidden?t('Choisissez « Remplir les champs » ou effacez la recherche pour conserver l’adresse actuelle.','Select “Fill address fields” or clear the search to keep the current address.'):
       t('Complétez les champs d’adresse ou effacez la recherche. Le texte de recherche ne fait pas partie de la fiche.','Fill in the address fields or clear the search. The search text is not saved.')
   }
 });
 for(const key of addressNames)entries[key].addEventListener('input',e=>{
   if(key==='street'&&e.inputType==='insertFromPaste'&&addressNames.slice(1).every(k=>!entries[k].value.trim())){
     const parts=pastedAddress(entries.street.value);if(parts){complete(parts);return}
   }
   refreshLink()
 });
 refreshLink()
}
async function placesSettings(target=null,op='info',options={}){
 if(busy)return;
 busy=true;
 try{
   if(target===null){
     const owners=(await call('access.list')).result.people.filter(p=>p.company&&!p.employee);
     show('Adresses Google','<p>La recherche dans Google Maps et le remplissage par collage sont disponibles sans clé. Choisissez un espace pour gérer ses suggestions automatiques.</p>'+
       '<div class="actions">'+btn('Site principal','placesTarget','')+btn('Démo privée','placesTarget','demo')+
       owners.map(p=>btn(p.name,'placesTarget',p.company)).join('')+'</div>');
     placesSettings.names=Object.fromEntries(owners.map(p=>[p.company,p.name]));
     return
   }
   const r=(await call('places.'+op,{...options,target})).result;
   if(!target)document.body.dataset.places=r.enabled?'1':'0';
   const scope=target==='demo'?'Démo privée':target?placesSettings.names[target]:'Site principal';
   show('Adresses Google · '+scope,tag(r.enabled?'Suggestions activées':'Recherche sans clé',r.enabled?'green':'blue')+
    '<p>La clé s’applique seulement aux fiches clients et au catalogue de cet espace. Les suggestions utilisent Places API (New) et peuvent entraîner des frais Google. Chaque suggestion demandée et chaque sélection compte dans la limite.</p>'+
    form('placesSave','<input type="hidden" name="revision" value="'+esc(r.revision)+'">'+
      input(r.enabled?'Nouvelle clé (facultatif)':'Clé serveur Google Places','key','','password','autocomplete="new-password" maxlength="160" '+(r.enabled?'':'required'))+
      input('Limite de requêtes par jour','limit',r.limit,'number','min="1" max="10000" step="1" required')+
      '<p class="hint">La clé reste chiffrée sur le serveur. Limitez-la à Places API (New) et à l’adresse IP du serveur. Actualisez les formulaires déjà ouverts après toute modification.</p>',
      r.enabled?'Enregistrer':'Activer les suggestions',target)+
    '<div class="actions">'+btn('Changer d’espace','placesSettings')+(r.enabled?btn('Retirer la clé','placesClear',target+':'+r.revision,'','danger'):'')+'</div>')
 }finally{busy=false}
}
function contactLine(e){
 return [e.street.value.trim(),e.city.value.trim(),[e.province.value.trim(),e.postal.value.trim()].filter(Boolean).join(' ')].filter(Boolean).join(', ')
}
if(typeof module!=='undefined')module.exports={pastedAddress,savedAddress,mapSearchUrl,contactLine};
