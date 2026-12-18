'use strict';
const terms={day:'24 h',week:'7 jours',ten:'jour · 10 jours minimum'};
const rentalOffer=p=>p.offer?'À partir de '+money(p.offer)+' / '+terms[p.term]:p.day?money(p.day)+' / jour':'Sur demande';
function descriptionEditor(p){
 return (p.source?'<p>'+sourceLink(p)+' · '+esc(rentalOffer(p))+'</p>'+select('Durée du prix de départ','term',terms,p.term)+
   '<p class="hint">Le tarif publié reprend la journée ou la semaine selon la durée. Indiquez les unités et les quatre tarifs avant toute location.</p>':'')+
  (!p.reviewLine?'<label class="check"><input name="hidden" type="checkbox" '+(p.hidden?'checked':'')+'> Garder hors catalogue public</label>':'')+
  editorMarkup()+
  '<details class="extras"><summary>Accessoires optionnels ('+(p.accessories?.length||0)+')</summary>'+
  input('Rechercher un accessoire','extraSearch','','search')+'<div class="pickList">'+products.filter(x=>x.id!==p.id).map(x=>
   '<label class="check"><input type="checkbox" name="accessories" value="'+x.id+'" '+(p.accessories?.includes(x.id)?'checked':'')+'>'+esc(x.name+' · '+x.sku)+(x.hidden||x.reviewLine?' · Interne':'')+'</label>').join('')+'</div></details>'
}
document.addEventListener('input',e=>{
 if(e.target.name==='extraSearch')for(const x of $$('.extras .check',modal))x.hidden=!fold(x.textContent).includes(fold(e.target.value));
});
function sourceLink(p){
 return p.source?'<a class="loginlink" href="'+esc(p.source)+'" target="_blank" rel="noopener noreferrer">Fiche originale</a>':''
}
function catalogCards(){
 const matchesList=products.filter(p=>(!category||category===p.cat)&&(!query||matches(p.cat,p.sku,p.name,descriptionText(p.details))));
 $('.cataloggrid').innerHTML=matchesList.map(p=>'<article class="card">'+
  '<button class="cardInfo" data-op="productInfo" data-arg="'+p.id+'">'+pic(p)+'<small>'+esc(p.cat)+'</small><h2>'+esc(p.name)+'</h2>'+
  '<strong class="offer">'+esc(rentalOffer(p))+'</strong><span>'+ (p.free?'Disponible':'Disponibilité sur demande')+' · Voir la fiche</span></button>'+
  (selection.has(p.id)?btn('Sélectionné · Retirer','pick',p.id,'check','chosen'):btn('Ajouter à ma demande','pick',p.id,'plus'))+'</article>').join('')||empty('Aucun équipement trouvé.')
}
function productInfo(id){
 const p=data.products[id];
 const extras=(p.accessories||[]).map(k=>data.products[k]).filter(Boolean);
 show(p.name,'<div class="modelIntro">'+pic(p)+'<div><p>'+esc(p.cat)+'</p><strong class="offer">'+esc(rentalOffer(p))+'</strong><p>'+sourceLink(p)+'</p></div></div>'+
  '<div class="actions">'+(selection.has(p.id)?btn('Retirer de ma demande','pick',p.id):primary('Ajouter à ma demande','pick',p.id))+'</div>'+
  (extras.length?'<h3>Accessoires optionnels</h3>'+extras.map(x=>'<div class="extraRow">'+pic(x)+'<span>'+esc(x.name)+'<small>'+esc(rentalOffer(x))+'</small></span>'+btn(selection.has(x.id)?'Retirer':'Ajouter','extraPick',x.id+':'+id)+'</div>').join(''):'')+
  descriptionHTML(p.details),true)
}
function orderExtras(f){
 const pids=readOrder().lines.map(l=>l.pid);
 const items=[...new Set(pids.flatMap(id=>data.products[id]?.accessories||[]))].filter(k=>!pids.includes(k)).map(k=>data.products[k]).filter(p=>p&&(f.dataset.state==='sale'?p.saleStock:p.stock));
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
