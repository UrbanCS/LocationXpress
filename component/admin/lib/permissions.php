<?php
namespace LX;

const STAFF_RIGHTS=['customers','rentals','inventory','billing','links','settings'];
const RIGHTS=[...STAFF_RIGHTS,'refunds','audit'];
const ACTION_RIGHTS=[
    'route.assign'=>'rentals','proof.add'=>'rentals','proof.view'=>'rentals',
    'crm.group'=>'customers','crm.members'=>'customers','account.approve'=>'customers','account.disable'=>'customers',
    'customer'=>'customers','handle'=>'customers',
    'product'=>'inventory','product.translate'=>'inventory','product.photos'=>'inventory','product.archive'=>'inventory','product.restore'=>'inventory','import'=>'inventory',
    'create'=>'rentals','move'=>'rentals','dispatch'=>'rentals','return'=>'rentals',
    'send'=>'links','rotate'=>'links',
    'invoice'=>'billing','payment'=>'billing','deposit'=>'billing','cancelLink'=>'billing','verify'=>'billing',
    'refund'=>'refunds','refundCheck'=>'refunds','settings'=>'settings','branding'=>'settings',
];
function canBookInventory(array $ctx):bool {
    $company=$ctx['company']??'';
    if (!$company || !in_array('rentals',$ctx['rights']??[],true)) return false;
    if (!empty($ctx['companyStaff'])) return true;
    return ($ctx['reviewCompany']??'')===$company && ($ctx['reviewBooking']??'')===$company;
}
function canReview(string $op,array $ctx):bool {
    if (in_array($op,['review.reserve','review.availability'],true)) return canBookInventory($ctx);
    if ($op==='review.info' && canBookInventory($ctx)) return true;
    return !empty($ctx['manager']) || (in_array($op,['review.info','review.check'],true)
        && !empty($ctx['reviewCompany']) && $ctx['reviewCompany']===($ctx['company']??''));
}
function authorizeAction(string $op,array $ctx):void {
    if (!empty($ctx['driver'])) {
        check(in_array($op,['read','proof.add','proof.view'],true),'Accès limité à la tournée du jour.');return;
    }
    if (!empty($ctx['joomlaManager']) && in_array($op,['catalog.preview','catalog.publish'],true)) return;
    if (in_array($op,['mail.preview','mail.send'],true)) {
        check(mailingAllowed($ctx['rights']??[]),'Droits sur les clients et les avis requis.');
        return;
    }
    if (in_array($op,['read','availability'],true)) return;
    if (str_starts_with($op,'review.')) {
        check(canReview($op,$ctx),'Accès au relevé privé refusé.');return;
    }
    if (str_starts_with($op,'square.') || str_starts_with($op,'channels.') || $op==='_oauth') {
        check(!empty($ctx['manager']),'Réglages réservés au responsable.');return;
    }
    check(isset(ACTION_RIGHTS[$op]) && in_array(ACTION_RIGHTS[$op],$ctx['rights'],true),
        'Votre accès ne permet pas cette opération. Contactez votre responsable.');
}
function auditChange(array &$s,string $action,string $actor,int $id=0,array $fields=[]):void {
    $s['events'][]=['at'=>$s['now'],'actor'=>$actor,'op'=>$action,'id'=>$id,'fields'=>array_values($fields)];
}
function changedKeys(array $before,array $after):array {
    // Record names of changed fields only. No free text, payment references,
    // personal contact details, credentials or request payloads go into the log.
    $changes=[];
    foreach ($after as $key=>$v) if (($before[$key]??null)!==$v && !in_array($key,['token','pending'],true)) $changes[]=$key;
    return $changes;
}
function recordChange(array &$s,array $before,string $action,array $ctx,int $id):void {
    $actor=$ctx['actor']??match($action){'tick'=>'Planificateur','_hook'=>'Square',default=>'Portail client'};
    if (in_array($action,['read','availability','tick','_hook','verify'],true) && $before===$s) return;
    $bucket=match($action){'customer'=>'customers','product','product.translate','product.photos','product.archive','product.restore'=>'products','inquiry','handle'=>'requests',default=>'jobs'};
    $keys=($action==='settings' || $action==='branding')?changedKeys($before['config'],$s['config']):
        changedKeys($before[$bucket][$id]??[],$s[$bucket][$id]??[]);
    if ($action==='refund' || $action==='refundCheck') $keys=['refunds'];
    if (!in_array($action,['read','availability','tick','_hook'],true)) auditChange($s,$action,$actor,$id,$keys);
    foreach ($s['jobs'] as $key=>$job) {
        if ($key===$id && $bucket==='jobs' && !in_array($action,['read','tick','_hook'],true)) continue;
        if ($job===($before['jobs'][$key]??null)) continue;
        $fields=changedKeys($before['jobs'][$key]??[],$job);
        if ($fields) auditChange($s,'automatic',$actor,$key,$fields);
    }
}
