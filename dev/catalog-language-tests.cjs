// Simulate language changes by the Joomla page without contacting a translator.
const assert=require('node:assert/strict');
const {readFileSync}=require('node:fs');
const {join}=require('node:path');
const vm=require('node:vm');
const src=name=>readFileSync(join(__dirname,'../component/media',name+'.js'),'utf8');
const origin='https://example.invalid',page=origin+'/index.php?option=com_locationxpress';
const urls=[page,page+'&company=tenant',page+'#dossier/1/test',page+'&lx=return',page.replace('example.invalid','outside.invalid'),page.replace('index.php','administrator/index.php')];
const links=urls.map(href=>({href}));
let onLanguage;
const ctx=vm.createContext({URL,location:{origin,href:page+'&company=tenant'},
 document:{documentElement:{lang:'fr-CA'},addEventListener(){},querySelectorAll(){return links}},
 MutationObserver:class{constructor(callback){onLanguage=callback}observe(){}disconnect(){onLanguage=null}},
 admin:false,demo:false,data:{},products:[],modal:{open:false},renderPublic(){},category:'',
 history:{replaceState(state,title,url){ctx.location.href=url.href}}});
let n=0;
function check(value,label){assert.ok(value,label);console.log(++n+' · '+label)}
vm.runInContext(src('catalog-links'),ctx);
check(links[0].href.endsWith('&catalogLang=fr'),'site en français');
ctx.document.documentElement.lang='en-GB';onLanguage();
check(links[1].href===page+'&company=tenant&catalogLang=en','liens de la bonne entreprise en anglais');
check(links.slice(2).every((x,i)=>x.href===urls[i+2]),'aucune modification des liens privés, du paiement, de la gestion ou des liens externes');
vm.runInContext(src('catalog'),ctx);
const p={id:7,sku:'A',name:'Loader',cat:'Machines',source:'en',details:'EN',offer:12345,free:1,
 fr:{name:'Chargeuse',cat:'Engins',source:'fr',details:'FR',offer:0,id:8}};
ctx.products=[p];ctx.document.documentElement.lang='fr-CA';ctx.prepareCatalog();
check(ctx.catalogProduct(p).name==='Chargeuse'&&ctx.catalogProduct(p).details==='FR','fiche française par défaut');
check(ctx.catalogProduct(p).offer===p.offer&&ctx.catalogProduct(p).id===p.id,'aucun mélange de données commerciales');
ctx.category='Engins';ctx.document.documentElement.lang='en';onLanguage();
check(ctx.catalogProduct(p).name==='Loader'&&ctx.category==='Machines','changement de langue sans perdre le filtre');
check(ctx.location.href.endsWith('company=tenant&catalogLang=en'),'conservation de l’espace et partage du lien');
ctx.document.documentElement.lang='fr';onLanguage();
check(ctx.catalogProduct(p).cat==='Engins'&&p.name==='Loader'&&p.source==='en','retour au français sans modifier la fiche');
check(ctx.catalogProduct({name:'Outil'}).name==='Outil','article ajouté sans traduction');
const local={name:'Marteau',details:'Manche court',cat:'Outils',en:{name:'Hammer',details:'Short handle',offer:123},offer:4200};
ctx.products=[local];ctx.prepareCatalog();
check(ctx.catalogProduct(local).name==='Marteau','original français pour un outil du comptoir');
ctx.chooseCatalogLanguage('en',false);
check(ctx.catalogProduct(local).name==='Hammer'&&ctx.catalogProduct(local).details==='Short handle','version anglaise du comptoir');
check(ctx.catalogProduct(local).offer===4200&&ctx.catalogProduct(local).cat==='Outils','prix et catégorie partagés en l’absence de catégorie anglaise');
check(ctx.catalogProduct({name:'Autre outil'}).name==='Autre outil','repli sur le texte disponible');
ctx.chooseCatalogLanguage('fr',false);
check(ctx.catalogLocaleFrom(page+'&catalogLang=en','fr')==='en'&&ctx.catalogLocaleFrom(page+'&lang=en-CA','fr')==='en','langue explicite et paramètre Joomla');
ctx.data.job={language:'en'};ctx.prepareCatalog();
check(!onLanguage&&ctx.catalogLanguageControl()==='','aucune action du sélecteur dans le dossier privé');
