// Run with node dev/portal-tests.mjs [path/to/php]. Only local requests, throwaway test data.
import {spawn} from 'node:child_process';
import {mkdtempSync,readFileSync,writeFileSync,rmSync} from 'node:fs';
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
const php=spawn(process.argv[2]||'php',['-d','disable_functions=mail','-S',address,'dev/router.php'],{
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
   return {status:res.status,location:res.headers.get('location'),text,...(res.headers.get('content-type')?.includes('application/json')?JSON.parse(text):{})}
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
 const loginPage=(await a.req(home)).text;
 ok(loginPage.includes('Espace de gestion'),'connexion indépendante');
 const icons=html=>html.match(/<link rel="icon"[^>]+>/g)||[];
 const links=icons(loginPage);
 const sameIcons=html=>icons(html).join()===links.join();
 ok(links.length===4,'quatre formats de favicon sur la page de connexion');
 for(const size of [16,32,48,64]){
   const href=links.find(tag=>tag.includes('sizes="'+size+'x'+size+'"'))?.match(/href="([^"]+)"/)?.[1];
   const res=await fetch('http://'+address+href),png=Buffer.from(await res.arrayBuffer());
   ok(res.ok && res.headers.get('content-type')==='image/png' && png.toString('ascii',1,4)==='PNG' &&
      png.readUInt32BE(16)===size && png.readUInt32BE(20)===size && png[25]===6,'favicon PNG transparent de '+size+' pixels');
 }
 ok((await a.api(home,'read')).status===401,'dossiers réservés aux comptes actifs');
 ok(!icons((await a.req(front)).text).length,'favicon de gestion isolé du catalogue public');
 ok((await a.api(front,'access.list')).status===422,'aucune liste des accès sur le catalogue');
 ok(sameIcons((await a.req(admin)).text),'favicon dans la gestion Joomla');
 const noKey=await a.api(admin,'places.info');
 ok(noKey.result?.enabled===false&&!noKey.result.key&&(await a.api(front,'places.info')).status===422,'aucune clé Google par défaut et configuration privée');
 ok((await a.api(front,'places.save',{target:'demo'})).status===422 && (await a.api(front,'places.suggest',{query:'Rue Exemple'})).status===422,'aucune activation publique ni appel externe sans clé');
 ok((await a.api(admin,'access.invite',identity,'invalid')).status===401,'protection CSRF');
 const issue=await a.api(admin,'access.invite',{...identity,here:true});
 ok(issue.result?.people.length===1 && !issue.result.code && a.cookies.has('LXActivation'),'activation sur cet appareil');
 const activationPage=(await a.req(home)).text;
 ok(sameIcons(activationPage),'favicon pendant l’activation');
 ok(activationPage.includes('Activer mon accès') && !(await b.req(home)).text.includes('Activer mon accès'),'invitation limitée au navigateur choisi');
 const prior=a.cookies.get('LXStaff');
 ok((await a.form(home,'activate',{password:'abc',repeat:'abc'})).status===422,'mot de passe trop court refusé');
 ok((await a.form(home,'activate',pass)).status===303 && prior!==a.cookies.get('LXStaff'),'activation et renouvellement de session');
 const staffPage=(await a.req(home)).text;
 ok(staffPage.includes('data-area="staff"'),'espace personnel sans Joomla');
 ok(sameIcons(staffPage),'favicon dans la gestion du personnel');
 ok((await a.api(home,'places.save')).status===422,'configuration Google réservée à Joomla');
 const data=(await a.api(home,'read')).data;
 ok(data.jobs && !data.payments && !JSON.stringify(data).includes(secret),'gestion sans clés ni secrets');
 ok((await a.api(home,'access.list')).status===422,'accès du personnel non administrable par un employé');
 ok((await a.api(home,'demoAccess.issue',{revision:'',days:7})).status===422,'un compte du comptoir ne peut pas ouvrir la démo');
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
 const locked=await a.req(demo);
 ok(sameIcons(locked.text),'favicon sur la page du code de démonstration');
 ok(locked.text.includes('Démonstration privée')&&!locked.text.includes('data-area=')&&
   (await b.req(catalog)).text.includes('name="code"'),'accès direct et catalogue de démo verrouillés par défaut');
 ok((await a.api(demo,'read')).status===401 && (await b.api(catalog,'read')).status===401,'les données exigent une session de démo autorisée');
 ok((await a.form(demo,'unlock',{code:'NON'})).status===422,'aucune entrée sans invitation active');
 ok((await a.api(front,'demoAccess.info')).status===422 && (await a.api(front,'read')).data.products,'catalogue réel toujours public, réglages privés');
 const firstGate=(await a.api(admin,'demoAccess.info')).result;
 ok(!firstGate.active && (await a.api(admin,'demoAccess.issue',{days:0,revision:firstGate.revision})).status===422,'durée obligatoire et bornée');
 const issued=(await a.api(admin,'demoAccess.issue',{days:7,revision:firstGate.revision})).result;
 const credentials={code:issued.code};
 const state=(await a.api(admin,'demoAccess.info')).result;
 ok(state.active && !state.code && !state.hash && !readFileSync(join(folder,'access.json'),'utf8').includes(issued.code.replaceAll('-','')),'code éphémère affiché une seule fois et stocké sous forme de hachage');
 ok((await a.form(demo,'unlock',{...credentials,csrf:'incorrect'})).status===403,'protection CSRF du code de démonstration');
 const bad=await a.form(demo,'unlock',{code:'MOTDEPASSE'});
 ok(bad.status===422 && !bad.text.includes('MOTDEPASSE') && (await a.api(demo,'read')).status===401,'refus du code incorrect sans le réafficher');
 const beforeDemo=a.cookies.get('LXDemo');
 ok((await a.form(demo,'unlock',credentials)).location===demo && beforeDemo!==a.cookies.get('LXDemo'),'code accepté et identifiant de session renouvelé');
 ok((await b.form(catalog,'unlock',{code:issued.code.toLowerCase().replaceAll('-',' ')})).location===catalog,'saisie simplifiée et retour au catalogue de test');
 ok(sameIcons((await a.req(demo)).text),'favicon dans la démo ouverte');
 await b.req(demo);
 ok((await a.api(demo,'demoAccess.info')).status===422 && (await a.api(demo,'demoAccess.issue',{days:1,revision:state.revision})).status===422,'gestion du code inaccessible dans la démo');
 const original=(await a.api(demo,'read')).data;
 ok((await a.api(demo,'places.info')).status===422 && (await a.api(demo,'places.details')).status===422,'la démo sans clé reste isolée des recherches facturées');
 ok(original.mode==='simulation' && !original.payments && original.deliveryModes.email==='simulation' && original.deliveryModes.sms==='simulation','aucun service externe en démo');
 const modified=await a.api(demo,'settings',{...original.config,company:'Essai privé',version:original.version});
 ok(modified.data?.config.company==='Essai privé','modifications dans la démo');
 ok((await b.api(demo,'read')).data.config.company!==modified.data.config.company && (await a.api(admin,'read')).data.config.company!==modified.data.config.company,'isolation entre deux démos et le comptoir');
 ok(sameIcons((await a.req(catalog)).text),'favicon dans le catalogue de la démo');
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
 ok((await b.form(demo,'logout')).status===303 && (await b.api(demo,'read')).status===401,'quitter la démo invalide la session');
 ok((await a.api(admin,'demoAccess.revoke',{revision:''})).status===422,'révocation périmée refusée');
 const nextGate=(await a.api(admin,'demoAccess.issue',{days:1,revision:state.revision})).result;
 ok((await a.api(demo,'read')).status===401 && (await a.api(catalog,'read')).status===401,'remplacement du code appliqué aux sessions déjà ouvertes');
 await b.req(demo);
 ok((await b.form(demo,'unlock',credentials)).status===422 && (await b.form(demo,'unlock',{code:nextGate.code})).status===303,'seul le nouveau code fonctionne');
 await b.req(demo);
 const stopped=(await a.api(admin,'demoAccess.revoke',{revision:nextGate.revision})).result;
 ok(!stopped.active && (await b.api(demo,'read')).status===401 && (await b.req(catalog)).text.includes('Démonstration privée'),'révocation sans retour au mode public');
 const finalGate=(await a.api(admin,'demoAccess.issue',{days:7,revision:stopped.revision})).result;
 await a.req(demo);
 await a.form(demo,'unlock',{code:finalGate.code});await a.req(demo);
 await c.req(demo);
 for(let i=0;i<8;i++) await c.form(demo,'unlock',{code:'invalide'});
 ok((await c.form(demo,'unlock',{code:finalGate.code})).text.includes('Trop de tentatives') && (await a.api(demo,'read')).status===200,'limite d’essais sans effet sur une démo déjà autorisée');
 // Exercise a pending invitation before and after delegating Square.
 const owner=visitor(),other=visitor(),publicClient=visitor();
 const newBusiness=async login=>{
   const invitation=(await a.api(admin,'access.invite',{login,name:'Entreprise '+login})).result;
   const p=invitation.people.find(x=>x.login===login);
   const res=await a.api(admin,'access.grantSquare',p);
   if (!res.result)throw Error(res.status+' '+res.error);
   return {...res.result.people.find(x=>x.login===login),code:invitation.code,initial:p}
 };
 const company=await newBusiness('loueur'),second=await newBusiness('atelier');
 ok(company.square && company.company!==second.company && !company.active && company.initial.until===company.until,'espaces indépendants sans remplacer le code ni activer les comptes');
 ok((await a.api(admin,'access.grantSquare',company.initial)).status===422,'aucun doublon si la permission a changé');
 const start=async (browser,p)=>{
    await browser.req(activate);
    const res=await browser.form(activate,'activate',{login:p.login,code:p.code,...pass});
    if(res.status!==303)throw Error('Échec de l’activation du compte entreprise');
    return browser.req(home)
 };
 const ownerPage=await start(owner,company);await start(other,second);
 ok(ownerPage.text.includes('data-company="'+company.company+'"'),'invitation initiale valide, compte rattaché côté serveur');
 const main=(await a.api(admin,'read')).data;
 const own=(await owner.api(home,'read')).data;
 const setup=(await a.api(admin,'channels.info',{target:company.login})).result;
 ok(setup.email.mode==='simulation' && !setup.sms.configured && !setup.delegated && !setup.auth,'réglages privés consultables séparément par Joomla');
 ok((await owner.api(home,'channels.info')).status===422 && (await owner.api(home,'channels.info',{target:second.login})).status===422,'aucune délégation implicite ni changement d’entreprise pour les avis');
 ok((await a.api(demo,'channels.info')).status===422 && (await a.api(admin,'channels.info',{target:'absent'})).status===422,'aucune configuration d’avis en démo ou pour un compte inconnu');
 const invited=(await owner.api(home,'team.invite',{name:'Collègue',login:'collegue',attach:second.login,rights:['inventory']})).result;
 const worker=visitor(),employee=invited.people[0];
 ok(employee.company===company.company && employee.employee && invited.people.length===1,'employé exclusivement rattaché à sa société');
 await start(worker,{login:employee.login,code:invited.code});
 const w=(await worker.api(home,'read')).data;
 const scoped=await a.api(admin,'review.info',{target:company.login});
 ok(scoped.result?.tenant===company.company && (await owner.api(home,'review.info')).result?.tenant===company.company,'relevé privé du bon espace depuis Joomla et le portail');
 ok((await a.api(admin,'review.info')).status===422 && (await a.api(admin,'review.info',{target:employee.login})).status===422,'aucun relevé partagé ou ciblé via un employé');
 ok((await worker.api(home,'review.info')).status===422 && (await other.api(home,'review.info',{target:company.login})).status===422,'pas de relevé par les employés ou une autre entreprise');
 ok((await a.api(demo,'review.info')).status===422 && (await a.api(front,'review.info',{target:company.login})).status===422,'aucun accès au relevé en démo ni depuis le catalogue');
 ok(w.rights.join()==='inventory' && !w.payments && !w.jobs[1115].token && !w.events,'droits restreints sans lien client ni journal');
 ok((await worker.api(home,'team.list')).status===422 && (await worker.api(home,'backup.info')).status===422 && (await owner.api(home,'backup.info')).status===422,'maintenance et gestion du personnel protégées');
 ok((await worker.api(home,'settings',{version:w.version,...w.config})).status===422 && (await worker.api(home,'payment',{version:w.version,id:1115,method:'Comptant',value:5})).status===422,'restrictions appliquées au serveur');
 ok((await other.api(home,'team.rights',{...employee,rights:['billing']})).status===422 && (await owner.api(home,'team.invite',{login:second.login,revision:second.revision})).status===422,'aucune action sur une entreprise voisine');
 const liveEmployee=(await owner.api(home,'team.list')).result.people[0];
 const changeRights=await owner.api(home,'team.rights',{...liveEmployee,rights:['customers','audit']});
 ok(changeRights.result.history.at(-1).op==='rights' && (await worker.api(home,'read')).status===401,'changement tracé et session invalidée immédiatement');
 await worker.req(home);await worker.form(home,'login',{login:employee.login,...pass});await worker.req(home);
 const workerRead=(await worker.api(home,'read')).data;
 const workerUpdate=await worker.api(home,'customer',{version:workerRead.version,...workerRead.customers[1],name:'Nouveau client'});
 ok(workerUpdate.data?.events.at(-1).actor===employee.login && workerUpdate.data.events.at(-1).fields.includes('name') && !JSON.stringify(workerUpdate.data.events).includes('Nouveau client'),'auteur et champs modifiés sans valeur privée');
 ok((await other.api(home,'team.list')).result.people.length===0 && (await a.api(admin,'access.grantSquare',changeRights.result.people[0])).status===422,'aucun transfert de droits du responsable');
 const distinct=(await other.api(home,'read')).data;
 ok(own.config.company==='Entreprise loueur' && own.mode==='simulation' && own.jobs[1115].token!==main.jobs[1115].token && own.jobs[1115].token!==distinct.jobs[1115].token,'dossiers fictifs générés séparément');
 const sq=own.payments.sandbox;
 ok(sq.callback.endsWith('/gestion/?lx=oauth&env=sandbox') && sq.webhook.includes('&company='+company.company+'&lx=hook') && !sq.connected,'retour OAuth personnel et URL de notification propre');
 ok((await owner.api(home,'access.list')).status===422 && (await owner.api(home,'access.grantSquare',second)).status===422,'aucune gestion des accès déléguée');
 ok((await owner.req(home+'?company='+second.company)).status===404 && (await owner.req(home+'?company=')).status===404,'aucune sélection de l’entreprise par URL dans la gestion');
 const declined=await owner.req(home+'?lx=oauth&env=sandbox&state=incorrect');
 ok(declined.status===303 && declined.location==='/gestion/#paiements/sandbox/failed','rejet OAuth et retour au bon écran hors Joomla');
 const changed=await owner.api(home,'square.pause',{company:second.company,env:'sandbox',version:workerUpdate.data.version});
 ok(changed.data?.mode==='paused' && (await other.api(home,'read')).data.mode==='simulation' && (await a.api(admin,'read')).data.mode==='simulation','réglage de paiement limité à la société connectée');
 const companyPath=x=>front+'?option=com_locationxpress&company='+x.company;
 const catA=companyPath(company),catB=companyPath(second);
 await publicClient.req(catA);await publicClient.req(catB);
 const pubA=(await publicClient.api(catA,'read')).data;
 ok(pubA.config.company===own.config.company && !pubA.payments && !pubA.jobs && !pubA.customers,'catalogue entreprise sans données de gestion');
 const jobA={id:1115,token:own.jobs[1115].token};
 ok((await publicClient.api(catA,'read',jobA)).data.job.id===1115 && (await publicClient.api(catB,'read',jobA)).status===422,'lien client inutilisable dans une autre entreprise');
 ok((await publicClient.req(front+'?company=abc')).status===404 && (await publicClient.req(front+'?company='+'f'.repeat(32))).status===404,'aucun repli sur le catalogue principal pour une entreprise inconnue');
 const latest=(await a.api(admin,'access.list')).result.people.find(p=>p.login===company.login);
 const withdrawn=(await a.api(admin,'access.revokeSquare',latest)).result.people.find(p=>p.login===company.login);
 ok(!withdrawn.square && withdrawn.company===company.company && (await owner.api(home,'read')).status===401,'retrait immédiat du droit et fermeture des sessions');
 await owner.req(home);await owner.form(home,'login',{login:company.login,...pass});await owner.req(home);
 const restricted=(await owner.api(home,'read')).data;
 ok(!restricted.payments && restricted.config.company===own.config.company && restricted.mode==='paused' && (await owner.api(home,'square.demo',{env:'sandbox',version:restricted.version})).status===422,'accès restreint conservé dans son entreprise après reconnexion');
 const restored=(await a.api(admin,'access.grantSquare',withdrawn)).result.people.find(p=>p.login===company.login);
 ok(restored.company===company.company && restored.square,'réattribution sans perte de données');
 // A shared account can validate a count without switching companies or receiving management rights.
 const reviewer=visitor(),login='comptage';
 const invitation=(await a.api(admin,'access.invite',{login,name:'Vérification'})).result;
 await start(reviewer,{login,code:invitation.code});
 const currentReviewer=async()=>(await a.api(admin,'access.list')).result.people.find(p=>p.login===login);
 const candidate=await currentReviewer();
 const grant={login,revision:candidate.revision,target:company.login};
 ok((await reviewer.api(home,'review.info')).status===422 && (await reviewer.api(home,'access.grantReview',grant)).status===422,'aucune validation ni attribution par défaut');
 ok((await a.api(admin,'access.grantReview',{...grant,target:employee.login})).status===422 &&
    (await a.api(admin,'access.grantReview',{...grant,login:second.login,revision:second.revision})).status===422,'ciblage par employé et partage entre entreprises refusés');
 const sourcePath=join(folder,'companies',company.company,'data.json'),fixture=JSON.parse(readFileSync(sourcePath,'utf8'));
 const sourceHash='a'.repeat(64);
 fixture.stockReview={sourceHash,revision:1,checks:[],imported:1,rows:{2:['TEST','Test','001','0002','','','1','0','1','0','0','0','1','0','0','X','','1','1']}};
 writeFileSync(sourcePath,JSON.stringify(fixture));
 const granted=(await a.api(admin,'access.grantReview',grant)).result;
 const enrolled=await currentReviewer();
 ok(enrolled.reviewCompany===company.company && !enrolled.company && !enrolled.square && granted.history.at(-1).reviewTarget===company.login,'autorisation enregistrée et tracée, espace inchangé');
 const desk=(await reviewer.api(home,'read')).data;
 ok(desk.reviewAccess && desk.jobs[1115].token===main.jobs[1115].token && !desk.stockReview && !desk.payments,'espace partagé préservé, sans exposition du relevé');
 const imported=(await reviewer.api(home,'review.info')).result;
 ok(imported.tenant===company.company && imported.rows[2][3]==='0002' && !imported.jobs && !imported.customers,'accès au seul relevé attribué');
 ok((await reviewer.api(home,'review.info',{target:second.login})).status===422 &&
    (await reviewer.api(home,'review.preview')).status===422 && (await reviewer.api(home,'review.import')).status===422,'aucune sélection ni import par délégation');
 ok((await reviewer.api(home,'square.locations')).status===422 && (await reviewer.api(home,'channels.info')).status===422 &&
    (await reviewer.api(home,'team.list')).status===422,'aucun accès aux réglages ou au personnel');
 const mark={tenant:company.company,sourceHash,revision:1,line:2,checked:true,note:'Vérification'};
 ok((await reviewer.api(home,'review.check',{...mark,tenant:second.company})).status===422,'validation hors entreprise refusée');
 const followed=await reviewer.api(home,'review.check',mark);
 ok(followed.result?.checks[2].checked && (await a.api(admin,'review.info',{target:company.login})).result.checks[2].note===mark.note &&
    (await a.api(admin,'review.info',{target:second.login})).result.rows===undefined,'annotation partagée avec le bon espace uniquement');
 ok((await a.api(admin,'access.revokeReview',grant)).status===422,'révocation périmée refusée');
 {
 const setup={name:'Perceuse interne',cat:'Atelier',stock:1,day:70,half:50,week:280,month:840,confirmed:true};
 const dates={start:'2037-04-18T10:00',end:'2037-04-19T10:00'};
 const order={...dates,tenant:company.company,sourceHash,version:followed.result.newVersion,handoff:'delivery',destination:'customer',
    client:{name:'Essai privé',street:'123 Exemple',city:'Ottawa',channel:'email',consent:true},items:[{line:2,qty:1,setup}]};
 const book=(args={})=>reviewer.api(home,'review.reserve',{...order,...args});
 ok(!imported.booking && (await book()).status===422 && (await worker.api(home,'review.reserve',order)).status===422,'droit de validation ou de consultation insuffisant pour réserver');
 const allow={...grant,revision:enrolled.revision};
 ok((await reviewer.api(home,'access.allowBooking',allow)).status===422 &&
   (await a.api(admin,'access.allowBooking',{...allow,target:second.login})).status===422,'aucune auto-attribution ni délégation à une autre entreprise');
 await a.api(admin,'access.allowBooking',allow);
 const view=(await reviewer.api(home,'review.info')).result;
 ok(view.booking.delegated && !view.customers && !view.jobs && !view.payments,'autorisation explicite sans dossiers, paiements ni clients');
 ok((await publicClient.api(catA,'review.reserve',order)).status===422 && (await a.api(demo,'review.reserve',order)).status===422 &&
   (await book({tenant:second.company})).status===422 && (await book({target:second.login})).status===422,'réservation privée isolée de la démo, du public et des autres espaces');
 ok((await book({cid:1})).status===422 && (await book({items:[{line:2,qty:1,setup:{...setup,confirmed:false}}]})).status===422,
    'aucun ciblage de client existant ou ajout sans confirmation');
 const res=await book({state:'sale',lines:[{pid:1,qty:1}],token:'ignore'});
 ok(res.status===200 && !res.data && Object.keys(res.result).sort().join()==='id,total','la confirmation déléguée contient seulement le numéro et le total');
 const stored=JSON.parse(readFileSync(sourcePath,'utf8')),entry=stored.jobs[res.result.id],pid=entry.lines[0].pid;
 ok(entry.state==='booked' && entry.gateway.env==='counter' && entry.delivery.includes('Ottawa') && stored.products[pid].reviewLine===2 &&
   stored.customers[entry.cid].channel==='none' && Object.keys(stored.messages).length===Object.keys(fixture.messages).length,
   'réservation chez le propriétaire avec livraison, sans avis, paiement ni sélection de produit externe');
 const bookedView=(await reviewer.api(home,'review.info')).result;
 const reuse={version:bookedView.booking.version,items:[{line:2,qty:1}]};
 ok((await book()).status===422 && (await book(reuse)).status===422 &&
   (await reviewer.api(home,'review.availability',{...order,...reuse})).result.stock[2]===0,'conflit et rejeu refusés, quantité disponible à zéro');
 ok(!JSON.stringify((await reviewer.api(home,'read')).data).includes('Perceuse interne') &&
   JSON.stringify((await publicClient.api(catA,'read')).data.products)===JSON.stringify(pubA.products) &&
   (await publicClient.api(catA,'inquiry',{pids:[pid],consent:true})).error==='Produit inconnu.',
   'catalogue inchangé, aucune demande sur article interne, espace partagé intact');
 const revokeBook={...grant,revision:(await currentReviewer()).revision};
 await a.api(admin,'access.denyBooking',revokeBook);
 ok(!(await reviewer.api(home,'review.info')).result.booking && (await book(reuse)).status===422,'retrait immédiat du droit de réserver, validation maintenue');
 await a.api(admin,'access.allowBooking',{...grant,revision:(await currentReviewer()).revision});
 await a.api(admin,'access.revokeReview',{...grant,revision:(await currentReviewer()).revision});
 ok(!(await currentReviewer()).reviewBooking && (await book(reuse)).status===422,'suppression du partage révoque aussi les réservations');
 }
 const afterRevoke=await reviewer.api(home,'read');
 ok((await reviewer.api(home,'review.info')).status===422 && (await reviewer.api(home,'review.check',{...mark,revision:2})).status===422 &&
    afterRevoke.status===200 && !afterRevoke.data.reviewAccess,'retrait immédiat de la validation sans fermer la session habituelle');
 ok((await other.form(home,'logout')).status===303,'déconnexion du compte entreprise');
 {
  const get=async()=>(await a.api(admin,'read')).data;
  const update=async(op,o)=>a.api(admin,op,{version:(await get()).version,...o});
  const driver=visitor(),invite=(await a.api(admin,'access.invite',{login:'routier',driver:true,employee:true,name:'Livreur',rights:['refunds']})).result;
  await start(driver,{login:invite.login,code:invite.code});
  const morning=(await driver.api(home,'read')).data;
  ok(morning.driver && morning.visits.length===0 && !morning.jobs && !morning.products && !morning.customers,'aucun dossier ni liste globale pour un livreur');
  const base=await get(),j=Object.values(base.jobs).find(j=>j.state==='booked'&&j.delivery);
  const translation={id:1,texts:{en:{name:'Compact excavator',details:'Local preview'}},version:base.version};
  ok((await a.api(front,'product.translate',translation)).status===422 &&
      (await driver.api(home,'product.translate',translation)).status===422,'traduction refusée au public et aux livreurs');
  const edited=await a.api(admin,'product.translate',translation);
  ok(edited.status===200 && edited.data.products[1].name===base.products[1].name && edited.data.products[1].en.name==='Compact excavator',
     'modification anglaise dans la gestion sans changer le nom d’origine');
  ok((await a.api(front,'read')).data.products[1].en.details==='Local preview' &&
      !(await publicClient.api(catA,'read')).data.products[1]?.en,'traduction publiée uniquement dans le bon catalogue');
  ok((await a.api(admin,'product.translate',translation)).status===422,'version périmée refusée pour une traduction');
  const assignment={id:j.id,out:invite.login,outAt:morning.date+'T08:00',back:'',backAt:morning.date+'T18:00'};
  ok((await update('route.assign',{...assignment,out:'inconnu'})).status===422,'livreur hors du registre refusé');
  ok((await update('route.assign',assignment)).status===200,'attribution de la livraison avec horaire indépendant');
  const visits=(await driver.api(home,'read')).data.visits;
  ok(visits.length===1 && visits[0].id===j.id && !visits[0].bills && !visits[0].token && !visits[0].payments,'seule la livraison attribuée est visible');
  ok((await driver.api(home,'route.assign',assignment)).status===422 && (await driver.api(home,'availability',datesForTest())).status===422 &&
     (await driver.api(home,'access.list')).status===422 && (await driver.api(home,'customer',{})).status===422,'accès du livreur limité côté serveur');
  function datesForTest(){return {start:assignment.outAt,end:assignment.backAt}}
  const image='iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';
  const attach={id:1,gallery:[{image}]};
  ok((await a.api(front,'product.photos',attach)).status===422 && (await driver.api(home,'product.photos',attach)).status===422,
      'aucun dépôt de photo par le livreur ou le catalogue');
  const photos=(await update('product.photos',attach)).data.products[1].photos;
  const publicPhoto=(await a.api(front,'read')).data.products[1].photo;
  ok(photos.length===1 && (await a.req(photos[0])).status===200 && (await a.req(publicPhoto)).status===200,'lecture de la photo locale dans la gestion et le catalogue');
  ok((await publicClient.req(publicPhoto.replace(front+'?option=com_locationxpress',catA))).status===404 &&
     (await a.req(publicPhoto.replace('id=1','id=2'))).status===404,'photo refusée pour une autre fiche et une autre entreprise');
  await update('product.photos',{id:1,gallery:[]});
  ok((await a.req(publicPhoto)).status===404 && (await a.req(photos[0])).status===404,'ancienne adresse inaccessible après retrait');
  const payload={id:j.id,leg:'out',image};
  ok((await driver.api(home,'proof.add',{...payload,leg:'back'})).status===422 &&
     (await driver.api(home,'proof.add',{...payload,image:'incorrect'})).status===422,'étape non attribuée et image invalide refusées');
  const added=await driver.api(home,'proof.add',payload);
  ok(added.data?.visits[0].photos.length===1 && (await driver.api(home,'proof.view',{...payload,index:0})).result.image.startsWith('/9j/'),'preuve du livreur réencodée en JPEG et relue');
  ok((await update('proof.add',{...payload,leg:'back'})).status===200 && (await update('proof.add',{...payload,id:1115})).status===200,'photos retour et comptoir conservées');
  const publicLink=(await a.api(front,'read',{id:j.id,token:j.token})).data.job;
  ok(!publicLink.proofs && !publicLink.route && (await a.api(front,'proof.view',{...payload,index:0})).status===422,'aucune photo ni affectation sur le lien client');
  await update('route.assign',{...assignment,out:''});
  ok((await driver.api(home,'proof.view',{...payload,index:0})).status===422,'retrait d’attribution immédiatement effectif');
  const members=[j.cid];
  ok((await update('crm.group',{name:'Groupe test',members,mailing:true})).data.groups[1].members[0]===j.cid &&
     (await update('crm.group',{name:'Groupe test',members:[-1]})).status===422,'groupe d’envoi limité aux clients de cet espace');
  const cust=visitor(),signup={language:'en',name:'Entreprise',kind:'business',phone:'6135550101',email:'test@example.invalid',consent:true};
  await cust.req(front);
  ok((await cust.api(front,'account.register',signup)).result.registered && !(await cust.api(front,'account.statement')).result.signedIn,'inscription sans accès implicite');
  const pending=await get(),id=Object.values(pending.registrations)[0].id;
  ok(pending.registrations[id].language==='en' && pending.customers[j.cid].language!=='en','langue demandée sans modifier une fiche avant validation');
  const data={id,cid:j.cid,verified:true};
  ok((await cust.api(front,'account.approve',data)).status===422 && (await update('account.approve',{...data,verified:false})).status===422,'validation par le personnel obligatoire');
  const code=(await update('account.approve',data)).result.code;
  const login={...pass,email:signup.email,code};
  ok((await cust.api(front,'account.activate',login)).status===200 && (await cust.api(front,'account.activate',login)).status===422,'activation par code à usage unique');
  const bill=await update('invoice',{id:j.id});
  ok(!bill.data.accounts && !bill.data.registrations[id].password && !bill.data.registrations[id].session,'secrets de connexion absents des données de gestion');
  const statement=async()=>(await cust.api(front,'account.statement')).result;
  const current=await statement(),due=current.entries.find(e=>e.id===j.id);
  ok(current.language==='en' && due.bills[0].language==='en' && due.bills[0].title==='Invoice','préférence approuvée sur la fiche, le relevé et la facture');
  ok(due.due===j.total && due.bills[0].party.name===base.customers[j.cid].name && current.entries.every(e=>base.jobs[e.id].cid===j.cid&&!e.token&&!e.proofs),'factures et état de compte limités à la fiche approuvée');
  const payment={version:current.version,id:j.id,amount:due.due,mode:'simulation',simulate:true};
  ok((await cust.api(front,'account.pay',{...payment,id:1001})).status===422 && (await cust.api(front,'account.pay',{...payment,amount:1})).status===422,'facture étrangère et montant incorrect refusés');
  ok((await cust.api(front,'account.pay',payment)).result.status==='paid' && (await cust.api(front,'account.pay',payment)).status===422 &&
     (await statement()).entries.find(e=>e.id===j.id).due===0,'paiement simulé, solde à jour et double débit empêché');
  await cust.req(catA);
  ok(!(await cust.api(catA,'account.statement')).result.signedIn,'session client isolée par entreprise');
  await cust.api(front,'account.logout');
  ok(!(await statement()).signedIn && (await cust.api(front,'account.login',login)).status===200,'déconnexion et reconnexion du client');
  await update('account.disable',{id});
  ok(!(await statement()).signedIn,'désactivation immédiate du compte client');
  // Local transport only. Exercise the public session and the management approval separately.
  writeFileSync(join(folder,'settings.php'),`<?php return ['activationMailer'=>static function($to,$subject,$body,$headers){
    if(!str_ends_with($to,'@example.invalid'))throw new RuntimeException();
    file_put_contents(__DIR__.'/activation.txt',$body);return true;
  }];`);
  const newcomer=visitor(),info={...signup,email:'link@example.invalid',language:'fr'};
  await newcomer.req(front);
  const registration=await newcomer.api(front,'account.register',info);
  ok(registration.result?.automatic && !registration.result.version,'inscription par lien, réponse publique neutre');
  const parts=[...readFileSync(join(folder,'activation.txt'),'utf8').matchAll(/Content-Transfer-Encoding: base64\r\n\r\n([a-zA-Z0-9+/=\s]+)/g)]
      .map(m=>Buffer.from(m[1],'base64').toString('utf8'));
  const key=/#activer\/([a-f0-9]{64})/.exec(parts[0])?.[1];
  ok(key && parts[1].includes('Activer mon compte</a>') && parts[1].includes(key) && !registration.text.includes(key),'lien français en texte et HTML, secret absent de la réponse');
  const beforeApproval=await get(),request=Object.values(beforeApproval.registrations).find(r=>r.email===info.email);
  const approval={...data,id:request.id},credentials={email:info.email,...pass},confirm={...credentials,code:key};
  ok(request.state==='unverified' && request.mailStatus==='sent' && !request.confirmation && !request.cid &&
    !JSON.stringify(beforeApproval).includes(key),'statut visible pour l’équipe sans divulguer le lien ni lier de fiche');
  ok((await update('account.approve',approval)).status===422 && (await newcomer.api(front,'account.login',credentials)).status===422,'approbation et connexion interdites avant la confirmation');
  await newcomer.req(front+'?catalogLang=fr');
  ok((await newcomer.api(front,'account.confirm',{...confirm,repeat:'x'})).status===422 &&
    (await newcomer.api(front,'account.confirm',{...confirm,email:signup.email})).status===422,'mot de passe non confirmé et autre courriel refusés');
  const activated=await newcomer.api(front,'account.confirm',{...confirm,cid:j.cid,verified:true});
  ok(activated.status===200 && !activated.result.session && (await newcomer.api(front,'account.confirm',confirm)).status===422,'confirmation unique par POST après simple ouverture de la page');
  const account=async()=>(await newcomer.api(front,'account.statement')).result;
  const waiting=await account();
  ok(waiting.signedIn && waiting.awaitingApproval && !waiting.name && !waiting.cid && !waiting.entries,'compte connecté sans accès au dossier');
  ok((await newcomer.api(front,'account.pay',payment)).status===422 && (await newcomer.api(front,'account.verify',payment)).status===422 &&
     (await newcomer.api(front,'account.approve',approval)).status===422,'paiement, vérification et auto-approbation refusés');
  await newcomer.api(front,'account.logout');
  ok((await newcomer.api(front,'account.login',credentials)).status===200 && (await account()).awaitingApproval,'reconnexion en attente de validation');
  ok((await update('account.approve',{...approval,verified:false})).status===422,'vérification explicite obligatoire même après confirmation');
  const accepted=await update('account.approve',approval);
  ok(accepted.result.approved && !accepted.result.code && !(await account()).signedIn,'validation interne sans autre code et révocation de la première session');
  ok((await newcomer.api(front,'account.login',credentials)).status===200 && (await account()).entries.some(e=>e.id===j.id),'facture visible après validation et nouvelle connexion');
  await update('account.disable',{id:request.id});
  ok(!(await account()).signedIn,'désactivation du compte confirmé');
 }
}finally{
 if(php.exitCode===null && php.pid){php.kill();await once(php,'exit')}
 rmSync(folder,{recursive:true,force:true});
}
