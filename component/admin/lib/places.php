<?php
namespace LX;

require_once __DIR__.'/vault.php';
require_once __DIR__.'/providers.php';

// Never forward a browser-supplied URL or credentials. Only the optional lookup
// field reaches Google. A copied address and manual edits stay in the form.
function placesEnabled(string $dir,bool $demo):bool {
    $name=$demo?'DemoPlaces':'Places';
    if (!is_file($dir.'/'.strtolower($name).'.bin')) return false;
    try {return !empty((new Vault($dir,$name))->read()['key']);}
    catch (\Throwable) {return false;}
}

function placeFields(array $result):array {
    $parts=[];
    foreach ($result['addressComponents']??[] as $part) {
        foreach ($part['types']??[] as $type) {
            $parts[$type]=trim((string)($type==='administrative_area_level_1'
                ?($part['shortText']??$part['longText']??''):($part['longText']??'')));
        }
    }
    $line=trim(($parts['street_number']??'').' '.($parts['route']??''));
    check($line!=='','Adresse incomplète. Saisissez-la manuellement.');
    if (!empty($parts['subpremise'])) $line.=', app. '.$parts['subpremise'];
    $postal=$parts['postal_code']??'';
    if ($postal!=='' && isset($parts['postal_code_suffix'])) $postal.='-'.$parts['postal_code_suffix'];
    return ['street'=>$line,'city'=>$parts['locality']??$parts['postal_town']??$parts['sublocality_level_1']??$parts['administrative_area_level_3']??'',
        'province'=>$parts['administrative_area_level_1']??'','postal'=>$postal];
}

// Count both suggestions and details, including failed calls. No queries or addresses in this file.
function placesBudget(string $path,string $key,int $max,int $now):void {
    $day=date('Y-m-d',$now);
    $state=is_file($path)?json_decode(file_get_contents($path),true,8,JSON_THROW_ON_ERROR):[];
    if (($state['day']??'')!==$day) $state=['day'=>$day,'total'=>0,'visitors'=>[]];
    $ip=hash_hmac('sha256',$_SERVER['REMOTE_ADDR']??'local',$key);
    $state['visitors']=array_filter($state['visitors'],fn($v)=>$v['until']>$now);
    $state['visitors'][$ip]??=['until'=>$now+60,'count'=>0];
    check($state['total']<$max && $state['visitors'][$ip]['count']<30,'Limite de suggestions atteinte.');
    $state['total']++;
    $state['visitors'][$ip]['count']++;
    privateWrite($path,json_encode($state,JSON_THROW_ON_ERROR));
}

function placesAction(string $dir,bool $demo,bool $manager,string $op,array $input,string $csrf,?callable $http=null):array {
    $lookup=in_array($op,['suggest','details'],true);
    if (!$lookup) {
        check($manager && in_array($op,['info','save','clear'],true),'Réglage réservé à Joomla.');
        $target=field($input,'target',40);
        $demo=$target==='demo';
        if (!$demo && $target!=='') {
            $dir=companyPath($dir,$target);
            check(existsCompany($dir),'Espace non disponible.');
        }
    } else {
        check(empty($input['target']) && placesEnabled($dir,$demo),'Suggestions désactivées.');
    }
    $name=$demo?'DemoPlaces':'Places';
    $prefix=$dir.'/'.strtolower($name);
    $guard=gate(baseDir($dir));
    $lock=fopen($prefix.'.lock','c');
    if (!$lock || !flock($lock,LOCK_EX)) throw new \RuntimeException('Verrou indisponible.');
    try {
        $vault=new Vault($dir,$name);
        $config=$vault->read();
        if (!$lookup) {
            if ($op!=='info') {
                check(($config['revision']??'')===($input['revision']??null),'Réglages modifiés. Rouvrez les paramètres.');
                if ($op==='clear') $config=[];
                else {
                    $key=field($input,'key',160);
                    if ($key==='') $key=$config['key']??'';
                    check(preg_match('/^[A-Za-z0-9._-]{24,160}$/D',$key),'Vérifiez la clé du serveur Google Places.');
                    $limit=countUnits($input['limit']??0,1);
                    $config=compact('key','limit');
                }
                $config['revision']=token();
                $vault->write($config);
            }
            return ['enabled'=>!empty($config['key']),'limit'=>$config['limit']??100,'revision'=>$config['revision']??''];
        }
        $key=$config['key']??'';
        check($key!=='','Suggestions désactivées.');
        $session=field($input,'session',36,true);
        check(preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$session),'Session de recherche incorrecte.');
        $sign=fn($id)=>hash_hmac('sha256',implode('|',[$name,$csrf,$session,$id]),$key);
        if ($op==='suggest') {
            $query=field($input,'query',160,true);
            check(mb_strlen($query)>=4,'Précisez la recherche.');
        } else {
            $place=field($input,'place',255,true);
            check(preg_match('/^[A-Za-z0-9_-]+$/D',$place) && hash_equals($sign($place),field($input,'signature',64,true)),'Sélection inconnue.');
        }
        placesBudget($prefix.'-quota.json',$key,$config['limit'],time());
    } finally {flock($lock,LOCK_UN);fclose($lock);fclose($guard);}

    $http??=__NAMESPACE__.'\\request';
    $url='https://places.googleapis.com/v1/places';
    $headers=['X-Goog-Api-Key: '.$key,'Content-Type: application/json'];
    if ($op==='details') {
        $headers[]='X-Goog-FieldMask: addressComponents';
        return placeFields($http($url.'/'.rawurlencode($place).'?'.http_build_query(['languageCode'=>'fr','sessionToken'=>$session]),$headers));
    }
    $headers[]='X-Goog-FieldMask: suggestions.placePrediction.placeId,suggestions.placePrediction.text.text';
    $body=['input'=>$query,'languageCode'=>'fr','regionCode'=>'ca','includedRegionCodes'=>['ca','us'],'sessionToken'=>$session];
    $response=$http($url.':autocomplete',$headers,json_encode($body,JSON_THROW_ON_ERROR));
    $out=[];
    foreach (array_slice($response['suggestions']??[],0,5) as $row) {
        $p=$row['placePrediction']??[];
        $id=$p['placeId']??'';
        if (!preg_match('/^[A-Za-z0-9_-]{1,255}$/D',$id) || empty($p['text']['text'])) continue;
        $out[]=['place'=>$id,'text'=>$p['text']['text'],'signature'=>$sign($id)];
    }
    return $out;
}
