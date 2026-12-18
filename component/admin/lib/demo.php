<?php
namespace LX;
require_once __DIR__.'/store.php';

// Entirely session-scoped. Never open the shared store, settings or a payment gateway.
function runDemo(array &$session,string $a,array $in,bool $admin,int $now):array {
    check($a!=='branding' && !str_starts_with($a,'channels.') && !str_starts_with($a,'review.') && !str_starts_with($a,'square.') && !str_starts_with($a,'_') && $a!=='tick','Opération indisponible en démonstration.');
    if ($a==='import') {
        $file=$in['file']??'';
        check(is_string($file) && strlen($file)<=135000 && !str_starts_with((string)base64_decode($file,true),'PK'),
            'Pour la démo, choisissez un CSV de 100 Ko maximum.');
    }
    $s=$session['demo']??seed($now);
    $s['now']=$now;
    if(str_starts_with($a,'mail.')){
        check($admin && in_array($a,['mail.preview','mail.send'],true) && empty($in['real']),'Simulation uniquement.');
        check((int)($in['version']??0)===$s['version'],'Actualisez les groupes.');
        if($a==='mail.preview')return ['result'=>mailingDraft($s,$in,[])];
        $id=stageMailing($s,$in,[],'Démo');
        check(strlen(serialize($s))<1000000,'Espace de démonstration plein.');
        $session['demo']=$s;
        return ['result'=>compact('id'),'data'=>present($s,true,[],['drivers'=>['alex'=>'Alex','sam'=>'Sam']])];
    }
    $readonly=in_array($a,['read','availability','verify'],true);
    if ($admin && !$readonly) check((int)($in['version']??0)===$s['version'],'Données modifiées. Actualisez la page.');
    tick($s);
    $drivers=['alex'=>'Alex','sam'=>'Sam'];
    if ($admin && in_array($a,['route.assign','proof.view','proof.add'],true)) {
        $result=routeOperation($s,$a,$in,['actor'=>'Démo','drivers'=>$drivers],'');
        if ($a==='proof.view')return ['result'=>$result];
    } else $result=action($s,$a,$in,$admin,['demo'=>true]);
    if ($a==='availability') return $result;
    if (!$readonly) {tick($s); $s['version']++;}
    foreach ($s['messages'] as &$message) if ($message['status']==='En attente') $message['status']='Simulé';
    unset($message);
    check(count($s['products'])<=250 && strlen(serialize($s))<1000000,'Espace de démonstration plein. Réinitialisez la démo depuis Mon espace.');
    $response=['result'=>$result,'data'=>present($s,$admin,$in,['drivers'=>$drivers,'demo'=>true])];
    $session['demo']=$s;
    return $response;
}
