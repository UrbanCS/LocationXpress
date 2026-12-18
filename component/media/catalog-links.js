// Optional Joomla template helper for GPTranslate. The catalogues themselves
// render their own translations and never need a translation service.
(()=>{
 'use strict';
 function propagate(){
  const language=document.documentElement.lang.split('-')[0].toLowerCase();
  if(!['fr','en'].includes(language))return;
  for(const link of document.querySelectorAll('a[href*="com_locationxpress"]')){
   let url;
   try{url=new URL(link.href)}catch{continue}
   if(url.origin!==location.origin||url.pathname!=='/index.php'||url.hash||
      url.searchParams.get('option')!=='com_locationxpress'||url.searchParams.has('lx'))continue;
   url.searchParams.set('catalogLang',language);
   if(url.href!==link.href)link.href=url.href
  }
 }
 new MutationObserver(propagate).observe(document.documentElement,{attributes:true,attributeFilter:['lang']});
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',propagate,{once:true});
 else propagate()
})();
