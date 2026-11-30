<?php
declare(strict_types=1);
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)) { http_response_code(403); exit('Solo desde el servidor local.'); }
try {
 require __DIR__.'/vendor/autoload.php';
 $client = new Google\Client();
 $client->setAuthConfig('C:/DocuPanel/credentials/client_secret.json');
 $token = json_decode(file_get_contents('C:/DocuPanel/credentials/drive_token.json'), true, 512, JSON_THROW_ON_ERROR);
 $client->setAccessToken($token);
 if ($client->isAccessTokenExpired()) {
  $new = $client->fetchAccessTokenWithRefreshToken($token['refresh_token']);
  if (isset($new['error'])) throw new RuntimeException('No se pudo renovar el token.');
  $client->setAccessToken($new);
 }
 $drive = new Google\Service\Drive($client);
 $folder = $drive->files->get('1ICG8rtGG3y2TQNTIFPjpZljIvybS7cM_', ['fields'=>'name,mimeType,trashed,capabilities(canAddChildren)','supportsAllDrives'=>true]);
 if ($folder->getMimeType() !== 'application/vnd.google-apps.folder' || $folder->getTrashed()) exit('El destino no es una carpeta activa.');
 echo "Conexión con Google Drive: OK\nCarpeta: ".$folder->getName()."\nPermiso para agregar archivos: ".($folder->getCapabilities()->getCanAddChildren()?'SI':'NO')."\nPrueba de lectura completada. No se han creado archivos.";
} catch (Google\Service\Exception $e) {
 http_response_code(502); echo 'Google Drive respondió con código '.(int)$e->getCode().'. Si es 403 o 404, revisa permisos y autorización específica de la carpeta (drive.file).';
} catch (Throwable $e) {
 http_response_code(500); echo 'No se pudo verificar la conexión. Revisa las credenciales, el token y las dependencias locales.';
}
