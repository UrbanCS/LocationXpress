<?php
// Run with php -d disable_functions=mail dev/activation-tests.php.
require dirname(__DIR__).'/component/admin/lib/store.php';
use function LX\{run,createCompany,companyPath,loadState};

$checks=0;
function expectLink($condition,string $message):void {
    global $checks;
    if(!$condition)throw new RuntimeException($message);
    $checks++;
}
function denyLink(callable $fn,string $message):void {
    try{$fn();}catch(DomainException){expectLink(true,$message);return;}
    throw new RuntimeException($message);
}
function clearLinkTest(string $dir):void {
    foreach(new FilesystemIterator($dir) as $file){
        $name=$file->getPathname();
        if(!$file->isLink() && $file->isDir())clearLinkTest($name);
        else unlink($name);
    }
    rmdir($dir);
}
function localActivation(string $to,string $subject,string $message,array $headers):bool {
    global $sent,$success;
    if(!str_ends_with($to,'@example.invalid'))throw new RuntimeException('Unexpected recipient');
    preg_match_all('/Content-Transfer-Encoding: base64\r\n\r\n([A-Za-z0-9+\/=\s]+)/',$message,$matches);
    [$plain,$html]=array_map('base64_decode',$matches[1]);
    preg_match('~#activer/([a-f0-9]{64})~',$plain,$m);
    $key=$m[1];
    $sent[]=compact('to','plain','html','key','headers');
    return $success;
}
$base=sys_get_temp_dir().'/lx-links-'.bin2hex(random_bytes(8));
mkdir($base,0700);
try {
    $sent=[];$success=true;$t=1800000000;
    run($base,'read',[],true,$t);
    $tenant=createCompany($base,'Atelier & Co',$t);
    $dir=companyPath($base,$tenant);
    foreach([$base,$dir] as $location)file_put_contents($location.'/settings.php',"<?php return ['activationMailer'=>'localActivation'];");
    $post=fn($op,$data,$offset=0)=>run($dir,'account.'.$op,$data,false,$t+$offset,['company'=>$tenant]);
    $state=fn()=>loadState($base,$tenant,$dir.'/data.json');
    $email='english@example.invalid';
    $profile=compact('email')+['name'=>'Example','phone'=>'6135550101','language'=>'en','kind'=>'person','consent'=>true];
    $response=$post('register',$profile+['company'=>'bad','site'=>'https://example.invalid','cid'=>9]);
    expectLink(count($sent)===1 && $sent[0]['to']===$email,'one recipient');
    ['key'=>$key,'plain'=>$plain,'html'=>$html]=$sent[0];
    $url='https://locationxpress.ca/index.php?option=com_locationxpress&company='.$tenant.'&catalogLang=en#activer/'.$key;
    expectLink(str_contains($plain,$url) && str_contains($html,'href="'.htmlspecialchars($url).'"'),'fixed origin and tenant');
    expectLink(str_contains($html,'Activate my account</a>') && str_contains($html,'Atelier &amp; Co') && str_contains($plain,'24 hours'),'English MIME');
    $account=array_values($state()['accounts'])[0];
    expectLink(!str_contains(json_encode([$response,$state()]),$key) && $account['confirmation']===hash('sha256',$key),'only a hash at rest');
    expectLink($account['until']===$t+86400 && $account['state']==='unverified' && !isset($account['cid']),'new account pending verification');
    expectLink($post('resend',['email'=>'absent@example.invalid'],5)===$response && count($sent)===1,'unknown account neutral response');
    $post('resend',compact('email'),119);
    $post('register',$profile,120);
    expectLink(count($sent)===1,'cooldown and duplicate signup');
    $post('resend',compact('email'),121);
    expectLink(count($sent)===2 && $sent[1]['key']!==$key,'new link');
    $pw=bin2hex(random_bytes(14));
    $attempt=fn($code)=>compact('code')+['password'=>$pw,'repeat'=>$pw,'email'=>$email];
    denyLink(fn()=>$post('confirm',$attempt($key),122),'old link invalid');
    $current=$sent[1]['key'];
    run($base,'account.register',$profile,false,$t+125);
    denyLink(fn()=>run($base,'account.confirm',$attempt($current),false,$t+126),'wrong tenant');
    denyLink(fn()=>$post('activate',$attempt($current),127),'not a manual code');
    foreach([260,390,520] as $when)$post('resend',compact('email'),$when);
    expectLink(count($sent)===5,'four messages per tenant and address in 24 h');
    denyLink(fn()=>$post('confirm',$attempt($sent[4]['key']),86400+390),'expiry at 24 h');
    $post('resend',compact('email'),87000);
    expectLink(count($sent)===6,'new day');
    $post('confirm',$attempt($sent[5]['key']),87001);
    $post('resend',compact('email'),87500);
    $post('register',$profile,87501);
    $approved=array_values($state()['accounts'])[0];
    expectLink(count($sent)===6 && $approved['state']==='confirmed' && !isset($approved['confirmation']) && !isset($approved['cid']),'confirmed account protected');
    $success=false;
    $other=['email'=>'failed@example.invalid','language'=>'fr']+$profile;
    $failed=$post('register',$other,88000);
    $row=array_values($state()['accounts'])[1];
    expectLink($failed===$response && $row['mailStatus']==='failed' && $row['state']==='unverified' && !isset($row['cid']),'mail failure');
    $success=true;
    $post('resend',$other,88130);
    $row=array_values($state()['accounts'])[1];
    expectLink($row['mailStatus']==='sent' && count($sent)===8 && str_contains($sent[7]['plain'],'Activer mon compte'),'recovery in French');
    echo "$checks vérifications des liens d’activation réussies.\n";
} finally {clearLinkTest($base);}
