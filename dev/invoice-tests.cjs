// Run with node dev/invoice-tests.cjs [optional output folder] [optional JSON letterhead].
const {readFileSync,writeFileSync}=require('node:fs');
const {join}=require('node:path');
const assert=require('node:assert/strict');
const media=join(__dirname,'../component/media');
const pdf=require(join(media,'pdf-lib.min.js'));
const {buildInvoicePDF,invoiceModel}=require(join(media,'invoice.js'));
const sprite=readFileSync(join(media,'outils.png'));
const [dest,profile]=process.argv.slice(2);
const c=profile?JSON.parse(readFileSync(profile,'utf8')):{company:'Atelier de démonstration',phone:'613-555-0101',address:'Ottawa',email:'test@example.invalid'};
const lines=[
 {name:'Mini-pelle 1,7 t',qty:1,sku:'EX-17',amount:34500,pic:0},
 {name:'Génératrice 8 kW',qty:1,sku:'GE-08',amount:9500,pic:2},
 {name:'Plaque vibrante',qty:2,sku:'CO-90',amount:15000,pic:4}];
const from=Date.parse('2026-12-14T08:00:00-05:00')/1000;
const j={id:1150,start:from,end:from+86400,lines,extensions:[],payments:[],tax:13,total:66670};
const party={name:'Construction des Pins (démo)',address:'125, rue Exemple, Gatineau, QC J8X 0A0',
 handoff:'delivery',delivery:'420, avenue du Chantier, Ottawa, ON K1A 0B1'};
const b={title:'Facture de location',number:'F-2201',amount:66670,at:from};
async function check(title,entry,p,minimum,bill=b){
 const model=invoiceModel(entry,bill,p,c,true);
 assert.equal(model.before,59000);
 assert.equal(model.taxes,7670);
 assert.equal(model.location,p.handoff==='pickup'?c.address:p.delivery);
 const bytes=await buildInvoicePDF(pdf,model,sprite);
 const doc=await pdf.PDFDocument.load(bytes);
 assert.ok(doc.getPageCount()>=minimum);
 const english=bill.language==='en';
 assert.equal(doc.getTitle(),(english?'Invoice ':'Facture ')+bill.number+' - '+c.company);
 assert.equal(model.locale,english?'en-CA':'fr-CA');
 assert.equal(model.mode,p.handoff==='delivery'?(english?'Delivery':'Livraison'):(english?'Pickup at ':'Ramassage chez ')+c.company);
 const text=doc.getPages().map(page=>{
  const content=page.node.Contents().asArray().map(ref=>require('node:zlib').inflateSync(doc.context.lookup(ref).getContents()).toString('latin1')).join('');
  return Array.from(content.matchAll(/<([a-f0-9]+)> Tj/gi),m=>Buffer.from(m[1],'hex').toString('latin1')).join(' ')
 }).join(' ');
 assert.ok(text.includes(english?'INVOICE':'FACTURE')&&text.includes(english?'Invoice total':'Total de la facture'));
 if(english)assert.ok(text.includes('$666.70') && !/Facture|FACTURE|Solde actuel|ÉQUIPEMENT/.test(text));
 if(minimum===1)assert.equal(doc.getPageCount(),1);
 if(dest)writeFileSync(join(dest,title+'.pdf'),bytes);
 console.log(title,doc.getPageCount(),'page(s)')
}
(async()=>{
 await check('facture-livraison',j,party,1);
 await check('facture-ramassage',j,{...party,handoff:'pickup'},1);
 const english={...b,title:'Invoice',language:'en'};
 await check('invoice-delivery',j,party,1,english);
 await check('invoice-pickup',{...j,sale:true},{...party,handoff:'pickup'},1,english);
 const many=Array.from({length:50},(_,i)=>({...lines[i%3],pic:i%7,name:'Matériel de construction et de terrassement - chantier '+(i+1)}));
 await check('facture-longue',{...j,lines:many,total:1500000},{...party,name:'Client '.repeat(14),delivery:'Chantier '.repeat(22)},4)
})().catch(e=>{console.error(e.message);process.exitCode=1});
