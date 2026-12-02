<?php
declare(strict_types=1);
function docupanel_require_lan(): void {
 $ip=$_SERVER['REMOTE_ADDR']??'';$host=$_SERVER['HTTP_HOST']??'';
 $local=in_array($ip,['127.0.0.1','::1'],true);
 $ranges=['10.11.122.0/24','10.11.123.0/24','10.11.124.0/25'];
 $config='C:/DocuPanel/credentials/redes_autorizadas.json';
 if(is_readable($config)){$extra=json_decode(ltrim(file_get_contents($config),chr(239).chr(187).chr(191)),true);if(is_array($extra))foreach($extra as $range)if(is_string($range))$ranges[]=$range;}
 $lan=false;
 if(filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)!==false){
  foreach($ranges as $range){
   $parts=explode('/',$range);if(count($parts)!==2||!ctype_digit($parts[1])||!filter_var($parts[0],FILTER_VALIDATE_IP,FILTER_FLAG_IPV4))continue;
   $bits=(int)$parts[1];if($bits<1||$bits>32)continue;
   $mask=-1 << (32-$bits);if((ip2long($ip)&$mask)===(ip2long($parts[0])&$mask)){$lan=true;break;}
  }
 }
 if(!(($local||$lan)&&in_array($host,['localhost','localhost:80','localhost:443','10.11.122.6','10.11.122.6:80','10.11.122.6:443'],true))){
  http_response_code(403);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');exit(json_encode(['error'=>'Acceso fuera de la red autorizada','ip_detectada'=>$ip],JSON_UNESCAPED_UNICODE));
 }
}
