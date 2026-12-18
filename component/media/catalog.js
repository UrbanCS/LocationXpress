'use strict';
let inventoryOrder='asc';
function inventorySortField(id,order,original){
 return select('Trier par',id,{asc:'Nom · A à Z',desc:'Nom · Z à A',original},order,'id="'+id+'"')
}
function inventorySort(){
 return '<div class="inventorySort">'+inventorySortField('inventorySort',inventoryOrder,filter==='archives'?'Date d’archivage':'Ordre d’origine')+'</div>'
}
// Sort the displayed items only. Missing names stay last in both directions.
function orderedInventory(items,order,nameOf=p=>p.name){
 if(order==='original')return items;
 const direction=order==='desc'?-1:1;
 return items.slice().sort((a,b)=>{
  const left=(nameOf(a)||'').trim(),right=(nameOf(b)||'').trim();
  if(!left||!right)return Number(!left)-Number(!right);
  return direction*frenchNames.compare(left,right)
 })
}
function offCatalog(p){return !!(p.hidden||p.reviewLine)}
function archiveDate(p){
 return new Date(p.archivedAt*1000).toLocaleDateString('fr-CA',{timeZone:tz,day:'numeric',month:'short',year:'numeric'})
}
function inventoryFilters(){
 const tabs=[['','Inventaire actif',products.length],['internal','Hors catalogue',products.filter(offCatalog).length],['archives','Archives',archivedProducts.length]];
 return '<div class="actions inventoryTabs" role="group" aria-label="Vue de l’inventaire">'+tabs.map(([key,label,n])=>
  '<button class="btn '+(filter===key?'dark':'')+'" aria-pressed="'+(filter===key)+'" data-op="filter" data-arg="inventory/'+key+'">'+
  (key==='archives'?icon('inbox',17):'')+label+' ('+n+')</button>').join('')+'</div>'
}
function archiveList(){
 const list=orderedInventory(archivedProducts.filter(p=>matches(p.name,p.sku,p.cat,p.fr?.name,p.en?.name)),inventoryOrder);
 return toolbar('Inventaire / Outils',btn('Retour à l’inventaire','page','inventory','arrow-left'))+
  section('Équipements archivés','inbox',inventoryFilters()+
   (list.length?'<p class="hint">Ouvrez une fiche pour consulter ses détails'+(allowed('inventory')?' ou la restaurer':'')+'. Les contrats existants restent accessibles.</p>'+
     table(list.map(p=>row('archivedProduct',p.id,[
       '<span class="tool">'+pic(p)+'<span>'+esc(p.name)+'<small>'+esc(p.sku)+'</small></span></span>',
       esc(p.cat),archiveDate(p),p.stock+' unité'+(p.stock>1?'s':''),allowed('inventory')?'Restaurer…':'Consulter'
     ])),['Équipement','Catégorie','Archivé le','Parc locatif','Action']):
     empty(query?'Aucun équipement archivé ne correspond à la recherche.':'Aucun équipement archivé.')),inventorySort())
}
function wasPublic(p){return !offCatalog(p)&&(p.stock>0||!!p.source)}
function archiveControls(p){
 if(!p.id||!allowed('inventory'))return '';
 return '<div class="archiveBar actions">'+tag(offCatalog(p)?'Hors catalogue':wasPublic(p)?'Catalogue public':'Inventaire actif',offCatalog(p)?'blue':'')+
  btn('Archiver','askArchive',p.id,'inbox')+'</div>'
}
function archivePrompt(id,open){
 const p=data.products[id],body=$('.dialogbody',modal),bar=$('.archiveBar',body),form=$('form',body);
 if(!allowed('inventory')||!p||p.archivedAt||!bar||!form)return;
 form.hidden=bar.hidden=open;
 $('.archiveConfirm',body)?.remove();
 $('.dialoghead h2',modal).textContent=open?'Archiver cet équipement ?':'Modifier l’équipement';
 $('.error',body).textContent='';
 if(!open){$('button',bar).focus();return}
 const current=[...active,...booked].filter(j=>j.lines.some(l=>l.pid===+id));
 body.insertAdjacentHTML('beforeend','<div class="archiveConfirm"><div class="tool">'+pic(p)+'<strong>'+esc(p.name)+' · '+esc(p.sku)+'</strong></div>'+
   '<p>La fiche quittera l’inventaire actif'+(wasPublic(p)?' et le catalogue public':'')+'. Elle ne sera plus proposée pour de nouvelles locations, réservations ou ventes.</p>'+
   (current.length?'<p class="flowHint">Les engagements en cours restent valides pour '+current.length+' dossier'+(current.length>1?'s':'')+'. Vous pourrez honorer les réservations et enregistrer les retours.</p>':'')+
   '<p>Les contrats et factures sont conservés. Vous pourrez restaurer la fiche dans <b>Archives</b>.</p>'+
   '<p class="hint">Les modifications non enregistrées de cette fiche seront perdues.</p>'+
   '<div class="actions">'+btn('Annuler','cancelArchive',id)+primary('Confirmer l’archivage','doArchive',id,'inbox')+'</div></div>');
 modal.scrollTop=0;$('[data-op="cancelArchive"]',body).focus()
}
function archivedProduct(id){
 const p=data.products[id];
 if(!p?.archivedAt)return;
 show('Équipement archivé','<div class="tool">'+pic(p)+'<strong>'+esc(p.name)+'</strong></div>'+
   summary([['Code',p.sku],['Catégorie',p.cat],['Archivé le',archiveDate(p)],['Unités de location',p.stock],['En entretien',p.service],['Tarif',rentalOffer(p)]])+
   (allowed('inventory')?'<p class="flowHint">'+(wasPublic(p)?'La restauration remettra cet équipement dans l’inventaire actif et le catalogue public.':'La restauration remettra cet équipement dans l’inventaire actif. Il restera hors du catalogue public.')+'</p>'+
    '<div class="actions">'+btn('Annuler','close')+primary('Restaurer','doRestore',id,'rotate-ccw')+'</div>':''))
}
const terms={day:'24 h',week:'7 jours',ten:'jour · 10 jours minimum'};
let catalogLocale='fr',bilingual=false,watchLanguage;
const catalogText=(fr,en)=>catalogLocale==='en'?en:fr;
function catalogProduct(p){
 const text=p?.[catalogLocale];
 if(!text)return p;
 const {name,cat=p.cat,details,source=p.source}=text;
 return {...p,name,cat,details,source}
}
function catalogLocaleFrom(url,lang){
 const params=new URL(url).searchParams;
 for(const value of [params.get('catalogLang'),params.get('lang'),lang]){
  const code=value?.toLowerCase().split('-')[0];
  if(code==='fr'||code==='en')return code
 }
 return 'fr'
}
function prepareCatalog(){
 if(admin||data.job||!products.some(p=>p.fr||p.en)){
  watchLanguage?.disconnect();watchLanguage=null;bilingual=false;catalogLocale='fr';return
 }
 if(bilingual)return;
 bilingual=true;
 const root=document.documentElement;
 catalogLocale=catalogLocaleFrom(location.href,root.lang);
 // GPTranslate may change the page language after the asynchronous catalogue load.
 watchLanguage=new MutationObserver(()=>{
  const language=root.lang.toLowerCase().split('-')[0];
  if(language!==catalogLocale)chooseCatalogLanguage(language,false)
 });
 watchLanguage.observe(root,{attributes:true,attributeFilter:['lang']})
}
function chooseCatalogLanguage(next,focus=true){
 if(!bilingual||!['fr','en'].includes(next)||next===catalogLocale)return;
 const filtered=category?products.filter(p=>catalogProduct(p).cat===category):[];
 catalogLocale=next;
 const choices=new Set(filtered.map(p=>catalogProduct(p).cat));
 category=choices.size===1?[...choices][0]:'';
 const url=new URL(location.href);
 url.searchParams.set('catalogLang',next);
 history.replaceState(history.state,'',url);
 const openProduct=modal.open&&$('[data-catalog-product]',modal)?.dataset.catalogProduct;
 renderPublic();
 if(openProduct)productInfo(openProduct);
 if(focus)$('#catalogLanguage [aria-pressed="true"]')?.focus({preventScroll:true})
}
function catalogLanguageControl(){
 if(!bilingual)return '';
 return '<div id="catalogLanguage" class="notranslate" translate="no" role="group" aria-label="Langue du catalogue / Catalogue language">'+
  Object.entries(languageNames).map(([code,label])=>'<button type="button" lang="'+code+'" data-op="catalogLanguage" data-arg="'+code+'" aria-pressed="'+(code===catalogLocale)+'">'+label+'</button>').join('')+'</div>'
}
const rentalOffer=p=>{
 if(catalogLocale==='en'){
  const cash=n=>(n/100).toLocaleString('en-CA',{style:'currency',currency:'CAD'});
  return p.offer?'From '+cash(p.offer)+' / '+({day:'24 h',week:'7 days',ten:'day · 10-day minimum'})[p.term]:p.day?cash(p.day)+' / day':'On request'
 }
 return p.offer?'À partir de '+money(p.offer)+' / '+terms[p.term]:p.day?money(p.day)+' / jour':'Sur demande'
};
function catalogAvailability(p){
 if(catalogLocale==='en')return p.free>0?p.free+(p.free===1?' unit available':' units available'):'Availability on request';
 return p.free>0?(p.free===1?'1 unité disponible':p.free+' unités disponibles'):'Disponibilité sur demande'
}
function priceForPeriod(p,span){
 if(!(span>0)||p.term==='ten'&&span<240)return null;
 const hours=span%24;
 let days=Math.floor(span/24);
 if(p.half&&p.day&&p.week&&p.month){
  return rentalPrice(p,days+(hours>4?1:0),hours>0&&hours<=4?1:0)
 }
 if(hours!==0&&(hours!==4||!p.half))return null;
 let amount=hours?p.half:0;
 for(const [length,key] of [[28,'month'],[7,'week'],[1,'day']]){
  if(!p[key])continue;
  amount+=Math.floor(days/length)*p[key];
  days%=length
 }
 return days||!amount?null:amount
}
function periodHint(p){
 const labels=[[p.half,'4 h'],[p.day,'1 jour'],[p.week,'7 jours'],[p.month,'28 jours']];
 const periods=labels.filter(([value])=>value>0).map(([,label])=>label).join(', ');
 return 'Périodes tarifées · '+periods+(p.term==='ten'?' · minimum 10 jours':'')
}
function descriptionEditor(p){
 return (p.source?'<p>'+sourceLink(p)+' · '+esc(rentalOffer(p))+'</p>'+select('Durée du prix de départ','term',terms,p.term)+
  '<p class="hint">Seules les durées tarifées sont proposées. Laissez à zéro les tarifs inconnus. Le prix publié de la journée ou de la semaine est obligatoire.</p>':'')+
  (!p.reviewLine?'<label class="check"><input name="hidden" type="checkbox" '+(p.hidden?'checked':'')+'> Garder hors catalogue public</label>':'')+
  '<details class="extras"><summary>Accessoires optionnels ('+(p.accessories||[]).filter(id=>!data.products[id]?.archivedAt).length+')</summary>'+
  input('Rechercher un accessoire','extraSearch','','search')+'<div class="pickList">'+products.filter(x=>x.id!==p.id).map(x=>
   '<label class="check"><input type="checkbox" name="accessories" value="'+x.id+'" '+(p.accessories?.includes(x.id)?'checked':'')+'>'+esc(x.name+' · '+x.sku)+(x.hidden||x.reviewLine?' · Interne':'')+'</label>').join('')+'</div></details>'
}
document.addEventListener('input',e=>{
 if(e.target.name==='extraSearch')for(const x of $$('.extras .check',modal))x.hidden=!fold(x.textContent).includes(fold(e.target.value));
});
function sourceLink(p){
 return p.source?'<a class="loginlink" href="'+esc(p.source)+'" target="_blank" rel="noopener noreferrer">'+catalogText('Fiche originale','Original listing')+'</a>':''
}
function catalogCards(){
 const t=catalogText;
 const matchesList=products.filter(p=>(!category||category===catalogProduct(p).cat)&&
  (!query||matches(p.cat,p.sku,p.name,descriptionText(p.details),p.fr?.name,p.fr?.cat,descriptionText(p.fr?.details),p.en?.name,descriptionText(p.en?.details)))).map(catalogProduct);
 $('.cataloggrid').innerHTML=matchesList.map(p=>'<article class="card">'+
  '<button class="cardInfo" data-op="productInfo" data-arg="'+p.id+'">'+pic(p)+'<small>'+esc(p.cat)+'</small><h2>'+esc(p.name)+'</h2>'+
  '<strong class="offer">'+esc(rentalOffer(p))+'</strong><span>'+catalogAvailability(p)+t(' · Voir la fiche',' · View details')+'</span></button>'+
  (selection.has(p.id)?btn(t('Sélectionné · Retirer','Selected · Remove'),'pick',p.id,'check','chosen'):btn(t('Ajouter à ma demande','Add to request'),'pick',p.id,'plus'))+'</article>').join('')||empty(t('Aucun équipement trouvé.','No equipment found.'))
}
function productInfo(id){
 const p=catalogProduct(data.products[id]),t=catalogText;
 const extras=(p.accessories||[]).map(k=>catalogProduct(data.products[k])).filter(Boolean);
 show(p.name,'<div class="notranslate" translate="no" data-catalog-product="'+p.id+'"><div class="modelIntro">'+catalogGallery(p)+'<div><p>'+esc(p.cat)+'</p><strong class="offer">'+esc(rentalOffer(p))+'</strong><p>'+catalogAvailability(p)+'</p><p>'+sourceLink(p)+'</p></div></div>'+
  '<div class="actions">'+(selection.has(p.id)?btn(t('Retirer de ma demande','Remove from request'),'pick',p.id):primary(t('Ajouter à ma demande','Add to request'),'pick',p.id))+'</div>'+
  (extras.length?'<h3>'+t('Accessoires optionnels','Optional accessories')+'</h3>'+extras.map(x=>'<div class="extraRow">'+pic(x)+'<span>'+esc(x.name)+'<small>'+esc(rentalOffer(x))+'</small></span>'+btn(selection.has(x.id)?t('Retirer','Remove'):t('Ajouter','Add'),'extraPick',x.id+':'+id)+'</div>').join(''):'')+
  descriptionHTML(p.details)+'</div>',true)
}
function orderExtras(f){
 const pids=readOrder().lines.map(l=>l.pid);
 const items=[...new Set(pids.flatMap(id=>data.products[id]?.accessories||[]))].filter(k=>!pids.includes(k)).map(k=>data.products[k]).filter(p=>p&&!p.archivedAt&&(f.dataset.state==='sale'?p.saleStock:p.stock));
 $('#orderExtras',f).innerHTML=items.length?'<h3>Accessoires optionnels</h3><div class="actions">'+items.map(p=>btn(p.name,'addExtra',p.id,'plus')).join('')+'</div>':''
}
let catalogBatch;
async function catalogFile(){
 const list=(await call('access.list')).result.people.filter(p=>p.company&&!p.employee);
 show('Importer le catalogue J. Connelly',form('catalogFile',select('Destination','target',{'':'Site principal',...Object.fromEntries(list.map(p=>[p.login,p.name]))},'')+
  input('Fichier du catalogue','file','','file','accept=".json" required')+'<label class="check"><input type="checkbox" name="hideExamples" checked> Garder les six exemples à l’interne</label>','Vérifier avant publication'))
}
async function catalogPreview(obj){
 const rows=JSON.parse(await obj.file.text());
 catalogBatch={rows,target:obj.target,hideExamples:!!obj.hideExamples};
 const r=(await call('catalog.preview',catalogBatch)).result;
 catalogBatch.confirm=r.hash;
 show('Vérifier le catalogue',summary([['Destination',obj.target?r.company:'Site principal'],['Ajouts',r.added],['Déjà présents',r.existing],['Tarifs 24 h',r.terms.day],['Tarifs à la semaine',r.terms.week],['Minimum 10 jours',r.terms.ten],['Conservés à l’interne',r.hidden.join(', ')||'Aucun']])+
  '<p>Les articles seront visibles sur demande, sans quantité inventée. Les fiches existantes sont conservées.</p>'+primary('Publier ce catalogue','publishCatalog','','upload'))
}
async function publishCatalog(){
 if(busy)return;busy=true;
 try{
  const r=(await call('catalog.publish',catalogBatch)).result;
  catalogBatch=null;
  apply((await call('read')).data);render();
  show('Catalogue enregistré','<p>'+r.added+' fiches ajoutées · '+r.existing+' déjà présentes.</p>'+btn('Terminé','close'))
 }finally{busy=false}
}
