// Run with node dev/portal-tests.mjs [path/to/php]. Only local requests, throwaway test data.
import {spawn} from 'node:child_process';
import {mkdtempSync,readFileSync,rmSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import {randomBytes} from 'node:crypto';
import {once} from 'node:events';
import {setTimeout as wait} from 'node:timers/promises';
import {createServer} from 'node:net';
import {fileURLToPath} from 'node:url';

const host='127.0.0.1',socket=createServer();
socket.listen(0,host);await once(socket,'listening');
const address=host+':'+socket.address().port;socket.close();
const folder=mkdtempSync(join(tmpdir(),'lx-portal-'));
const php=spawn(process.argv[2]||'php',['-S',address,'dev/router.php'],{
 cwd:fileURLToPath(new URL('..',import.meta.url)),windowsHide:true,env:{...process.env,LX_PREVIEW_DATA:folder}
});
let count=0;
function ok(v,title){if(!v)throw Error(title);console.log(++count+' · '+title)}
const home='/gestion/',demo=home+'demo/',catalog=demo+'?catalogue',admin='/administrator/index.php',front='/index.php';
function visitor(){
 const cookies=new Map(),csrf={};
 async function req(path,options={}){
   const res=await fetch('http://'+address+path,{redirect:'manual',...options,headers:{...options.headers,
     cookie:[...cookies].map(([k,v])=>k+'='+v).join('; ')}});
   for(const c of res.headers.getSetCookie()){
     const [key,value]=c.split(';')[0].split('=');cookies.set(key,value)
   }
   const text=await res.text();
   const token=text.match(/(?:data-token=|name="csrf" value=)"([a-f0-9]+)"/)?.[1];
   if(token)csrf[path]=token;
   return {status:res.status,text,...(res.headers.get('content-type')?.includes('application/json')?JSON.parse(text):{})}
 }
 function api(path,action,args={},token=csrf[path]){
   return req(path,{method:'POST',headers:{'Content-Type':'application/json','X-LX-Token':token||''},body:JSON.stringify({action,...args})})
 }
 function form(path,portalAction,fields={}){
   return req(path,{method:'POST',body:new URLSearchParams({portalAction,csrf:csrf[path],...fields})})
 }
 return {req,api,form,cookies}
}
try{
 const a=visitor(),b=visitor(),c=visitor();
 for(let i=0;i<50;i++){
   try{await a.req(home);break}catch{await wait(40)}
 }
 const secret=randomBytes(18).toString('hex'),pass={password:secret,repeat:secret},identity={login:'test.lx',name:'Test'};
 ok((await a.req(home)).text.includes('Espace de gestion'),'connexion indépendante');
 ok((await a.api(home,'read')).status===401,'dossiers réservés aux comptes actifs');
 await a.req(front);
 ok((await a.api(front,'access.list')).status===422,'aucune liste des accès sur le catalogue');
 await a.req(admin);
 ok((await a.api(admin,'access.invite',identity,'invalid')).status===401,'protection CSRF');
 const issue=await a.api(admin,'access.invite',{...identity,here:true});
 ok(issue.result?.people.length===1 && !issue.result.code && a.cookies.has('LXActivation'),'activation sur cet appareil');
 ok((await a.req(home)).text.includes('Activer mon accès') && !(await b.req(home)).text.includes('Activer mon accès'),'invitation limitée au navigateur choisi');
 const prior=a.cookies.get('LXStaff');
 ok((await a.form(home,'activate',{password:'abc',repeat:'abc'})).status===422,'mot de passe trop court refusé');
 ok((await a.form(home,'activate',pass)).status===303 && prior!==a.cookies.get('LXStaff'),'activation et renouvellement de session');
 ok((await a.req(home)).text.includes('data-area="staff"'),'espace personnel sans Joomla');
 const data=(await a.api(home,'read')).data;
 ok(data.jobs && !data.payments && !JSON.stringify(data).includes(secret),'gestion sans clés ni secrets');
 ok((await a.api(home,'access.list')).status===422,'accès du personnel non administrable par un employé');
 ok((await a.api(home,'square.setup',{version:data.version})).status===422,'paramétrage Square réservé');
 ok(!readFileSync(join(folder,'access.json'),'utf8').includes(secret),'aucun mot de passe en clair');
 ok((await b.form(home,'login',{...identity,password:'erreur'})).status===422,'mot de passe erroné refusé');
 ok((await b.form(home,'login',{...identity,...pass})).status===303,'connexion avec les identifiants indépendants');
 await b.req(home);
 const fresh=randomBytes(20).toString('hex');
 ok((await a.api(home,'password',{current:secret,password:fresh,repeat:fresh})).status===200,'changement du mot de passe');
 ok((await b.api(home,'read')).status===401,'autres sessions invalidées');
 await a.req(home);
 ok((await a.form(home,'logout')).status===303 && (await a.api(home,'read')).status===401,'déconnexion');
 const {revision}=(await a.api(admin,'access.list')).result.people[0];
 const {code}=(await a.api(admin,'access.invite',{...identity,revision})).result;
 const activate=home+'?activation';await b.req(activate);await c.req(activate);
 ok((await b.form(activate,'activate',{...identity,...pass,code})).status===303,'activation manuelle par code');
 ok((await c.form(activate,'activate',{...identity,...pass,code})).status===422,'code inutilisable une deuxième fois');
 await b.req(home);
 ok((await a.api(admin,'access.disable',{...identity,revision})).status===422,'protection contre une version périmée');
 const person=(await a.api(admin,'access.list')).result.people[0];
 await a.api(admin,'access.disable',person);
 ok((await b.api(home,'read')).status===401,'révocation de la session active');
 await c.req(home);
 for(let i=0;i<8;i++) await c.form(home,'login',{login:'essais',password:'incorrect'});
 ok((await c.form(home,'login',{login:'essais',password:'incorrect'})).text.includes('Trop de tentatives'),'limitation des essais répétés');
 await a.req(demo);await b.req(demo);
 const original=(await a.api(demo,'read')).data;
 ok(original.mode==='simulation' && !original.payments && original.deliveryModes.email==='simulation' && original.deliveryModes.sms==='simulation','aucun service externe en démo');
 const modified=await a.api(demo,'settings',{...original.config,company:'Essai privé',version:original.version});
 ok(modified.data?.config.company==='Essai privé','modifications dans la démo');
 ok((await b.api(demo,'read')).data.config.company!==modified.data.config.company && (await a.api(admin,'read')).data.config.company!==modified.data.config.company,'isolation entre deux démos et le comptoir');
 await a.req(catalog);
 const pub=(await a.api(catalog,'read')).data;
 ok(pub.config.company==='Essai privé' && !pub.jobs && !pub.customers,'catalogue de la démo limité à sa session');
 const job=Object.values(original.jobs).find(j=>j.state==='active' && j.end>original.now);
 const ref={id:job.id,token:job.token};
 const shared=(await a.api(catalog,'read',ref)).data;
 ok(shared.job && !shared.jobs && !shared.job.token,'vue client démo limitée à un dossier');
 const opt=shared.options.find(x=>x.kind==='half');
 const paid=await a.api(catalog,'checkout',{...ref,...opt,end:job.end,simulate:true});
 ok(paid.data?.job.end===opt.until && paid.data.job.payments.at(-1).method==='Simulation','prolongation simulée en démo');
 ok((await a.api(demo,'square.connect')).status===422 && (await a.api(demo,'access.list')).status===422,'actions administratives indisponibles dans la démo');
 await a.form(demo,'reset');await a.req(demo);
 ok((await a.api(demo,'read')).data.config.company===original.config.company,'réinitialisation de la démo');
}finally{
 if(php.exitCode===null && php.pid){php.kill();await once(php,'exit')}
 rmSync(folder,{recursive:true,force:true});
}
