<?php
namespace LX;

function sheet(string $bytes,bool $indexed=false):array {
    check(class_exists(\ZipArchive::class) && function_exists('simplexml_load_string'),'Excel indisponible sur ce serveur. Utilisez un CSV.');
    $file=tempnam(sys_get_temp_dir(),'lx-');
    file_put_contents($file,$bytes);
    $zip=new \ZipArchive();
    try {
        check($zip->open($file)===true,'Classeur illisible.');
        $xml=function(string $name) use($zip) {
            $part=$zip->statName($name);
            check($part && $part['size']<8000000,'Feuille absente ou trop volumineuse.');
            $str=$zip->getFromName($name,8000000);
            check(stripos($str,'<!DOCTYPE')===false && stripos($str,'<!ENTITY')===false,'Fichier XML non accepté.');
            $doc=@simplexml_load_string($str,\SimpleXMLElement::class,LIBXML_NONET|LIBXML_NOCDATA);
            check($doc!==false,'Format de feuille non pris en charge.');
            return $doc;
        };
        $strings=[];
        if ($zip->locateName('xl/sharedStrings.xml')!==false) {
            foreach ($xml('xl/sharedStrings.xml')->si as $si) {
                $text=(string)$si->t;
                foreach ($si->r as $run) $text.=(string)$run->t;
                $strings[]=$text;
            }
        }
        $rows=[];
        foreach ($xml('xl/worksheets/sheet1.xml')->sheetData->row as $row) {
            $line=[];
            foreach ($row->c as $cell) {
                if (!preg_match('/^([A-Z])\d+$/',(string)$cell['r'],$m)) continue;
                $line[ord($m[1])-65]=match((string)$cell['t']) {
                    's'=>$strings[(int)$cell->v]??'','inlineStr'=>(string)$cell->is->t,default=>(string)$cell->v
                };
            }
            if ($line && $indexed) {
                $index=(int)$row['r'];
                check($index>0 && !isset($rows[$index]),'Numéro de ligne Excel invalide ou répété.');
                $rows[$index]=$line;
            } elseif ($line) $rows[]=$line;
            check(count($rows)<=2001,'Maximum 2 000 lignes par import.');
        }
        $zip->close();
        return $rows;
    } finally {@unlink($file);}
}
function importStock(array &$s,array $in):array {
    $bytes=base64_decode($in['file']??'',true);
    check($bytes!==false && strlen($bytes)<=5000000,'Fichier invalide ou supérieur à 5 Mo.');
    if (str_starts_with($bytes,'PK')) $rows=sheet($bytes);
    else {
        $str=preg_replace('/^\xEF\xBB\xBF/','',$bytes);
        if (!mb_check_encoding($str,'UTF-8')) $str=mb_convert_encoding($str,'UTF-8','Windows-1252');
        $fp=fopen('php://memory','r+'); fwrite($fp,$str); rewind($fp);
        $first=fgets($fp)?:'';rewind($fp);
        $sep=str_contains($first,"\t")?"\t":(str_contains($first,';')?';':',');
        $rows=[];
        while (($row=fgetcsv($fp,0,$sep,'"',''))!==false) {
            if (array_filter($row,fn($x)=>$x!==null && trim($x)!=='')) $rows[]=$row;
            check(count($rows)<=2001,'Maximum 2 000 lignes par import.');
        }
        fclose($fp);
    }
    check(count($rows)>=2,'Classeur vide.');
    $aliases=['sku'=>['code','sku','item','noitem','reference'],'name'=>['nom','name','description','produit'],
        'cat'=>['categorie','category','groupe'],'stock'=>['quantite','qty','stock','qte'],'half'=>['demijournee','demijour','half'],
        'day'=>['jour','journee','day','daily'],'week'=>['semaine','week','weekly'],'month'=>['28jours','mois','month','monthly'],
        'price'=>['prixvente','vente','price'],'saleStock'=>['stockvente'],'details'=>['details']];
    $cols=[];
    foreach(array_shift($rows) as $i=>$title) {
        $key=preg_replace('/[^a-z0-9]/','',strtr(mb_strtolower($title),['é'=>'e','è'=>'e','ê'=>'e','à'=>'a']));
        foreach ($aliases as $k=>$names) if (in_array($key,$names,true)) $cols[$k]=$i;
    }
    foreach (['sku','name','cat','stock','day'] as $key) check(isset($cols[$key]),'Colonne manquante. Utilisez le modèle fourni.');
    $seen=[]; $ids=array_column($s['products'],'id','sku'); $updated=0;
    foreach($rows as $i=>$line) {
        try {
            $p=[];
            foreach($cols as $k=>$col) if (trim($line[$col]??'')!=='') $p[$k]=trim($line[$col]);
            $sku=mb_strtoupper(field($p,'sku',40,true));
            check(!isset($seen[$sku]),"Code $sku en double.");
            $seen[$sku]=true;
            $id=$ids[$sku]??0; $old=$s['products'][$id]??[]; $updated+=(int)!!$id;
            check(!isset($old['reviewLine']),'Modifiez cet équipement dans l’inventaire complet.');
            check(!isset($old['source']),'Utilisez la fiche du catalogue pour modifier ce produit.');
            $day=number($p['day']??'',1000000,0.01);
            check(isset($p['stock']),'Stock requis.');
            $p+=['half'=>round(.75*$day,2),'week'=>4*$day,'month'=>12*$day,
                'price'=>($old['price']??0)/100,'saleStock'=>$old['saleStock']??0];
            updateProduct($s,product($p+$old),$id);
        } catch (\DomainException $e) {throw new \DomainException('Ligne '.($i+2).' · '.$e->getMessage());}
    }
    return ['notice'=>(count($rows)-$updated).' ajout(s), '.$updated.' mise(s) à jour.'];
}
