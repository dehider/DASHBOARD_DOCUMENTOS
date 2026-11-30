<?php
declare(strict_types=1);
session_start();
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)) { http_response_code(403); exit('Solo desde el servidor local.'); }
require __DIR__.'/vendor/autoload.php';
$client = new Google\Client();
$client->setAuthConfig('C:/DocuPanel/credentials/client_secret.json');
$client->setRedirectUri('http://localhost/dashboard_documentos/oauth_callback.php');
$client->setScopes([Google\Service\Drive::DRIVE_FILE]);
$client->setAccessType('offline');
$client->setPrompt('consent');
$_SESSION['drive_state'] = bin2hex(random_bytes(32));
$client->setState($_SESSION['drive_state']);
header('Location: '.$client->createAuthUrl()); exit;
