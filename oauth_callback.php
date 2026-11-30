<?php
declare(strict_types=1);
session_start();
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)) { http_response_code(403); exit('Solo desde el servidor local.'); }
if (!isset($_SESSION['drive_state'], $_GET['state'], $_GET['code']) || !hash_equals($_SESSION['drive_state'], (string)$_GET['state'])) { http_response_code(400); exit('Autorización inválida. Reinicia la conexión.'); }
unset($_SESSION['drive_state']);
require __DIR__.'/vendor/autoload.php';
try {
 $client = new Google\Client();
 $client->setAuthConfig('C:/DocuPanel/credentials/client_secret.json');
 $client->setRedirectUri('http://localhost/dashboard_documentos/oauth_callback.php');
 $token = $client->fetchAccessTokenWithAuthCode((string)$_GET['code']);
 if (isset($token['error']) || empty($token['refresh_token'])) throw new RuntimeException('Token no disponible');
 if (file_put_contents('C:/DocuPanel/credentials/drive_token.json', json_encode($token, JSON_THROW_ON_ERROR), LOCK_EX) === false) throw new RuntimeException('No se pudo guardar');
 echo 'Autorización OAuth guardada. Falta verificar el acceso a la carpeta y conectar el gestor documental.';
} catch (Throwable $e) { http_response_code(500); echo 'No se pudo completar la autorización. Revisa la configuración local.'; }
