<?php
namespace LX;
require_once __DIR__.'/domain.php';
require_once __DIR__.'/providers.php';
require_once __DIR__.'/finance.php';
require_once __DIR__.'/brand.php';
require_once __DIR__.'/catalog.php';
require_once __DIR__.'/photos.php';
require_once __DIR__.'/mailings.php';
const PAYMENT_LABELS=['counter'=>'Paiement au comptoir','simulation'=>'Simulation','sandbox'=>'Square Sandbox','production'=>'Square · paiements réels','paused'=>'Paiements suspendus'];

function updateProduct(array &$s,array $p,int $id):int {
    if (!$id) $id=nextId($s['products']);
    else check(isset($s['products'][$id]),'Produit introuvable.');
    check(empty($s['products'][$id]['archivedAt']),'Équipement archivé. Restaurez la fiche avant de la modifier ou de réimporter ce code.');
    $p+=array_intersect_key($s['products'][$id]??[],array_flip(['source','photo','photos','term','offer','accessories','hidden','fr','en']));
    // Only a reservation from the original sheet can create this association.
    // Editing a rental item can never turn it into a public product.
    if (isset($s['products'][$id]['reviewLine'])) {
        $p['reviewLine']=$s['products'][$id]['reviewLine'];
        $p['sku']=$s['products'][$id]['sku'];
    }
    if (isset($p['reviewLine'])) check(!$p['saleStock'] && !$p['price'],'Équipement réservé à la location interne.');
    else check(!str_starts_with($p['sku'],'LX-INV-'),'Ce préfixe est réservé à l’inventaire complet.');
    foreach ($s['products'] as $k=>$old) check($k==$id || $old['sku']!==$p['sku'],'Code en double : '.$p['sku']);
    check($p['stock']-$p['service']>=peak($s,$id,$s['now'],PHP_INT_MAX),
        'Stock déjà engagé pour '.$p['name'].'. Vérifiez les réservations.');
    $s['products'][$id]=$p+['id'=>$id];
    return $id;
}
function paymentRequest(array &$s,array &$j,string $kind):array {
    check(in_array($kind,['day','half','balance'],true),'Option inconnue.');
    check(in_array($j['state'],['active','booked','sale','done'],true),'Document non payable.');
    $until=$j['end']; $net=0;
    if ($kind==='balance') $amount=$j['total']-paid($j);
    else {
        check($j['state']==='active' && $j['end']>$s['now'],'Contactez le comptoir pour modifier ce contrat.');
        $until=$kind==='day'?after($j['end'],1):strtotime('+4 hours',$j['end']);
        reserve($s,$j,$until);
        foreach($j['lines'] as $l) {
            check($l[$kind]>0,'Tarif de prolongation manquant pour '.$l['name'].'.');
            $net+=$l[$kind]*$l['qty'];
        }
        $amount=gross($j,$j['net']+$net)-$j['total'];
    }
    check($amount>0,'Solde nul.');
    return compact('kind','amount','net','until');
}
function settle(array &$s,array &$j,array $p,string $method,string $ref):void {
    $j['pending']=null;
    if ($p['kind']!=='balance') {
        $j['end']=$p['until']; $j['response']=''; $j['reminders']=0;
        $j['extensions'][]=$p+['at'=>$s['now']];
        calculate($j);
    }
    $j['payments'][]=['at'=>$s['now'],'amount'=>$p['amount'],'method'=>$method,'ref'=>$ref,'kind'=>$p['kind']];
    if ($j['sale'] && paid($j)===$j['total']) invoice($s,$j,$j['total']-billed($j),'Facture de vente','Sales invoice');
    notify($s,$j['id'],$p['kind']==='balance'?'Reçu de paiement':'Prolongation confirmée',
        $p['kind']==='balance'?'Payment receipt':'Rental extension confirmed');
}
function action(array &$s,string $a,array $in,bool $admin,array $settings):array {
    $id=(int)($in['id']??0); $now=$s['now'];
    if ($a==='read' || $a==='tick') return [];
    if (!$admin && $a==='inquiry') {
        $key=hash('sha256',($_SERVER['REMOTE_ADDR']??'local').date('YmdH'));
        $s['limits']=array_filter($s['limits'],fn($lim)=>$lim['time']>$now-3600);
        $n=$s['limits'][$key]['n']??0;
        check($n<12 && empty($in['website']) && !empty($in['consent']),'Impossible de transmettre cette demande. Vérifiez le formulaire ou réessayez plus tard.');
        $s['limits'][$key]=['time'=>$now,'n'=>$n+1];
        $pids=array_unique(array_map('intval',(array)($in['pids']??[])));
        check($pids && count($pids)<=30,'Sélectionnez les produits.');
        foreach ($pids as $pid) check(isset($s['products'][$pid]) && inCatalog($s['products'][$pid]),'Produit inconnu.');
        $c=customer($in,true);
        $address=$c['address'];
        $period=requestPeriod($in,$now);
        $dispatch=handoff(['driver'=>'']+$in,$c);
        unset($dispatch['driver']);
        // Never update or disclose an existing customer on an unverified public request.
        $cid=nextId($s['customers']); $s['customers'][$cid]=$c+compact('cid')+['id'=>$cid,'lead'=>true];
        $id=nextId($s['requests']); $pids=array_values($pids);
        $s['requests'][$id]=compact('id','cid','pids')+$period+$dispatch+['address'=>$address,'at'=>$now,'body'=>field($in,'body',600,true),
          'watch'=>!empty($in['watch']),'ready'=>false,'handled'=>false,'source'=>field($in,'source',90)];
        return ['notice'=>$c['language']==='en'?'Request received.':'Demande enregistrée.','requestId'=>$id];
    }
    if ($admin) {
        switch($a) {
            case 'crm.group':case 'crm.members':case 'account.approve':case 'account.disable':
                return manageContacts($s,$a,$in,$settings);
            case 'branding':
                applyBrand($s,$in);return [];
            case 'product':
                $id=saveProduct($s,$in,$id);
                if(array_key_exists('gallery',$in))editPhotos($s['products'][$id],$in,$settings);
                return compact('id');
            case 'product.photos':
                check(is_int($in['id']??null) && isset($s['products'][$id]) && empty($s['products'][$id]['archivedAt']),'Équipement introuvable ou archivé.');
                $p=$s['products'][$id];
                if(isset($in['texts']))$p=array_replace($p,equipmentTexts($p,$in['texts']));
                editPhotos($p,$in,$settings);
                $s['products'][$id]=$p;
                return ['id'=>$id,'notice'=>'Fiche et photos enregistrées.'];
            case 'product.translate':
                return translateEquipment($s,$in);
            case 'product.archive':case 'product.restore':
                check(is_int($in['id']??null),'Sélectionnez un équipement.');
                return archiveProduct($s,$id,$a==='product.archive');
            case 'import':
                require_once __DIR__.'/import.php';
                return importStock($s,$in);
            case 'customer':
                check(!$id || isset($s['customers'][$id]),'Fiche introuvable.');
                $id=$id?:nextId($s['customers']);
                $c=customer($in+['language'=>$s['customers'][$id]['language']??'fr'])+compact('id');
                $c['mailOptIn']=!empty($in['mailOptIn']) && $c['email']!=='';
                $s['customers'][$id]=$c;
                return compact('id');
            case 'settings':
                $s['config']=['percent'=>number($in['percent'],100),'tax'=>number($in['tax'],100),
                    'company'=>field($in,'company',80,true),'address'=>field($in,'address',180)]+array_intersect_key($s['config'],['logo'=>true]);
                return [];
            case 'create':
                $binding=isset($settings['gateway'])?$settings['gateway']->binding():['env'=>'simulation'];
                if ($binding['env']==='production') {
                    check(($in['paymentMode']??'')==='production' && !empty($in['realOrder']),'Confirmez la création d’un dossier payable en argent réel.');
                }
                if (!empty($in['counter'])) {
                    check($binding['env']==='simulation' && ($in['state']??'')!=='sale','Avis au comptoir indisponibles pour ce dossier.');
                    $c=$s['customers'][(int)($in['cid']??0)]??null;
                    check(!empty($c['consent']) && array_filter(['email','sms'],fn($k)=>in_array($c['channel'],['both',$k],true) && deliveryMode($settings,$k)==='client'),
                        'Vérifiez le consentement du client et activez son canal dans les communications.');
                    $binding=['env'=>'counter'];
                }
                $id=addJob($s,$in,false,$binding);
                $rid=(int)($in['rid']??0);
                if ($rid && ($s['requests'][$rid]['cid']??0)===$s['jobs'][$id]['cid']) $s['requests'][$rid]['handled']=true;
                return compact('id');
            case 'handle':
                check(isset($s['requests'][$id]),'Demande inconnue.');
                $s['requests'][$id]['handled']=true;
                return [];
            case 'availability':
                $from=stamp(field($in,'start')); $to=stamp(field($in,'end')); duration($from,$to);
                $stock=[];
                foreach ($s['products'] as $p) $stock[$p['id']]=available($s,$p['id'],$from,$to);
                return compact('stock');
        }
    }
    check(isset($s['jobs'][$id]) && ($admin || validLink($s['jobs'][$id],$in,$now)),'Accès au dossier refusé.');
    $j=&$s['jobs'][$id]; $state=$j['state'];
    if ($a==='confirm') {
        check($state==='active','Cette location est terminée.');
        $j['response']=!empty($in['pickup'])?'Ramassage demandé':'Retour confirmé';
        return [];
    }
    if ($a==='verify' || ($admin && $a==='cancelLink')) {
        $english=!$admin && jobLanguage($s,$j)==='en';
        if (!$j['pending']) return ['notice'=>$english?'File updated.':'Dossier actualisé.'];
        check(!empty($j['pending']['env']),'Vérifiez cet ancien lien dans Square.');
        $result=$settings['gateway']->reconcile($s,$id,$a==='cancelLink');
        return ['notice'=>$english?match($result){
            'paid'=>'Payment confirmed by Square.','cancelled'=>'Link cancelled. No payment recorded.',
            default=>'Payment pending confirmation.'}:match($result){
            'paid'=>'Paiement confirmé par Square.','cancelled'=>'Lien annulé. Aucun paiement inscrit.',
            default=>'Paiement en attente de confirmation.'}];
    }
    check(!$j['pending'],'Un paiement Square est en cours de vérification.');
    if ($a==='checkout') {
        check((int)($in['end']??0)===$j['end'],'Le contrat a changé. Actualisez la page.');
        $p=paymentRequest($s,$j,field($in,'kind'));
        check((int)$in['amount']===$p['amount'],'Montant modifié. Actualisez la page.');
        $env=$j['gateway']['env']??'simulation';
        check($env!=='counter','Ce dossier se règle au comptoir.');
        if ($env!=='simulation') {
            check(($in['paymentMode']??'')===$env && empty($in['simulate']),'Vérifiez le mode de paiement.');
            $j['pending']=$p+$settings['gateway']->start($j,$p);
            return ['redirect'=>$j['pending']['url']];
        }
        check(!empty($in['simulate']),'Confirmez la simulation.');
        settle($s,$j,$p,'Simulation','D-'.bin2hex(random_bytes(4)));
        return [];
    }
    check($admin,'Accès réservé au personnel.');
    switch ($a) {
        case 'deposit':
            deposit($s,$j,$in);break;
        case 'refund':
            prepareRefund($s,$j,$in);break;
        case 'move':
            $dest=field($in,'dest');
            $choices=['quote'=>['order','booked','cancel'],'order'=>['booked','active','cancel'],'booked'=>['active','cancel'],'sale'=>['cancel']];
            check(in_array($dest,$choices[$state]??[],true),'Changement de statut impossible.');
            if ($dest==='cancel') {
                check(!held($j),'Réglez d’abord le dépôt de garantie.');
                check(!paid($j) && !billed($j),'Dossier déjà payé ou facturé.');
                if ($j['sale']) foreach ($j['lines'] as $l) $s['products'][$l['pid']]['saleStock']+=$l['qty'];
            } elseif (in_array($state,['quote','order'],true)) {
                foreach ($j['lines'] as $line)check(empty($s['products'][$line['pid']]['archivedAt']),
                    'Restaurez l’équipement archivé avant de confirmer ce dossier.');
            }
            if (in_array($dest,['booked','active'])) {
                check($j['end']>$now,'Dates dépassées. Créez une nouvelle réservation.');
                check($dest!=='active' || $j['start']<=$now+60,'Le départ est prévu plus tard.');
                reserve($s,$j,$j['end']);
            }
            $j['state']=$dest;
            notify($s,$id,$dest==='cancel'?'Annulation':'Confirmation · '.LABEL[$dest],$dest==='cancel'?'Cancellation':'Confirmation · '.LABEL_EN[$dest]);
            break;
        case 'send':
            check($s['customers'][$j['cid']]['channel']!=='none','Aucun canal sur la fiche client.');
            notify($s,$id,LABEL[$state].' L-'.$id,LABEL_EN[$state].' L-'.$id);
            break;
        case 'invoice':
            check(in_array($state,['sale','active','done','booked']),'Confirmez la réservation avant de facturer.');
            check($j['total']>billed($j),'Déjà facturé.');
            invoice($s,$j,$j['total']-billed($j),'Facture');
            break;
        case 'return':
            check($state==='active','La location doit être en cours.');
            $j['returned']=$now; $j['state']='done';
            $j['hours']=(int)ceil(max(0,$now-$j['end'])/3600);
            $j['late']=(int)round(array_sum(array_map(fn($l)=>$l['day']*$l['qty'],$j['lines']))*$j['percent']*$j['hours']/100);
            calculate($j);
            invoice($s,$j,$j['total']-billed($j),'Facture de retour','Final rental invoice');
            break;
        case 'payment':
            $p=paymentRequest($s,$j,'balance');
            $p['amount']=(int)round(number($in['value'],$p['amount']/100,0.01)*100);
            $method=field($in,'method');
            check(in_array($method,['Comptant','Virement','Terminal externe']),'Mode invalide.');
            settle($s,$j,$p,$method,'R-'.bin2hex(random_bytes(4)));
            break;
        case 'dispatch':
            $oldDelivery=$j['delivery'];
            $j=array_replace($j,handoff($in,$s['customers'][$j['cid']],true));
            if ($oldDelivery!==$j['delivery']) unset($j['route']);
            break;
        case 'rotate':
            $j['token']=token(); break;
        default: check(false,'Action inconnue.');
    }
    return compact('id');
}
function validLink(array $j,array $in,int $now):bool {
    return $j['state']!=='cancel' && $now<after($j['end'],30) && hash_equals($j['token'],field($in,'token',64));
}
function present(array $s,bool $admin,array $in,array $settings):array {
    $gateway=$settings['gateway']??null;
    $mode=$gateway?->mode()??'simulation';
    $out=['now'=>$s['now'],'config'=>$s['config'],'mode'=>$mode,'square'=>PAYMENT_LABELS[$mode],'version'=>$s['version']];
    if (!empty($settings['invoiceProfile'])) $out['invoiceProfile']=$settings['invoiceProfile'];
    foreach ($s['products'] as $pid=>$p) {
        if($admin || inCatalog($p))$p=photoView($p,$admin,$settings);
        $p['free']=available($s,$pid,$s['now'],$s['now']+1);
        if ($admin) $s['products'][$pid]=$p;
        elseif (inCatalog($p)) {
            $out['products'][$pid]=array_intersect_key($p,array_flip(['name','id','cat','details','pic','free','sku','photo','photos','term','offer','source','day']));
            if (isset($p['fr']) && empty($in['token'])) {
                $out['products'][$pid]['fr']=array_intersect_key($p['fr'],array_flip(['name','cat','details','source']));
                if (array_key_exists('source',$p['fr']) && !$p['fr']['source']) unset($out['products'][$pid]['source']);
            }
            if(isset($p['en']) && empty($in['token']))
                $out['products'][$pid]['en']=array_intersect_key($p['en'],array_flip(['name','details']));
            $out['products'][$pid]['accessories']=array_values(array_filter($p['accessories']??[],fn($k)=>isset($s['products'][$k]) && inCatalog($s['products'][$k])));
        }
    }
    if ($admin) {
        $rights=$settings['rights']??RIGHTS;
        $out['mailings']=mailingView($s,$rights);
        unset($s['mailOptOut'],$s['mailings']);
        $out['rights']=$rights;
        $out['drivers']=$settings['drivers']??[];
        if (!array_diff(['billing','customers','links'],$rights)) {
            foreach ($s['accounts']??[] as $id=>$a) $out['registrations'][$id]=array_intersect_key($a,
                array_flip(['id','name','email','kind','phone','language','state','at','cid','until','confirmedAt','mailStatus']));
        }
        $out['payments']=$gateway?->info();
        if (!in_array('audit',$rights,true)) unset($s['events']);
        elseif (isset($s['events'])) $s['events']=array_slice($s['events'],-500);
        if (!in_array('links',$rights,true)) {
            foreach ($s['jobs'] as &$contract) {
                unset($contract['token']);
                if ($contract['pending']) $contract['pending']=['processing'=>true];
            }
            unset($contract);
        }
        $out['canManageChannels']=!empty($settings['canManageChannels']);
        $out['reminderChannels']=array_values(array_filter(['email','sms'],fn($key)=>deliveryMode($settings,$key)==='client' && ($settings['reminders_'.$key]??true)));
        foreach ($s['jobs'] as &$item) {
            publicFinance($item,true);
            if ($item['sale']) $item['payable']=$item['state']==='sale' && $item['total']>paid($item) &&
                ($item['gateway']['env']??'')==='production' && $gateway?->payable($item['gateway']) && $s['now']<after($item['end'],30);
        }
        unset($item);
        $out['deliveryModes']=['email'=>deliveryMode($settings,'email'),'sms'=>deliveryMode($settings,'sms')];
        unset($s['limits'],$s['stockReview'],$s['accounts'],$s['accountLimits'],$s['demoProofs']);
        return $out+$s+['types'=>TYPES,'labels'=>LABEL,'mail'=>!empty($settings['test_email']),'sms'=>!empty($settings['test_sms'])];
    }
    if (!empty($in['token'])) {
        $j=$s['jobs'][(int)($in['id']??0)]??null;
        check($j && validLink($j,$in,$s['now']),'Ce lien est invalide ou expiré.');
        $mode=$j['gateway']['env']??'simulation';
        $out['mode']=$mode;
        $out['square']=PAYMENT_LABELS[$mode];
        $out['disabled']=$mode!=='simulation' && !$gateway?->payable($j['gateway']);
        if (!$out['disabled'] && !$j['pending']) foreach (['half','day','balance'] as $kind) {
            try {$out['options'][]=paymentRequest($s,$j,$kind);} catch (\DomainException) {}
        }
        publicFinance($j,false);
        // Only the requested invoice on a valid private link gets its billing address.
        foreach ($j['bills'] as &$bill) {
            if (($in['invoice']??null)===$bill['number']) {
                $out['invoiceParty']=$bill['party']??invoiceParty($s,$j);
                if (!isset($j['handoff'])) $out['invoiceParty']['delivery']='';
            }
            unset($bill['party']);
        }
        unset($bill);
        $j['language']=jobLanguage($s,$j);
        unset($j['note'],$j['driver'],$j['delivery'],$j['destination'],$j['token'],$j['cid'],$j['gateway'],$j['proofs'],$j['route']);
        $j['pending']=$j['pending']?['url'=>$j['pending']['url']]:null;
        $out['job']=$j; $out['labels']=$j['language']==='en'?LABEL_EN:LABEL;
    }
    return $out;
}
