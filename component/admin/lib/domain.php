<?php
namespace LX;

date_default_timezone_set('America/Toronto');
const TYPES = ['account'=>'Au compte','cash'=>'Sur réception','deposit'=>'Dépôt requis','hold'=>'Bloqué','other'=>'Autre'];
const LABEL = ['quote'=>'Soumission','order'=>'Commande','booked'=>'Réservation','active'=>'En location','done'=>'Retournée','cancel'=>'Annulée','sale'=>'Vente'];
const LABEL_EN = ['quote'=>'Quote','order'=>'Order','booked'=>'Reservation','active'=>'Rental','done'=>'Returned','cancel'=>'Cancelled','sale'=>'Sale'];
function communicationLanguage(array $input,string $default='fr'):string {
    $language=array_key_exists('language',$input)?$input['language']:$default;
    check(in_array($language,['fr','en'],true),'Choisissez le français ou l’anglais.');
    return $language;
}
function jobLanguage(array $s,array $j):string {
    return $j['language']??$s['customers'][$j['cid']]['language']??'fr';
}
function englishCad(int $amount):string {return '$'.number_format($amount/100,2,'.',',').' CAD';}
function check($ok,string $error):void {if (!$ok) throw new \DomainException($error);}
function field(array $in,string $key,int $max=100,bool $required=false):string {
    $v=$in[$key]??'';
    check(is_scalar($v),'Champ invalide.');
    $v=trim((string)$v);
    check(mb_strlen($v)<=$max && (!$required || $v!==''),"Vérifiez le champ « $key ».");
    return $v;
}
function number($v,float $max=1000000,float $min=0):float {
    $v=str_replace([',',' ','$',"\u{a0}"],['.','','',''],(string)$v);
    check(is_numeric($v) && $v>=$min && $v<=$max,"Valeur attendue entre $min et $max.");
    return (float)$v;
}
function countUnits($v,int $min=0):int {
    $n=number($v,10000,$min); check(floor($n)==$n,'Quantité entière requise.'); return (int)$n;
}
function cad(int $n):string {return number_format($n/100,2,',',' ').' $';}
function stamp(string $value):int {
    $d=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value);
    check($d && $d->format('Y-m-d\TH:i')===$value, 'Date ou heure locale invalide.');
    return $d->getTimestamp();
}
function local(int $stamp):string {return date('Y-m-d\TH:i',$stamp);}
function after(int $start,int $days):int {return strtotime("+$days days",$start);}
function token():string {return bin2hex(random_bytes(24));}
function nextId(array $list):int {return $list?max(array_keys($list))+1:1;}
function inCatalog(array $product):bool {
    return empty($product['archivedAt']) && empty($product['hidden']) && !isset($product['reviewLine']) && ($product['stock']>0 || !empty($product['source']));
}
function product(array $p,bool $fromCatalog=false):array {
    $r=['sku'=>mb_strtoupper(field($p,'sku',40,true)),'name'=>field($p,'name',100,true),
        'cat'=>field($p,'cat',60,true),'details'=>field($p,'details',30000),
        'stock'=>countUnits($p['stock']??0),'service'=>countUnits($p['service']??0),
        'saleStock'=>countUnits($p['saleStock']??0),'pic'=>(int)number($p['pic']??6,6),
        'serviceNote'=>field($p,'serviceNote',240)];
    check($r['service']<=$r['stock'],'Trop d’unités en entretien.');
    foreach(['half','day','week','month','price'] as $f) $r[$f]=(int)round(number($p[$f]??0)*100);
    // Only existing catalogue entries can use a partial rate sheet. saveProduct
    // independently requires a positive price for the published duration.
    check(!$r['stock'] || $fromCatalog || !partialRates($r),'Indiquez les quatre tarifs de location.');
    check(!$r['saleStock'] || $r['price']>0,'Prix de vente obligatoire.');
    return $r;
}
function customerAddress(array $p,bool $public):array {
    // Earlier versions sent a single free-form line. Keep it intact on older clients.
    if (!$public && !array_intersect_key($p,array_flip(['street','city','province','postal']))) {
        return ['address'=>field($p,'address',200)];
    }
    $street=field($p,'street',$public?90:200,$public);
    $city=field($p,'city',50,$public);
    $province=field($p,'province',35,$public);
    $postal=mb_strtoupper(field($p,'postal',15,$public));
    if (preg_match('/^([A-Z]\d[A-Z])\s*(\d[A-Z]\d)$/D',$postal,$m)) $postal=$m[1].' '.$m[2];
    $address=implode(', ',array_filter([$street,$city,trim($province.' '.$postal)],'strlen'));
    check(mb_strlen($address)<=200,'Limitez l’adresse complète à 200 caractères.');
    return compact('street','city','province','postal','address');
}
function customer(array $p, bool $public=false):array {
    $r=['language'=>communicationLanguage($p),'name'=>field($p,'name',100,true),'email'=>strtolower(field($p,'email',150,$public)),
        'phone'=>field($p,'phone',24),'type'=>$public?'cash':field($p,'type'),
        'note'=>$public?'':field($p,'note',500),'channel'=>$public?'email':field($p,'channel')]+customerAddress($p,$public);
    check(isset(TYPES[$r['type']]) && in_array($r['channel'],['email','sms','both','none'],true),'Type ou canal invalide.');
    check(!$r['email'] || filter_var($r['email'],FILTER_VALIDATE_EMAIL),'Courriel invalide.');
    check(!$r['phone'] || preg_match('/^\+?[\d ().-]{7,24}$/D',$r['phone']),'Téléphone invalide.');
    check($r['email'] || !in_array($r['channel'],['email','both']),'Ajoutez un courriel pour les avis.');
    check($r['phone'] || !in_array($r['channel'],['sms','both']),'Ajoutez le numéro pour les SMS.');
    $r['consent']=!$public && !empty($p['consent']);
    if ($r['consent'] && in_array($r['channel'],['sms','both'])) {
        check((bool)preg_match('/^\+?1?\d{10}$/D',preg_replace('/[\s().-]/','',$r['phone'])),'Pour les SMS, inscrivez un numéro nord-américain complet.');
    }
    $r['kind']=field($p,'kind',12)?:'other';
    check(in_array($r['kind'],['business','person','other'],true),'Type de compte inconnu.');
    return $r;
}
// Evaluate the peak simultaneous demand, not the sum of unrelated bookings.
function peak(array $s,int $pid,int $from,int $to,int $skip=0):int {
    $events=[];
    foreach ($s['jobs'] as $k=>$j) {
        if ($k==$skip || !in_array($j['state'],['active','booked'],true)) continue;
        $end=$j['end'];
        if ($j['state']==='active' && $end<=$s['now']) $end=PHP_INT_MAX;
        if (!empty($j['pending']['until'])) $end=max($end,$j['pending']['until']);
        if ($j['start'] >= $to || $end <= $from) continue;
        foreach ($j['lines'] as $l) if ($l['pid']==$pid) {
            $a=max($from,$j['start']);
            $events[$a]=($events[$a]??0)+$l['qty'];
            $events[$end]=($events[$end]??0)-$l['qty'];
        }
    }
    ksort($events,SORT_NUMERIC); $n=$max=0;
    foreach ($events as $delta) {$n+=$delta;$max=max($max,$n);}
    return $max;
}
function available(array $s,int $pid,int $from,int $to,int $skip=0):int {
    $p=$s['products'][$pid];
    // Honour an already confirmed booking or an extension of an existing rental.
    if (!empty($p['archivedAt']) && !in_array($s['jobs'][$skip]['state']??'',['booked','active'],true)) return 0;
    return max(0,$p['stock']-$p['service']-peak($s,$pid,$from,$to,$skip));
}
function reserve(array $s,array $j,int $end): void {
    check($s['customers'][$j['cid']]['type']!=='hold','Compte bloqué. Vérifiez la fiche client.');
    foreach($j['lines'] as $l) {
        $n=available($s,$l['pid'],$j['start'],$end,$j['id']);
        check($n>=$l['qty'],"{$l['name']} · $n disponible(s) pour cette période.");
    }
}
function duration(int $from,int $to):array {
    check($to>$from && $to<=after($from,1092),'Durée invalide. Vérifiez le début et le retour.');
    // Calendar days in Toronto, including daylight saving changes.
    $a=(new \DateTimeImmutable())->setTimestamp($from);
    $b=(new \DateTimeImmutable())->setTimestamp($to);
    $days=$a->diff($b)->days;
    $rest=$to-after($from,$days);
    return [$days+($rest>14400?1:0),$rest>0 && $rest<=14400?1:0];
}
function partialRates(array $p):bool {
    return min($p['half'],$p['day'],$p['week'],$p['month'])===0;
}
// Only combine exact, priced periods. A missing price is never a zero-dollar
// cap, a discount or an inferred rate. Full rate sheets keep their usual caps.
function exactRate(array $p,int $days,int $halves):?int {
    $amount=0;
    foreach ([28=>'month',7=>'week',1=>'day'] as $length=>$field) {
        if (!$p[$field])continue;
        $amount+=intdiv($days,$length)*$p[$field];
        $days%=$length;
    }
    if ($days || ($halves && !$p['half'])) return null;
    return $amount+$halves*$p['half'];
}
function rate(array $l,int $days,int $halves):int {
    if (partialRates($l)) {
        $amount=exactRate($l,$days,$halves);
        check($amount!==null && $amount>0,'Aucun tarif pour cette durée. Vérifiez la période de location.');
        return $l['qty']*$amount;
    }
    $cycles=intdiv($days,28); $rest=$days%28;
    $tail=($rest%7)*$l['day']+$halves*$l['half'];
    return $l['qty']*($cycles*$l['month']+min($l['month'],intdiv($rest,7)*$l['week']+min($l['week'],$tail)));
}
function calculate(array &$j):void {
    [$days,$half]=duration($j['start'],$j['baseEnd']);
    $net=0;
    foreach ($j['lines'] as &$l) {
        $l['amount']=$j['sale']?$l['price']*$l['qty']:rate($l,$days,$half);
        $net+=$l['amount'];
    }
    $j['net']=$net+array_sum(array_column($j['extensions'],'net'))+$j['late'];
    $j['total']=gross($j,$j['net']);
}
function gross(array $j,int $net):int {return $net+(int)round($net*$j['tax']/100);}
function paid(array $j):int {return array_sum(array_column($j['payments'],'amount'));}
function billed(array $j):int {return array_sum(array_column($j['bills'],'amount'));}
function handoff(array $in,array $client,bool $legacy=false):array {
    // Preserve legacy orders that used a single free-text dispatch field.
    if ($legacy && !isset($in['handoff'])) {
        $delivery=field($in,'delivery',200);
        return ['handoff'=>$delivery!==''?'delivery':'pickup','destination'=>$delivery!==''?'other':'',
            'delivery'=>$delivery,'driver'=>field($in,'driver',80)];
    }
    $mode=field($in,'handoff',12,true);
    check(in_array($mode,['pickup','delivery'],true),'Choisissez la livraison ou le ramassage.');
    if ($mode==='pickup') return ['handoff'=>'pickup','destination'=>'','delivery'=>'','driver'=>''];
    $choice=field($in,'destination',12,true);
    check(in_array($choice,['customer','other'],true),'Choisissez une adresse de livraison.');
    $address=$choice==='customer'?field($client,'address',200):field($in,'delivery',200);
    check($address!=='','Indiquez une adresse de livraison ou complétez la fiche client.');
    return ['handoff'=>'delivery','destination'=>$choice,'delivery'=>$address,'driver'=>field($in,'driver',80)];
}
function requestPeriod(array $in,int $now):array {
    $date=field($in,'pickupDate',10,true);
    $time=field($in,'pickupTime',5,true);
    $start=stamp($date.'T'.$time);
    check($start>=$now-59,'Choisissez une date et une heure à venir.');
    $period=field($in,'period',10,true);
    $days=match ($period) {
        'half'=>0,'day'=>1,'week'=>7,'month'=>28,
        'custom'=>countUnits($in['days']??0,1),
        default=>throw new \DomainException('Choisissez la durée de location.')
    };
    $end=$days?after($start,$days):$start+14400;
    duration($start,$end);
    return compact('start','end')+['duration'=>$days?($days.' jour'.($days>1?'s':'')):'Demi-journée (4 h)'];
}
function invoiceParty(array $s,array $j):array {
    $c=$s['customers'][$j['cid']];
    return ['name'=>$c['name'],'address'=>$c['address'],'handoff'=>$j['handoff']??($j['delivery']?'delivery':'pickup'),
        'delivery'=>$j['delivery']??''];
}
function addJob(array &$s,array $in,bool $sample=false,array $binding=['env'=>'simulation']):int {
    $cid=(int)($in['cid']??0); $state=field($in,'state');
    check(isset($s['customers'][$cid]) && in_array($state,['quote','order','booked','active','sale'],true),'Sélectionnez le client et le type de document.');
    $sale=$state==='sale';
    $override=$in['jobLanguage']??'';
    check(in_array($override,['','fr','en'],true),'Langue du dossier invalide.');
    $start=$sale?$s['now']:stamp(field($in,'start'));
    $end=$sale?after($start,1):stamp(field($in,'end'));
    if (!$sample && in_array($state,['active','booked'])) {
        check($end>$s['now'],'Le retour doit être à venir.');
        check($state!=='active' || $start<=$s['now']+60,'Pour un départ futur, choisissez Réservation.');
    }
    $dispatch=handoff($in,$s['customers'][$cid],true);
    $lines=[]; $raw=$in['lines']??[];
    check(is_array($raw) && count($raw)>0 && count($raw)<=50,'Choisissez de 1 à 50 produits.');
    foreach ($raw as $item) {
        $pid=(int)($item['pid']??0);
        check(isset($s['products'][$pid]) && !isset($lines[$pid]),'Produit absent ou en double. Ajustez la quantité.');
        $p=$s['products'][$pid]; $qty=countUnits($item['qty']??0,1);
        check(empty($p['archivedAt']),'Équipement archivé. Choisissez un autre équipement ou restaurez la fiche.');
        if (!$sale && ($p['term']??'')==='ten') check($end>=after($start,10),'Minimum de 10 jours pour '.$p['name'].'.');
        if (!$sale && partialRates($p)) {
            [$days,$half]=duration($start,$end);
            $until=after($start,$days);
            if ($half)$until=strtotime('+4 hours',$until);
            check($until===$end && exactRate($p,$days,$half)>0,
                $p['name'].' · Durée sans tarif. Choisissez une période complète au tarif indiqué.');
        }
        check($sale?$qty<=$p['saleStock']:$p['stock']>0,'Stock insuffisant pour '.$p['name']);
        if ($sale) $s['products'][$pid]['saleStock']-=$qty;
        $lines[$pid]=compact('pid','qty')+array_intersect_key($p,array_flip(['sku','name','cat','pic','half','day','week','month','price']));
    }
    $id=max(1001,nextId($s['jobs'])); $lines=array_values($lines);
    $j=compact('id','state','cid','lines','start','end','sale')+$dispatch+['baseEnd'=>$end,'late'=>0,
        'note'=>field($in,'note',500),
        'tax'=>$s['config']['tax'],'percent'=>$s['config']['percent'],'token'=>token(),'response'=>'',
        'payments'=>[],'bills'=>[],'extensions'=>[],'reminders'=>0,'pending'=>null,'created'=>$s['now']];
    // An empty override follows the customer for future notices and invoices.
    if ($override!=='') $j['language']=$override;
    calculate($j);
    if (in_array($state,['active','booked'])) reserve($s,$j,$end);
    if ($sale) check($s['customers'][$cid]['type']!=='hold','Compte bloqué.');
    $j['gateway']=$binding;
    $s['jobs'][$id]=$j;
    if (!$sample && in_array($state,['active','booked','sale'])) notify($s,$id,$sale?'Commande de vente':'Confirmation de location',
        $sale?'Sales order':($state==='booked'?'Reservation confirmation':'Rental confirmation'));
    return $id;
}
function notify(array &$s,int $id,string $fr,string $en,bool $reminder=false):void {
    $j=$s['jobs'][$id]; $c=$s['customers'][$j['cid']];
    if ($c['channel']==='none') return;
    $language=jobLanguage($s,$j);
    $english=$language==='en';
    $subject=$english?$en:$fr;
    $body="$subject · L-$id\n".implode(', ',array_map(fn($l)=>$l['qty'].' × '.$l['name'],$j['lines']));
    if (!$j['sale']) $body.=sprintf($english?"\nFrom %s to %s (Toronto)":"\nDu %s au %s (Toronto)",date('Y-m-d H:i',$j['start']),date('Y-m-d H:i',$j['end']));
    $due=$j['total']-paid($j);
    $body.=$english?"\nTotal ".englishCad($j['total']).' · Balance '.englishCad($due):"\nTotal ".cad($j['total']).' · Solde '.cad($due);
    foreach ($c['channel']==='both'?['email','sms']:[$c['channel']] as $channel) {
        $to=$c[$channel==='sms'?'phone':'email'];
        $key=nextId($s['messages']);
        $s['messages'][$key]=compact('id','subject','body','channel','to','reminder','language')+['at'=>$s['now'],'status'=>'En attente','key'=>$key];
    }
}
function invoice(array &$s,array &$j,int $amount,string $title,string $englishTitle='Invoice'):void {
    if ($amount<=0) return;
    $language=jobLanguage($s,$j);
    $j['bills'][]=['number'=>'F-'.(++$s['serial']),'at'=>$s['now'],'language'=>$language,
        'title'=>$language==='en'?$englishTitle:$title,'amount'=>$amount,'party'=>invoiceParty($s,$j)];
    notify($s,$j['id'],$title,$englishTitle);
}
function tick(array &$s):void {
    foreach ($s['jobs'] as &$j) {
        if ($j['state']!=='active') continue;
        $id=$j['id']; $remaining=$j['end']-$s['now'];
        // A half-day rental starts inside the five-hour window. Send only the
        // one-hour reminder, never a second message at checkout or after expiry.
        $first=$j['reminders']===0 && $remaining<=18000 && $j['end']-max($j['start'],$j['created'])>18000;
        $last=$remaining<=3600 && $j['reminders']<2 && $s['now']-($j['lastReminder']??$j['created'])>=3600;
        if ($remaining>0 && !$j['response'] && ($first || $last)) {
            $j['reminders']++;
            $j['lastReminder']=$s['now'];
            $counter=($j['gateway']['env']??'')==='counter';
            notify($s,$id,$counter?'Rappel de retour · confirmer ou demander le ramassage':'Rappel de retour · confirmer ou prolonger',
                $counter?'Return reminder · confirm your return or request pickup':'Return reminder · confirm your return or extend your rental',true);
        }
        $cycle=array_sum(array_map(fn($l)=>partialRates($l)?rate($l,28,0):$l['month']*$l['qty'],$j['lines']));
        for ($n=1;$n<=39 && after($j['start'],28*$n)<=min($j['end'],$s['now']);$n++) {
            $target=min($j['total'],gross($j,$cycle*$n));
            invoice($s,$j,$target-billed($j),"Facture périodique · cycle $n de 28 jours","Rental invoice · 28-day cycle $n");
        }
    }
    unset($j);
    foreach ($s['requests'] as &$r) {
        if (!$r['watch'] || $r['ready'] || $r['handled']) continue;
        foreach ($r['pids'] as $p) if (!available($s,$p,$s['now'],$s['now']+1)) continue 2;
        $r['ready']=true;
        $key=nextId($s['messages']);
        $language=$s['customers'][$r['cid']]['language']??'fr';
        $english=$language==='en';
        $s['messages'][$key]=['key'=>$key,'id'=>0,'language'=>$language,'channel'=>'email','to'=>$s['customers'][$r['cid']]['email'],
            'subject'=>$english?'Equipment availability':'Disponibilité','body'=>($english?'Equipment available on request · ':'Équipement disponible sur demande · ').implode(', ',array_map(fn($p)=>$s['products'][$p]['name'],$r['pids'])),
            'at'=>$s['now'],'status'=>'En attente'];
    }
}
