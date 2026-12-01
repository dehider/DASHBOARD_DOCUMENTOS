<?php
declare(strict_types=1);
if (!in_array($_SERVER['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true)||!in_array($_SERVER['HTTP_HOST']??'', ['localhost','localhost:80'],true)){http_response_code(403);exit;}
session_start();
if (!isset($_SESSION['upload_csrf'])||!hash_equals($_SESSION['upload_csrf'],(string)($_SERVER['HTTP_X_CSRF_TOKEN']??''))){http_response_code(403);exit;}
session_write_close();
try{
require __DIR__.'/db.php';
$db=docupanel_db();
$q=$db->prepare('SELECT drive_id,name,size FROM documents WHERE id=? AND deleted_at IS NULL');
$q->execute([(string)($_GET['id']??'')]);$row=$q->fetch();
if(!$row){http_response_code(404);exit;}
require __DIR__.'/vendor/autoload.php';
 $client=new Google\Client();$client->setAuthConfig('C:/DocuPanel/credentials/client_secret.json');
 $token=json_decode(file_get_contents('C:/DocuPanel/credentials/drive_token.json'),true,512,JSON_THROW_ON_ERROR);$client->setAccessToken($token);
 if($client->isAccessTokenExpired()){ $new=$client->fetchAccessTokenWithRefreshToken($token['refresh_token']);if(isset($new['error']))throw new RuntimeException('OAuth');$client->setAccessToken($new);}
 $drive=new Google\Service\Drive($client);

$response=$drive->files->get($row['drive_id'],['alt'=>'media','supportsAllDrives'=>true]);
$data=(string)$response->getBody();
if(strlen($data)!==(int)$row['size'])throw new RuntimeException('Size mismatch');
header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');header('Content-Type: application/octet-stream');header("Content-Disposition: attachment; filename*=UTF-8''".rawurlencode($row['name']));header('Content-Length: '.strlen($data));echo $data;
}catch(Throwable $e){http_response_code(502);echo 'No se pudo descargar el documento.';}
