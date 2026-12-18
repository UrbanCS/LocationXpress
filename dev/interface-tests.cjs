'use strict';
const {readFileSync}=require('node:fs');
const {join}=require('node:path');
const vm=require('node:vm');
const assert=require('node:assert/strict');

const src=name=>readFileSync(join(__dirname,'../component/media',name+'.js'),'utf8');
const helpers=src('app').split(/\r?\n/).filter(line=>/^const (values|fold)=/.test(line));
const ctx=vm.createContext({URL,document:{addEventListener(){}},icon:()=>''});
vm.runInContext([...helpers,src('accounts'),src('editor'),src('routes')].join('\n'),ctx);

let n=0;
function check(value,title){assert.ok(value,title);console.log(++n+' · '+title)}
const clients=[{name:'Zénith',id:1},{name:'Émond 10',id:2},{name:'ÉMOND 2',id:4},{name:' Émond 2',id:3},{name:'Ana',id:5,phone:'(613) 555-4321',email:'example@example.invalid'}].sort(ctx.clientCompare);
check(clients.map(c=>c.id).join()==='5,3,4,2,1','tri français, accents, numéros et homonymes');
check(ctx.matchingClients(clients,'emond').length===3,'recherche sans accents');
check(ctx.matchingClients(clients,'invalid ana')[0]?.id===5,'recherche combinée nom et courriel');
check(ctx.matchingClients(clients,'6135554321')[0]?.id===5,'recherche par numéro sans ponctuation');
check(ctx.matchingClients(clients,'inconnu').length===0,'aucune correspondance');
const rich=ops=>'LX-RICH-1:'+JSON.stringify(ops);
const sample=rich([{insert:'Fiche',attributes:{bold:true,link:'https://example.invalid/?a=1&b=2',color:'#fedcba'}},{insert:'\n',attributes:{header:2,align:'center'}},{insert:'abc\n',attributes:{list:'bullet'}}]);
const html=ctx.descriptionHTML(sample);
check(html.includes('<h2 style="text-align:center">')&&html.includes('color:#fedcba')&&html.includes('<strong>Fiche</strong>')&&html.includes('<ul><li>abc</li></ul>'),'titre, couleur, gras et liste');
check(html.includes('a=1&amp;b=2')&&html.includes('rel="noopener noreferrer"'),'lien externe protégé');
check(ctx.descriptionText(sample)==='Fiche\nabc\n','recherche dans le texte lisible');
check(ctx.descriptionHTML('## Titre\n- **Test**\n<script>').includes('<h3>Titre</h3><ul><li><strong>Test</strong></li></ul><p>&lt;script&gt;'),'compatibilité des fiches importées');
check(!/(<img|href=|style=|onclick=)/.test(ctx.descriptionHTML(rich([{insert:'<img>',attributes:{link:'javascript:alert(1)',color:'red" onclick="',align:'absolute'}}]))),'aucun balisage arbitraire');
check(['//x.invalid','javascript:bad','data:bad','https://user:pwd@example.invalid','mailto:a@example.invalid%0Afoo'].every(s=>!ctx.linkDestination(s)),'adresses non admises');
check(['mailto:a@example.invalid','tel:+16135554321','https://example.invalid/'].every(s=>ctx.linkDestination(s)===s),'courriel, téléphone et site web');
const map=destinations=>new URL(ctx.routeLink(destinations,'Carte').match(/href="([^"]+)"/)[1].replaceAll('&amp;','&')).searchParams;
const single=map(['12 rue A']);
check(single.get('destination')==='12 rue A'&&!single.has('origin')&&!single.has('waypoints'),'origine laissée à Google Maps pour un seul arrêt');
const tour=map(['A','B','C']);
check(tour.get('waypoints')==='A|B'&&tour.get('destination')==='C','ordre des étapes de la tournée');
