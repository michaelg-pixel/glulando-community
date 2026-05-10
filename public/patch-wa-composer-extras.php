<?php
/**
 * patch-wa-composer-extras.php — einmalig ausführen, dann löschen!
 * Fügt member-wa-composer-extras.js nach member-scheduled-post.js ein
 */
if(($_GET['secret']??'')!=='wce2026'){http_response_code(403);die('Forbidden');}
$file=__DIR__.'/assets/js/scripts.json';
if(!file_exists($file)){die('scripts.json nicht gefunden');}
$data=json_decode(file_get_contents($file),true);
if(!$data){die('JSON error: '.json_last_error_msg());}

$new='member-wa-composer-extras.js';
$after='member-scheduled-post.js';

if(in_array($new,$data['scripts']??[])){die('✅ Bereits eingetragen');}

$idx=array_search($after,$data['scripts']??[]);
if($idx!==false){
    array_splice($data['scripts'],$idx+1,0,[$new]);
}else{
    $data['scripts'][]=$new;
}

// Version bumpen
if(preg_match('/^(\d{8})-v(\d+)$/',$data['version']??'',$m)){
    $data['version']=date('Ymd').'-v'.($m[2]+1);
}

file_put_contents($file,json_encode($data,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
echo '✅ Fertig! Version: '.$data['version'].'<br>Bitte diese Datei löschen: public/patch-wa-composer-extras.php';
