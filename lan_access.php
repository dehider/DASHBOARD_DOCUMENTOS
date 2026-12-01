<?php
declare(strict_types=1);
function docupanel_require_lan(): void {
 $ip=$_SERVER['REMOTE_ADDR']??'';
 $host=$_SERVER['HTTP_HOST']??'';
 $local=in_array($ip,['127.0.0.1','::1'],true);
 $lan=filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4)!==false && in_array((ip2long($ip)&ip2long('255.255.255.0')),[ip2long('10.11.122.0'),ip2long('10.11.123.0')],true);
 if (!(($local||$lan)&&in_array($host,['localhost','localhost:80','10.11.122.6','10.11.122.6:80'],true))) {
  http_response_code(403);header('Content-Type: application/json; charset=utf-8');exit(json_encode(['error'=>'Acceso fuera de la red autorizada']));
 }
}
