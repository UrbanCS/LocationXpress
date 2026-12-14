'use strict';
// The private count never joins the rentable product list or an export.
let review=null;
function reviewRight(login){
 const p=peopleAccess.find(x=>x.login===login);
 const owners=peopleAccess.filter(x=>x.company&&!x.employee);
 const assigned=owners.find(x=>x.company===p.reviewCompany);
 const access=assigned?
  '<p>Retirer à '+esc(login)+' l’accès au relevé de '+esc(assigned.name)+' ? Les notes et validations resteront enregistrées.</p>'+
  '<input type="hidden" name="target" value="'+esc(assigned.login)+'">':
  select('Inventaire privé de l’entreprise','target',{'':'Choisir une entreprise',...Object.fromEntries(owners.map(x=>[x.login,x.name+' · '+x.login]))},'','required')+
  '<p>Ce compte pourra consulter les lignes et les coûts, ajouter des notes et valider les lignes. Son espace habituel reste inchangé.</p>'+
  '<p class="hint">Ce droit exclut l’import, le stock actif, les dossiers du client et les réglages Square.</p>';
 show((assigned?'Retirer le relevé · ':'Partager un relevé · ')+login,
  form(assigned?'revokeReview':'grantReview',access,assigned?'Retirer l’accès':'Accorder l’accès au relevé',login))
}
const reviewFlags={gap:'Écart',negative:'Inventaire négatif',afterNegative:'« Après » négatif',missing:'Sans description',repeated:'Extension répétée'};
function reviewTitle(){return 'Inventaire privé · '+review.company}
function reviewSummary(r){
 const t=r.totals;
 return '<div class="countStats">'+[[t.lines,t.lines>1?'lignes':'ligne'],[t.codes,t.codes>1?'codes d’article':'code d’article'],[t.serial,'nº de série'],[t.gap,t.gap>1?'écarts':'écart']].map(([n,l])=>
  '<div><b>'+n.toLocaleString('fr-CA')+'</b>'+l+'</div>').join('')+'</div>'+
  '<p class="hint">Les '+r.active+' fiches actives restent séparées. Aucun tarif de location ni aucune disponibilité ne sont déduits de ce relevé.</p>'
}
async function reviewCall(op,payload={}){
 if(busy)return;
 busy=true;
 const current=review;
 try{
  const {result:r}=await call('review.'+op,{target:current.target,tenant:current.tenant,...payload});
  if(current!==review)return;
  if(company&&!current.target&&r.newVersion===data.version+1)data.version=r.newVersion;
  if(op==='preview'){
   current.file=payload.file;current.preview=r;
   show('Vérifier avant l’import · '+r.company,reviewSummary(r)+
    '<ul><li>Inventaire négatif · '+r.totals.negative+'</li><li>« Après » négatif · '+r.totals.afterNegative+'</li><li>Description manquante · '+r.totals.missing+'</li><li>Paires article / extension répétées · '+r.totals.repeated+'</li></ul>'+
    '<p>Toutes les lignes seront conservées pour validation privée. Aucune publication ni réservation.</p>'+
    '<div class="actions">'+primary('Importer en privé','reviewImport','','upload')+btn('Annuler','close')+'</div>',true);
   return
  }
  const preview=current.preview;
  review={target:current.target,query:current.query,filter:current.filter,page:current.page,...r};
  if(!r.rows){
   if(data.reviewAccess){
    show(reviewTitle(),'<p>Aucun relevé à vérifier pour le moment. Le responsable peut importer le fichier.</p>');
    return
   }
   show(reviewTitle(),'<p>Déposez le relevé de comptage Excel de 19 colonnes, de « Item » à « Après ». Il restera accessible au responsable de cette entreprise, à l’administration Joomla et aux comptes expressément autorisés à la validation.</p>'+
    '<p class="hint">Le stock actif et le catalogue public restent inchangés.</p>'+
    form('reviewPreview',input('Relevé Excel','file','','file','accept=".xlsx" required'),'Vérifier le fichier'));
   return
  }
  reviewList();
  if(op==='import'){
   if(preview.rowsHash!==r.rowsHash||preview.catalogHash!==r.catalogHash)throw Error('Comparaison avec l’aperçu impossible. Vérifiez le relevé.');
   toast('Inventaire enregistré en privé')
  }
  if(op==='check')toast('Suivi enregistré sans modifier le stock')
 }finally{busy=false}
}
async function openReview(target=''){
 review={target,query:'',filter:'',page:0};
 await reviewCall('info')
}
function reviewList(){
 const r=review,done=values(r.checks).filter(c=>c.checked).length;
 const options={'':'Toutes les lignes',pending:'À vérifier',done:'Vérifiées',...reviewFlags};
 show(reviewTitle(),tag('Privé · hors catalogue','yellow')+' '+tag(done+' / '+r.totals.lines+' vérifiées',done?'green':'')+
  reviewSummary(r)+fields(input('Recherche','reviewQuery',r.query,'search','id="reviewQuery" placeholder="Code, description, série, nº de ligne…"')+
  select('Filtrer','reviewFilter',options,r.filter,'id="reviewFilter"'))+
  '<div id="reviewResults"></div><details class="countProof"><summary>Contrôle de l’import</summary>'+
  '<p>Enregistré le '+date(r.imported,true)+' · Empreintes SHA-256</p>'+
  ['sourceHash','rowsHash','catalogHash'].map((key,i)=>'<p>'+['Classeur','Lignes conservées','Fiches actives'][i]+'<code>'+esc(r[key])+'</code></p>').join('')+'</details>',true);
 reviewResults()
}
function reviewResults(){
 const r=review,q=fold(r.query.trim()),f=r.filter,size=15;
 const keys=Object.keys(r.rows).filter(n=>{
  const v=r.rows[n],done=!!r.checks[n]?.checked;
  if(f && !(f==='done'?done:f==='pending'?!done:r.flags[n].includes(f)))return false;
  return !q||n===q||fold([v[0],v[1],v[2],v[3],v[4],v[5],v[16]].join(' ')).includes(q)
 });
 const pages=Math.max(1,Math.ceil(keys.length/size));
 r.page=Math.max(0,Math.min(r.page,pages-1));
 const start=r.page*size;
 const rows=keys.slice(start,start+size).map(n=>{
  const v=r.rows[n];
  return row('reviewLine',n,[
   '<b>'+esc(v[0])+'</b><small>'+esc(v[1]||'Sans description')+'</small>',
   'Ligne '+n+'<small>'+esc([v[2],v[3]].filter(Boolean).join(' · '))+'</small>',
   'G · '+esc(v[6])+'<small>R · '+esc(v[17])+'</small>',
   tag('Écart '+v[11],Number(v[11])?'yellow':'')+'<small>Après · '+esc(v[18])+'</small>',
   tag(r.checks[n]?.checked?'Vérifiée':'À vérifier',r.checks[n]?.checked?'green':'')+
    r.flags[n].filter(k=>k!=='gap').map(k=>tag(reviewFlags[k],'red')).join(' ')
  ])
 });
 const pager='<div class="countNav"><span>'+keys.length+(keys.length>1?' résultats':' résultat')+' · Page '+(r.page+1)+' / '+pages+'</span><div class="actions">'+
  (r.page?btn('Précédente','reviewPage',r.page-1):'')+(r.page+1<pages?btn('Suivante','reviewPage',r.page+1):'')+'</div></div>';
 $('#reviewResults').innerHTML=pager+table(rows,['Article','Ligne · Ext. / Série','Inventaire','Comptage','Suivi'])+(rows.length>5?pager:'')
}
function reviewLine(n){
 const r=review,v=r.rows[n],c=r.checks[n];
 const detail=v.map((value,i)=>'<div><dt>'+String.fromCharCode(65+i)+' · '+esc(r.columns[i])+'</dt><dd>'+esc(value||'—')+'</dd></div>').join('');
 show('Ligne '+n+' · '+v[0],btn('Retour au relevé','reviewList')+' '+r.flags[n].map(k=>tag(reviewFlags[k],'yellow')).join(' ')+
  '<dl class="countDetail">'+detail+'</dl>'+
  form('reviewCheck','<label>Note privée<textarea name="note" maxlength="500">'+esc(c?.note)+'</textarea></label>'+
   '<label class="check"><input type="checkbox" name="checked" '+(c?.checked?'checked':'')+'> Ligne vérifiée</label>'+
   '<p class="hint">Cette vérification ne modifie ni les valeurs du fichier ni le catalogue.</p>','Enregistrer le suivi',n),true)
}
