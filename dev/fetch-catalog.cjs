// Download to a fresh, private working directory, never into the extension.
// Reuse the same folder only to resume an interrupted scan.
const {execFile} = require('node:child_process');
const {promisify} = require('node:util');
const {readFileSync,writeFileSync,existsSync,mkdirSync,realpathSync} = require('node:fs');
const {relative,join,isAbsolute} = require('node:path');
const run = promisify(execFile);
const base = 'https://www.jconnellyrental.com/';
const file = url => url.split('/en/')[1].replace(/\/$/,'').replaceAll('/','_')+'.html';
const links = (html,section) => [...new Set([...html.matchAll(new RegExp('https://www\\.jconnellyrental\\.com/en/'+section+'/[a-z0-9_\\-/]+/','gi'))].map(m=>m[0]))];
async function load(url,name=file(url)){
 if(!existsSync(name)){
  const {stdout}=await run('curl',['--fail','--silent','--show-error','--location','--proto','=https','--max-time','35','--retry','2',url],{windowsHide:true,maxBuffer:4000000});
  if(!stdout.includes(name.endsWith('.xml')?'<urlset':'<main')) throw Error('Format inattendu '+url);
  writeFileSync(name,stdout);
  await new Promise(resolve=>setTimeout(resolve,400));
 }
 return readFileSync(name,'utf8');
}
async function collect(){
 if(!process.argv[2])throw Error('Précisez un dossier de travail hors du dépôt.');
 mkdirSync(process.argv[2],{recursive:true,mode:0o700});
 const dir=realpathSync(process.argv[2]),rel=relative(join(__dirname,'..'),dir);
 if(!isAbsolute(rel)&&!rel.startsWith('..'))throw Error('Choisissez un dossier hors du dépôt.');
 process.chdir(dir);
 const root=await load(base+'en/rental/','home.html');
 const sitemap=links(await load(base+'sitemap.xml','urls.xml'),'rental-products');
 const products=new Set(links(root,'rental-products'));
 const categories=links(root,'rental');
 for(const category of categories)for(const url of links(await load(category),'rental-products'))products.add(url);
 if(!products.size||products.size!==sitemap.length||!sitemap.every(u=>products.has(u)))throw Error('Les catégories et le plan du site divergent. Vérifiez les pages avant import.');
 for(const url of sitemap)await load(url);
 writeFileSync('urls.json',JSON.stringify(sitemap));
 console.log(categories.length+' catégories, '+sitemap.length+' fiches vérifiées.');
}
collect().catch(e=>{console.error(e.message);process.exitCode=1});
