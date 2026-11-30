<?php
declare(strict_types=1);
header('Cache-Control: no-store');
header('Content-Type: text/html; charset=utf-8');
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'],true) || !in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost','localhost:80'],true)) {http_response_code(403);exit('Solo localhost');}
session_start();
$_SESSION['drive_test_csrf'] ??= bin2hex(random_bytes(32));
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
 echo '<h1>Prueba de almacenamiento DocuPanel</h1><p>Creará una carpeta de prueba y un archivo TXT sin datos institucionales. Ambos permanecerán en Drive para inspección.</p><form method="post"><input type="hidden" name="csrf" value="'.htmlspecialchars($_SESSION['drive_test_csrf']).'"><button>Ejecutar prueba de carga y descarga</button></form>';exit;
}
if (!hash_equals($_SESSION['drive_test_csrf'], (string)($_POST['csrf'] ?? ''))) {http_response_code(403);exit('Solicitud inválida');}
unset($_SESSION['drive_test_csrf']);
try {
 require __DIR__.'/vendor/autoload.php';
 $dir='C:/DocuPanel/credentials/';
 $client=new Google\Client();
 $client->setAuthConfig($dir.'client_secret.json');
 $token=json_decode(file_get_contents($dir.'drive_token.json'),true,512,JSON_THROW_ON_ERROR);
 $client->setAccessToken($token);
 if ($client->isAccessTokenExpired()) {
  $new=$client->fetchAccessTokenWithRefreshToken($token['refresh_token']);
  if(isset($new['error'])) throw new RuntimeException('Token');
  $client->setAccessToken($new);
 }
 $drive=new Google\Service\Drive($client);
 $parent='1ICG8rtGG3y2TQNTIFPjpZljIvybS7cM_';
 $folder=$drive->files->create(new Google\Service\Drive\DriveFile(['name'=>'_PRUEBA_DOCUPANEL_'.gmdate('Ymd_His'),'mimeType'=>'application/vnd.google-apps.folder','parents'=>[$parent]]),['fields'=>'id,name','supportsAllDrives'=>true]);
 echo '<p>Carpeta creada: '.htmlspecialchars($folder->getName()).'</p>';
 $payload='Prueba tecnica DocuPanel '.bin2hex(random_bytes(16));
 $file=$drive->files->create(new Google\Service\Drive\DriveFile(['name'=>'prueba_docupanel.txt','parents'=>[$folder->getId()]]),['data'=>$payload,'mimeType'=>'text/plain','uploadType'=>'multipart','fields'=>'id,name','supportsAllDrives'=>true]);
 echo '<p>Archivo cargado: prueba_docupanel.txt</p>';
 $response=$drive->files->get($file->getId(),['alt'=>'media','supportsAllDrives'=>true]);
 if ((string)$response->getBody() !== $payload) throw new RuntimeException('Contenido diferente');
 echo '<p>Descarga e integridad: OK</p><p>Prueba completada. Los elementos de prueba permanecen en Drive.</p>';
} catch (Google\Service\Exception $e) {http_response_code(502);echo '<p>Error Google Drive: '.(int)$e->getCode().'. Puede haber elementos de prueba creados parcialmente.</p>';}
catch(Throwable $e){http_response_code(500);echo '<p>Prueba incompleta. Revisa dependencias, token y permisos. Puede haber elementos de prueba creados parcialmente.</p>';}
