<?php
namespace LX;
require_once __DIR__.'/vault.php';

// Kept separate from data.json, which is also used by the rental interface.
final class SquareGateway {
    private const URL=['sandbox'=>'https://connect.squareupsandbox.com','production'=>'https://connect.squareup.com'];
    private const VERSION='2026-11-18';
    private array $v=['mode'=>'simulation','apps'=>[]];
    private Vault $vault;
    private string $site;
    public function __construct(string $dir,private array $ctx,private int $now) {
        $this->site=rtrim($ctx['site']??'','/');
        $this->vault=new Vault($dir,'Square');
        $this->v=$this->vault->read($this->v);
    }
    private function write():void {
        $this->vault->write($this->v);
    }
    private function endpoint(string $env,bool $hook=false):string {
        $base=$this->v['apps'][$env]['site']??$this->site;
        $company=$this->ctx['company']??'';
        if ($hook) return $base.catalogPath($company).'&lx=hook&env='.$env;
        // Company authorization is bound to the signed-in staff session and its one-use state.
        if ($company!=='') return $base.'/gestion/?lx=oauth&env='.$env;
        return $base.'/administrator/index.php?option=com_locationxpress&lx=oauth&env='.$env;
    }
    public function mode():string {return $this->v['mode'];}
    public function info():?array {
        if (empty($this->ctx['manager'])) return null;
        $out=['mode'=>$this->mode()];
        foreach (self::URL as $env=>$_) {
            $a=$this->v['apps'][$env]??[];
            $out[$env]=['configured'=>!empty($a['secret']),'signed'=>!empty($a['signature']),
                'callback'=>$this->endpoint($env),'webhook'=>$this->endpoint($env,true),
                'connected'=>!empty($a['access']),'merchant'=>$a['merchant']??'','locations'=>$a['locations']??[],
                'location'=>$a['location']??'','expires'=>$a['expires']??0,'warning'=>$a['warning']??'',
                'lastHook'=>$a['lastHook']??0,'checked'=>$a['checked']??0];
        }
        return $out;
    }
    private function send(string $env,string $path,?array $payload=null,string $method='GET'):array {
        $a=$this->v['apps'][$env];
        $headers=['Content-Type: application/json','Square-Version: '.self::VERSION];
        if ($path==='/oauth2/revoke') $headers[]='Authorization: Client '.$a['secret'];
        elseif ($path!=='/oauth2/token') {
            check(!empty($a['access']),'Connectez votre compte Square.');
            $headers[]='Authorization: Bearer '.$a['access'];
        }
        if ($payload!==null) $method='POST';
        $url=self::URL[$env].$path;
        if (isset($this->ctx['transport'])) return ($this->ctx['transport'])($method,$url,$headers,$payload);
        $h=curl_init($url);
        curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>$headers,CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>8,CURLOPT_CUSTOMREQUEST=>$method]);
        if ($payload!==null) curl_setopt($h,CURLOPT_POSTFIELDS,json_encode($payload,JSON_THROW_ON_ERROR));
        $result=curl_exec($h); $code=curl_getinfo($h,CURLINFO_RESPONSE_CODE);
        check(!in_array($code,[401,403]),'Autorisation Square refusée. Vérifiez les clés ou reconnectez le compte.');
        check($code>=200 && $code<300 && $result,'Réponse Square indisponible. Vérifiez la configuration et réessayez.');
        return json_decode($result,true,64,JSON_THROW_ON_ERROR);
    }
    private function exchange(string $env,?string $code=null):void {
        $a=&$this->v['apps'][$env];
        $grant=$code!==null?['grant_type'=>'authorization_code','code'=>$code]:
            ['grant_type'=>'refresh_token','refresh_token'=>$a['refresh']];
        $r=$this->send($env,'/oauth2/token',$grant+['client_id'=>$a['client'],'client_secret'=>$a['secret']]);
        check(!empty($r['access_token']) && !empty($r['merchant_id']) && !empty($r['expires_at']) &&
            strtotime($r['expires_at'])>$this->now && (!empty($r['refresh_token']) || ($code===null && !empty($a['refresh']))),
            'Réponse OAuth incomplète. Recommencez la connexion.');
        check(empty($a['merchant']) || $a['merchant']===$r['merchant_id'],'Compte différent. Reconnectez le commerçant d’origine ou déconnectez-le d’abord.');
        $a['merchant']=$r['merchant_id']; $a['access']=$r['access_token'];
        $a['refresh']=$r['refresh_token']??$a['refresh']; $a['expires']=strtotime($r['expires_at']);
        $a['refreshed']=$this->now; $a['warning']='';
        if ($code!==null) $a['authorized']=$this->now;
        $this->write();
    }
    private function refresh(string $env):void {
        $a=$this->v['apps'][$env]??[];
        check(!empty($a['access']),'Compte Square déconnecté.');
        if ($a['refreshed']+6*86400<=$this->now || $a['expires']<=$this->now+3600) $this->exchange($env);
    }
    private function locations(string $env):void {
        $this->refresh($env);
        $res=$this->send($env,'/v2/locations');
        $a=&$this->v['apps'][$env]; $a['locations']=[];
        foreach ($res['locations']??[] as $l) {
            if (($l['merchant_id']??'')!==$a['merchant'] || ($l['status']??'')!=='ACTIVE' || ($l['currency']??'')!=='CAD' ||
                !in_array('CREDIT_CARD_PROCESSING',$l['capabilities']??[],true)) continue;
            $a['locations'][$l['id']]=($l['name']??$l['id']).(!empty($l['address']['locality'])?' · '.$l['address']['locality']:'');
        }
        $a['checked']=$this->now;
        $a['warning']=$a['locations']?'':'Aucun établissement actif acceptant les cartes en CAD.';
        if (!empty($a['location']) && !isset($a['locations'][$a['location']])) {
            $a['location']=''; if ($env===$this->mode()) $this->v['mode']='paused';
        }
        $this->write();
    }
    private function clearAccount(string $env,bool $revoked):void {
        $a=&$this->v['apps'][$env];
        foreach (['access','refresh','expires','refreshed','auth','authorized','locations','location','checked'] as $k) unset($a[$k]);
        if (!$revoked) unset($a['merchant']);
        $a['warning']=$revoked?'Autorisation révoquée par Square. Reconnectez le compte.':'';
        if ($this->mode()===$env) $this->v['mode']='paused';
        $this->write();
    }
    private function environment(array $in):string {
        $env=field($in,'env',12,true);
        check(isset(self::URL[$env]),'Environnement inconnu.');
        return $env;
    }
    public function settings(string $op,array $in,array $jobs):array {
        check(!empty($this->ctx['manager']),'Cet accès ne permet pas de configurer Square.');
        $env=$this->environment($in);
        $pending=array_filter($jobs,fn($j)=>($j['pending']['env']??'')===$env || (($j['gateway']['env']??'')===$env && pendingRefund($j)));
        $a=&$this->v['apps'][$env]; $a??=[];
        if ($op==='configure') {
            check(str_starts_with($this->site,'https://') && filter_var($this->site,FILTER_VALIDATE_URL),'Utilisez l’adresse HTTPS du site.');
            check(empty($a['access']) && !$pending,'Déconnectez d’abord le compte Square.');
            $client=field($in,'client',191,true); $secret=field($in,'secret',512,true);
            check((bool)preg_match('/^[a-zA-Z0-9_-]{10,191}$/D',$client) && strlen($secret)>=12 &&
                !preg_match('/\s/',$secret),'Clés Square invalides.');
            check(str_starts_with($client,'sandbox-')===($env==='sandbox'),'Vérifiez l’environnement de l’identifiant Square.');
            $a=['site'=>$this->site,'client'=>$client,'secret'=>$secret,'signature'=>field($in,'signature',512)];
        } elseif ($op==='signature') {
            check(!empty($a['client']),'Configurez l’application Square.');
            $a['signature']=field($in,'signature',512,true); unset($a['lastHook']);
        } elseif ($op==='connect') {
            check(!empty($a['secret']) && $a['site']===$this->site,'Configurez l’application Square pour ce site.');
            $state=token();
            $a['auth']=['hash'=>hash('sha256',$state),'session'=>$this->ctx['session'],'until'=>$this->now+600];
            $this->write();
            $params=['client_id'=>$a['client'],'scope'=>'MERCHANT_PROFILE_READ ORDERS_READ ORDERS_WRITE PAYMENTS_READ PAYMENTS_WRITE',
                'locale'=>'fr-CA','state'=>$state];
            if ($env==='production') $params['session']='false';
            return ['redirect'=>self::URL[$env].'/oauth2/authorize?'.http_build_query($params,'','&')];
        } elseif ($op==='locations') {
            $this->locations($env);
        } elseif ($op==='select') {
            $id=field($in,'location',100,true);
            check(!$pending && $this->mode()!==$env,'Suspendez les nouveaux paiements et terminez ceux en cours avant de changer d’établissement.');
            $this->locations($env);
            check(isset($a['locations'][$id]),'Établissement indisponible.');
            $a['location']=$id;
        } elseif ($op==='activate') {
            check(!empty($a['location']),'Sélectionnez un établissement.');
            check(($in['location']??'')===$a['location'] && ($in['merchant']??'')===$a['merchant'],'Compte modifié. Actualisez la page.');
            if ($env==='production') {
                check(($in['confirmation']??'')==='ACTIVER' && !empty($in['consent']),'Confirmez l’activation des paiements réels.');
            }
            $this->locations($env);
            check(!empty($a['location']) && isset($a['locations'][$a['location']]),'Établissement indisponible.');
            $this->v['mode']=$env;
        } elseif ($op==='pause') {
            $this->v['mode']='paused';
        } elseif ($op==='demo') {
            $this->v['mode']='simulation';
        } elseif ($op==='disconnect') {
            check(!$pending,'Terminez ou annulez les paiements en attente.');
            if (!empty($a['access'])) {
                $r=$this->send($env,'/oauth2/revoke',['client_id'=>$a['client'],'access_token'=>$a['access']]);
                check(!empty($r['success']),'Révocation non confirmée par Square.');
            }
            $this->clearAccount($env,false);
        } else check(false,'Action Square inconnue.');
        $this->write();
        return [];
    }
    public function callback(array $in):string {
        $env=$this->environment($in); $a=&$this->v['apps'][$env];
        $auth=$a['auth']??[];
        check(!empty($this->ctx['manager']) && !empty($auth) && $auth['until']>$this->now &&
            $a['site']===$this->site && hash_equals($auth['session'],$this->ctx['session']) &&
            hash_equals($auth['hash'],hash('sha256',field($in,'state',128,true))),'Session OAuth invalide.');
        unset($a['auth']); $this->write();
        if (!empty($in['error'])) return 'refused';
        $this->exchange($env,field($in,'code',2048,true));
        try {$this->locations($env);} catch (\Throwable) {return 'check';}
        return 'connected';
    }
    public function binding():array {
        $env=$this->mode();
        check($env!=='paused','Paiements suspendus. Choisissez un mode dans Paramètres → Paiements avant de créer un dossier.');
        if ($env==='simulation') return ['env'=>$env];
        $a=$this->v['apps'][$env];
        check(!empty($a['access']) && !empty($a['location']),'Connexion Square à rétablir.');
        return ['env'=>$env,'merchant'=>$a['merchant'],'location'=>$a['location']];
    }
    public function payable(array $binding):bool {
        if ($binding['env']==='simulation') return true;
        $a=$this->v['apps'][$binding['env']]??[];
        return $binding['env']===$this->mode() && !empty($a['access']) &&
            $a['merchant']===$binding['merchant'] && $a['location']===$binding['location'];
    }
    public function start(array $j,array $p):array {
        $b=$j['gateway']; $env=$b['env'];
        check($this->payable($b),'Les paiements pour cet établissement sont suspendus.');
        $this->refresh($env);
        $key=hash('sha256',json_encode([$j['token'],$p,$j['end'],count($j['payments']),$j['attempt']??0,$b]));
        $name=['day'=>'Prolongation 1 jour','half'=>'Prolongation 4 h','balance'=>'Solde'][$p['kind']];
        $res=$this->send($env,'/v2/online-checkout/payment-links',[
            'idempotency_key'=>$key,
            'quick_pay'=>['name'=>'L-'.$j['id'].' · '.$name,'price_money'=>['amount'=>$p['amount'],'currency'=>'CAD'],'location_id'=>$b['location']],
            'checkout_options'=>['redirect_url'=>$this->v['apps'][$env]['site'].catalogPath($this->ctx['company']??'').'&lx=return','allow_tipping'=>false]]);
        $l=$res['payment_link']??[];
        check(!empty($l['order_id']) && !empty($l['id']) && str_starts_with($l['url']??'','https://'),'Lien de paiement Square absent.');
        return $b+['link'=>$l['id'],'order'=>$l['order_id'],'url'=>$l['url'],'created'=>$this->now];
    }
    // Neither a browser redirect nor an event payload can settle a contract.
    public function reconcile(array &$s,int $id,bool $cancel=false,string $eventPayment=''):string {
        $j=&$s['jobs'][$id]; $p=$j['pending'];
        if (!$p) return 'none';
        $env=$p['env']; $a=$this->v['apps'][$env]??[];
        check(($a['merchant']??null)===$p['merchant'],'Reconnectez le commerçant du paiement.');
        $this->refresh($env);
        $o=$this->send($env,'/v2/orders/'.rawurlencode($p['order']))['order']??[];
        check(($o['id']??'')===$p['order'] && ($o['location_id']??'')===$p['location'],'Commande Square non concordante.');
        if (($o['state']??'')==='CANCELED') return $this->release($j);
        if (($o['state']??'')==='OPEN' && empty($o['tenders']) && ($cancel || $this->now-$p['created']>=1800)) {
            $r=$this->send($env,'/v2/online-checkout/payment-links/'.rawurlencode($p['link']),null,'DELETE');
            check(($r['cancelled_order_id']??'')===$p['order'],'Annulation à vérifier auprès de Square.');
            return $this->release($j);
        }
        if (($o['state']??'')!=='COMPLETED') return 'pending';
        check(($o['total_money']['currency']??'')==='CAD' && $o['total_money']['amount']===$p['amount']
            && count($o['tenders']??[])===1,'Commande à vérifier auprès de Square.');
        $ref=$o['tenders'][0]['payment_id']??$o['tenders'][0]['id']??'';
        check($ref!=='' && (!$eventPayment || $eventPayment===$ref),'Paiement non concordant.');
        $r=$this->send($env,'/v2/payments/'.rawurlencode($ref))['payment']??[];
        check(($r['id']??'')===$ref && ($r['status']??'')==='COMPLETED' && ($r['order_id']??'')===$p['order'] &&
            ($r['location_id']??'')===$p['location'] && ($r['amount_money']['currency']??'')==='CAD' &&
            $r['amount_money']['amount']===$p['amount'] && empty($r['refunded_money']['amount']),'Paiement Square non confirmé.');
        foreach ($s['jobs'] as $existing) foreach ($existing['payments'] as $payment)
            check($payment['ref']!==$ref,'Paiement déjà inscrit.');
        settle($s,$j,array_intersect_key($p,array_flip(['kind','amount','net','until'])),
            $env==='production'?'Square':'Square Sandbox',$ref);
        return 'paid';
    }
    private function release(array &$j):string {
        $j['pending']=null; $j['attempt']=($j['attempt']??0)+1; return 'cancelled';
    }
    public function webhook(array &$s,array $request):void {
        $env=$this->environment($request); $a=&$this->v['apps'][$env];
        check(!empty($a['signature']) && hash_equals(base64_encode(hash_hmac('sha256',
            $this->endpoint($env,true).$request['body'],$a['signature'],true)),$request['signature']),'Signature incorrecte.');
        $event=json_decode($request['body'],true,64,JSON_THROW_ON_ERROR);
        if (empty($a['merchant']) || ($event['merchant_id']??'')!==$a['merchant']) return;
        $a['lastHook']=$this->now; $this->write();
        if (($event['type']??'')==='oauth.authorization.revoked') {
            $revoked=$event['data']['object']['revocation']['revoked_at']??$event['created_at']??'';
            if (!empty($a['access']) && strtotime($revoked)>=($a['authorized']??0)) $this->clearAccount($env,true);
            return;
        }
        if (!in_array($event['type']??'',['payment.created','payment.updated'],true)) return;
        $pay=$event['data']['object']['payment']??[];
        if (($pay['status']??'')!=='COMPLETED' || empty($pay['order_id']) || empty($pay['id'])) return;
        foreach ($s['jobs'] as $id=>$job) {
            $p=$job['pending'];
            if (!$p || ($p['env']??'')!==$env || $p['order']!==$pay['order_id'] || $p['merchant']!==$a['merchant']) continue;
            $this->reconcile($s,$id,false,$pay['id']);
            return;
        }
    }
    public function refund(array $binding,array $r):array {
        $env=$binding['env'];
        $a=$this->v['apps'][$env]??[];
        check(!empty($a['access']) && $a['merchant']===$binding['merchant'] && $a['location']===$binding['location'],
            'Reconnectez le commerçant et l’établissement du paiement.');
        $this->refresh($env);
        if ($r['provider']!=='') $result=$this->send($env,'/v2/refunds/'.rawurlencode($r['provider']));
        else {
            check($this->payable($binding),'Remboursements suspendus.');
            $result=$this->send($env,'/v2/refunds',['idempotency_key'=>$r['key'],'payment_id'=>$r['ref'],
                'amount_money'=>['currency'=>'CAD','amount'=>$r['amount']],'reason'=>$r['reason']]);
        }
        $response=$result['refund']??[];
        check(!empty($response['id']) && (!$r['provider'] || $response['id']===$r['provider']) &&
            ($response['payment_id']??'')===$r['ref'] && ($response['location_id']??'')===$binding['location'] &&
            ($response['amount_money']['amount']??null)===$r['amount'] && ($response['amount_money']['currency']??'')==='CAD' &&
            isset($response['status']),'Remboursement non concordant.');
        return $response;
    }
    public function cron(array &$s):void {
        foreach ($this->v['apps'] as $env=>$a) {
            if (empty($a['access'])) continue;
            try {$this->refresh($env);}
            catch (\Throwable) {
                $this->v['apps'][$env]['warning']='Renouvellement impossible. Vérifiez la connexion Square.';
                $this->write();
            }
        }
        $pending=array_filter($s['jobs'],fn($j)=>isset($j['pending']['env']));
        uasort($pending,fn($a,$b)=>($a['pending']['lastCheck']??0)<=>($b['pending']['lastCheck']??0));
        $start=microtime(true);
        foreach ($s['jobs'] as &$contract) {
            if (microtime(true)-$start>4) break;
            if (pendingRefund($contract)) checkRefund($s,$contract,$this,false);
        }
        unset($contract);
        foreach ($pending as $id=>$j) {
            if (microtime(true)-$start>6) break;
            $s['jobs'][$id]['pending']['lastCheck']=$this->now;
            try {$this->reconcile($s,$id);}
            catch (\Throwable) {$s['jobs'][$id]['pending']['review']=true;}
        }
    }
}
