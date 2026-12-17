<?php
// Convert locally cached English rental pages to a reviewable data file.
// No website data belongs in the Joomla extension or the source repository.
$dir=$argv[1];
$urls=json_decode(file_get_contents("$dir/urls.json"),true,512,JSON_THROW_ON_ERROR);
$rows=[];$stats=[];
function cleaned(string $s):string {return trim(preg_replace('/\s+/u',' ',$s));}
function prose(DOMNode $n):string {
    if ($n instanceof DOMText) return preg_replace('/\s+/u',' ',$n->textContent);
    if (in_array($n->nodeName,['script','style','img','iframe','svg','form'])) return '';
    $s='';
    foreach($n->childNodes as $x)$s.=prose($x);
    if ($n->nodeName==='br') return "\n";
    if (!trim($s)) return ' ';
    return match ($n->nodeName) {
        'p','div','section','ul','ol'=>"\n".trim($s)."\n",
        'h2','h3','h4','h5','h6'=>"\n## ".trim(str_replace('**','',$s))."\n",
        'b','strong'=>'**'.trim($s).'** ',
        'li'=>"\n".(str_contains(trim($s),"\n")?'':'- ').trim($s)."\n",
        'td','th'=>trim($s).' · ','tr'=>"\n".trim($s)."\n",default=>$s
    };
}
foreach ($urls as $url) {
    $file=$dir.'/'.str_replace('/','_',trim(explode('/en/',$url)[1],'/')).'.html';
    if(!file_exists($file))continue;
    $dom=new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">'.file_get_contents($file),LIBXML_NONET);
    $x=new DOMXPath($dom);
    $read=fn($q)=>cleaned($x->evaluate('string(//main'.$q.')'));
    $name=$read('//h1');
    $cat=$read('//div[contains(@class,"ariane")]//a[1]');
    $price=$read('//p[contains(@class,"rates__price")]');
    $term=$read('//span[starts-with(normalize-space(text()),"*")]');
    $img=$read('//div[contains(@class,"jcr-product-hero-media")]//img/@src');
    $sections=[];
    foreach($x->query('//main//h2') as $h){
        $heading=cleaned($h->textContent);
        $box=$h->nextSibling;
        while($box && !($box instanceof DOMElement)) $box=$box->nextSibling;
        if(!$box)continue;
        $text=trim(preg_replace(["/[ \t]+\n/",'/\n[ \t]+/','/\n{3,}/','/[ \t]{2,}/'],["\n","\n","\n\n",' '],prose($box)));
        if ($text!=='')$sections[]="## $heading\n".$text;
        $stats['head'][$heading]=1+($stats['head'][$heading]??0);
    }
    $details=implode("\n\n",$sections);
    $stats['term'][$term]=1+($stats['term'][$term]??0);
    $stats['domain'][parse_url($img,PHP_URL_HOST)??'none']=true;
    $rows[]=compact('url','name','cat','price','term','img','details');
}
file_put_contents($dir.'/scan.json',json_encode($rows,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
echo count($rows).' pages '.json_encode($stats).PHP_EOL;


checkExtraction(count($rows)===count($urls) && count($rows)>0,'Pages manquantes');
function checkExtraction($ok,$s){if(!$ok)throw new RuntimeException($s);}
foreach($rows as &$p){
    checkExtraction($p['name'] && $p['cat'] && $p['details'] && str_contains($p['details'],'## Features') &&
        preg_match('/^Rental: Starting from: \$([0-9]+(?:[.,][0-9]{2})?)\*$/D',$p['price'],$m),$p['url']);
    $p['cents']=(int)round((float)str_replace(',','.',$m[1])*100);
    $p['term']=match($p['term']){
        '*for a 24 hour rental'=>'day','*for a 1 week rental','*For a 7 day rental'=>'week',
        '*daily rate, minimum 10-day rental required'=>'ten',default=>throw new RuntimeException($p['url'].' '.$p['term'])
    };
    unset($p['price']);
}
unset($p);
file_put_contents($dir.'/catalog.json',json_encode($rows,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
echo json_encode(array_count_values(array_column($rows,'term'))).PHP_EOL;
