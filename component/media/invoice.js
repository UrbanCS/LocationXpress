'use strict';
// One view model for the staff desk, the invoice on a private link and the PDF.
function invoiceCash(m,n){return (n/100).toLocaleString(m.locale,{style:'currency',currency:'CAD'})}
function invoiceModel(j,b,party,c,simulated){
 const english=b.language==='en',locale=english?'en-CA':'fr-CA',t=(fr,en)=>english?en:fr;
 const address=party.address||t('Adresse non renseignée','Address not provided');
 const delivery=party.handoff==='delivery';
 const location=delivery?party.delivery||t('À confirmer','To be confirmed'):c.address;
 const stamp=t=>new Date(t*1000).toLocaleString(locale,{timeZone:'America/Toronto',day:'numeric',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'});
 const rows=j.lines.map(l=>({name:l.name,sku:l.sku,pic:l.pic,qty:l.qty,amount:l.amount}));
 for(const e of j.extensions)rows.push({name:t('Prolongation','Extension'),sku:e.kind==='day'?t('1 journée','1 day'):t('Demi-journée','Half day'),qty:1,amount:e.net});
 if(j.late)rows.push({name:t('Frais de retard','Late fees'),sku:j.hours+t(' h à ',' h at ')+j.percent+t(' %','%'),qty:1,amount:j.late});
 const before=Math.round(b.amount/(1+j.tax/100));
 return {c,english,locale,sale:!!j.sale,number:b.number,title:b.title,issued:stamp(b.at),contract:'L-'+j.id,simulated,
  name:party.name,address,mode:delivery?t('Livraison','Delivery'):t('Ramassage chez ','Pickup at ')+c.company,location,
  period:j.sale?t('Vente','Sale'):stamp(j.start)+t(' au ',' to ')+stamp(j.returned||j.end),
  rows,partial:j.total!==b.amount,before,tax:j.tax,taxes:b.amount-before,total:b.amount,
  contractTotal:j.total,balance:j.total-j.payments.reduce((sum,p)=>sum+p.amount,0)}
}
let currentInvoice=null;
async function openInvoice(j,number,account=false){
 const b=j.bills.find(x=>x.number===number);
 if(!b)throw Error('Facture introuvable.');
 const party=account?b.party:admin?(b.party||{name:client(j).name,address:client(j).address,handoff:j.handoff||(j.delivery?'delivery':'pickup'),delivery:j.delivery}):
  (await call('read',{invoice:number})).data.invoiceParty;
 if(!party)throw Error('Actualisez le dossier pour ouvrir la facture.');
 const c=data.invoiceProfile||data.config;
 const m=invoiceModel(j,b,party,c,['simulation','sandbox'].includes(j.gateway?.env||j.mode||data.mode));
 currentInvoice=m;
 const t=(fr,en)=>m.english?en:fr;
 const info=(label,name,addr)=>'<div><small>'+esc(label)+'</small><strong>'+esc(name)+'</strong><span>'+esc(addr)+'</span></div>';
 show(t('Facture ','Invoice ')+m.number,'<div class="actions">'+(account?btn(t('État de compte','Account statement'),'myAccount'):'')+primary(t('Télécharger le PDF','Download PDF'),'invoicePDF','','download')+btn(t('Imprimer','Print'),'print','','printer')+'</div>'+
  '<div class="invoiceSheet"><div class="invoiceHeader"><div>'+brandLogo(c)+'<b>'+esc(c.company)+'</b><small>'+esc(c.address)+'</small><small>'+esc([c.phone,c.email].filter(Boolean).join(' · '))+'</small></div>'+
  '<div><h2>'+t('Facture ','Invoice ')+esc(m.number)+'</h2><small>'+esc(m.issued)+'</small>'+t('Contrat ','Contract ')+esc(m.contract)+(m.simulated?'<small>Simulation</small>':'')+'</div></div>'+
  '<div class="invoiceParties">'+info(t('Facturé à','Bill to'),m.name,m.address)+info(t('Remise','Delivery or pickup'),m.mode,m.location)+'</div>'+
  '<p>'+esc(m.period)+'</p><h3>'+(m.partial?t('Détail du contrat','Contract details'):t('Articles','Items'))+'</h3>'+
  m.rows.map(r=>'<div class="orderline">'+(r.pic!=null?pic(r):'')+'<span>'+r.qty+' × '+esc(r.name)+'<small>'+esc(r.sku)+'</small></span><b>'+invoiceCash(m,r.amount)+'</b></div>').join('')+
  (m.partial?'<p>'+esc(m.title)+t(' · Total du contrat ',' · Contract total ')+invoiceCash(m,m.contractTotal)+'</p>':'')+
  '<div class="invoiceSum">'+summary([[t('Sous-total facturé','Invoiced subtotal'),invoiceCash(m,m.before)],['Taxes ('+m.tax+t(' %)','%)'),invoiceCash(m,m.taxes)],[t('Total de la facture','Invoice total'),invoiceCash(m,m.total)]])+
  '<p>'+t('Solde actuel du contrat · ','Current contract balance · ')+invoiceCash(m,m.balance)+'</p></div></div>',true)
}
async function exportInvoice(){
 const m=currentInvoice;
 if(!m||busy)return;
 busy=true;
 try{
  if(!window.PDFLib)await new Promise((resolve,reject)=>{
   const s=document.createElement('script');s.src=media+'pdf-lib.min.js';
   s.onload=resolve;s.onerror=()=>reject(Error('Module PDF indisponible. Utilisez Imprimer.'));document.head.append(s)
  });
  const res=await fetch(media+'outils.png');
  if(!res.ok)throw Error('Images des équipements indisponibles.');
  const bytes=await buildInvoicePDF(window.PDFLib,m,await res.arrayBuffer());
  const a=document.createElement('a');a.href=URL.createObjectURL(new Blob([bytes],{type:'application/pdf'}));
  a.download=(m.english?'Invoice-':'Facture-')+m.number+'.pdf';document.body.append(a);a.click();a.remove();
  setTimeout(()=>URL.revokeObjectURL(a.href),60000)
 }finally{busy=false}
}
async function buildInvoicePDF(lib,m,sprite){
 const {PDFDocument,StandardFonts,rgb,pushGraphicsState,popGraphicsState,rectangle,clip,endPath}=lib;
 const pdf=await PDFDocument.create(),reg=await pdf.embedFont(StandardFonts.Helvetica),bold=await pdf.embedFont(StandardFonts.HelveticaBold);
 const logo=m.c.logo?await pdf.embedJpg(m.c.logo):null;
 const photo=m.rows.some(r=>r.pic!=null&&r.pic<6)?await pdf.embedPng(sprite):null;
 const t=(fr,en)=>m.english?en:fr;
 pdf.setLanguage(m.locale);pdf.setTitle(t('Facture ','Invoice ')+m.number+' - '+m.c.company);pdf.setAuthor(m.c.company);
 const ink=rgb(.07,.11,.18),grey=rgb(.31,.36,.43),accent=rgb(.92,.32,.02),paper=rgb(.945,.956,.971),white=rgb(1,1,1);
 const cash=n=>invoiceCash(m,n);
 const clean=v=>[...String(v??'').normalize('NFC').replace(/\s/g,' ')].map(ch=>{try{reg.encodeText(ch);return ch}catch{return '?'}}).join('');
 const wrap=(s,w,f,size)=>{
  const lines=[];let line='';
  for(const word of clean(s).split(' ')){
   if(line&&f.widthOfTextAtSize(line+' '+word,size)>w){lines.push(line);line=''}
   if(line)line+=' ';
   for(const ch of word){
    if(f.widthOfTextAtSize(line+ch,size)>w){lines.push(line);line=''}
    line+=ch
   }
  }
  if(line)lines.push(line);
  return lines
 };
 let page,y;
 const rect=(x,top,w,h,color)=>page.drawRectangle({x,y:792-top-h,width:w,height:h,color});
 const text=(s,x,top,size=10,f=reg,color=ink,right=false,max=550)=>{
  s=clean(s);
  const width=f.widthOfTextAtSize(s,size);
  if(width>max)size*=max/width;
  page.drawText(s,{x:right?x-f.widthOfTextAtSize(s,size):x,y:792-top-size,size,font:f,color})
 };
 const lines=(s,x,t,w,size=10,f=reg,color=ink)=>{
  for(const line of wrap(s,w,f,size)){text(line,x,t,size,f,color);t+=size+4}
  return t
 };
 const startPage=()=>{
  page=pdf.addPage([612,792]);rect(38,30,42,4,accent);rect(80,30,494,4,ink);
  let top=49;
  if(logo){
   const scale=Math.min(124/logo.width,46/logo.height);
   page.drawImage(logo,{x:38,y:792-top-logo.height*scale,width:logo.width*scale,height:logo.height*scale});
   top+=logo.height*scale+5
  }
  top=lines(m.c.company,38,top,325,logo?10:17,bold);
  for(const s of [m.c.address,[m.c.phone,m.c.email].filter(Boolean).join('   /   ')])top=lines(s,38,top,327,9,reg,grey);
  text(t('FACTURE','INVOICE'),574,49,24,bold,ink,true);
  text(m.number,574,82,16,bold,accent,true);
  text(m.issued,574,105,10,reg,grey,true);
  text(t('Contrat ','Contract ')+m.contract+(m.simulated?'  /  SIMULATION':''),574,121,9,bold,grey,true);
  y=Math.max(154,top+14);
 };
 const tableHead=()=>{
  rect(38,y,536,25,ink);
  text(m.partial?t('DÉTAIL DU CONTRAT','CONTRACT DETAILS'):t('ÉQUIPEMENT','EQUIPMENT'),50,y+7,9,bold,white);
  text(t('QTÉ','QTY'),419,y+7,9,bold,white,true);
  text(t('MONTANT','AMOUNT'),561,y+7,9,bold,white,true);y+=25
 };
 startPage();
 const left=wrap(m.name,230,bold,12),right=wrap(m.mode,230,bold,12);
 const panelH=44+Math.max(left.length*16+wrap(m.address,230,reg,10).length*14,right.length*16+wrap(m.location,230,reg,10).length*14);
 rect(38,y,536,panelH,paper);rect(305,y+12,1,panelH-24,rgb(.8,.83,.87));
 for(const [x,label,name,addr] of [[51,t('FACTURÉ À','BILL TO'),m.name,m.address],[320,t('REMISE DU MATÉRIEL','DELIVERY OR PICKUP'),m.mode,m.location]]){
  text(label,x,y+11,8,bold,grey);
  const bottom=lines(name,x,y+26,230,12,bold);
  lines(addr,x,bottom+1,230,10,reg,grey)
 }
 y+=panelH+14;text(m.sale?t('VENTE','SALE'):t('PÉRIODE','PERIOD'),38,y,9,bold,grey);
 if(!m.sale)text(m.period,103,y-1,10,bold);
 y+=25;tableHead();
 const image=(index,x,top)=>{
  const dim=42,yy=792-top-dim;
  page.pushOperators(pushGraphicsState(),rectangle(x,yy,dim,dim),clip(),endPath());
  page.drawImage(photo,{x:x-index%3*dim,y:yy-(1-Math.floor(index/3))*dim,width:dim*3,height:dim*2});
  page.pushOperators(popGraphicsState())
 };
 for(const r of m.rows){
  const h=Math.max(54,27+wrap(r.name,261,bold,11).length*15);
  if(y+h>729){startPage();tableHead()}
  if(r.pic!=null&&r.pic>=0&&r.pic<6)image(r.pic,46,y+(h-42)/2);
  else if(r.pic!=null){rect(49,y+11,34,32,paper);text(t('OUTIL','TOOL'),53,y+22,8,bold,grey)}
  const last=lines(r.name,99,y+10,261,11,bold);
  text(r.sku,99,last+2,9,reg,grey,false,260);
  text(r.qty,419,y+18,11,bold,ink,true,50);text(cash(r.amount),561,y+18,11,bold,ink,true,129);
  y+=h;rect(38,y-1,536,1,paper)
 }
 if(y+134>729)startPage();
 y+=15;
 text('DOCUMENT',38,y,8,bold,grey);lines(m.title,38,y+16,230,10,bold);
 if(m.partial)text(t('Contrat complet · ','Contract total · ')+cash(m.contractTotal),38,y+49,9,reg,grey,false,225);
 for(const [label,n] of [[t('Sous-total facturé','Invoiced subtotal'),m.before],['Taxes ('+m.tax+t(' %)','%)'),m.taxes]]){
  text(label,313,y,10,reg,grey);text(cash(n),561,y,10,bold,ink,true,128);y+=20
 }
 rect(301,y,273,36,ink);rect(301,y,4,36,accent);
 text(t('Total de la facture','Invoice total'),313,y+11,11,bold,white);text(cash(m.total),561,y+9,14,bold,white,true,129);
 text(t('Solde actuel du contrat','Current contract balance'),313,y+47,9,reg,grey);text(cash(m.balance),561,y+47,9,bold,grey,true,124);
 const pages=pdf.getPages();
 pages.forEach((p,i)=>{
  page=p;rect(38,742,536,1,paper);
  text(m.c.company+'   /   '+m.number,38,752,9,bold,grey,false,320);
  text('CAD    /    '+(i+1)+t(' sur ',' of ')+pages.length,574,752,9,reg,grey,true)
 });
 return pdf.save()
}
if(typeof module!=='undefined'&&module.exports)module.exports={invoiceModel,buildInvoicePDF};
