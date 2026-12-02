<?php
declare(strict_types=1);
require_once __DIR__.'/lan_access.php';
require_once __DIR__.'/db.php';
function int_forbidden(): void {http_response_code(403);header('Content-Type: text/plain; charset=utf-8');exit('Solo el usuario que registró esta actividad puede editarla o eliminarla.');}
function int_session(): void {
 if(session_status()!==PHP_SESSION_ACTIVE){
  ini_set('session.use_strict_mode','1');
  session_set_cookie_params(['httponly'=>true,'secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','samesite'=>'Strict']);
  session_start();
 }
 $_SESSION['auth_csrf']??=bin2hex(random_bytes(32));
}
function int_require_user(): array {
 docupanel_require_lan();int_session();
 try{
  if(!empty($_SESSION['int_user'])&&time()-(int)($_SESSION['int_last']??0)<3600){
   $q=docupanel_db()->prepare('SELECT id,usuario,nombre,password_hash FROM international_users WHERE id=? AND activo=1');$q->execute([(int)$_SESSION['int_user']]);$u=$q->fetch();
   if($u&&hash_equals(hash('sha256',$u['password_hash']),(string)($_SESSION['int_version']??''))){$_SESSION['int_last']=time();return $u;}
  }
 }catch(Throwable $e){error_log($e->getMessage());http_response_code(503);exit('Importe internacionalizacion_seguridad.sql antes de continuar.');}
 unset($_SESSION['int_user'],$_SESSION['int_version'],$_SESSION['int_last']);
 header('Location: internacionalizacion_auth.php');exit;
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)return;
docupanel_require_lan();int_session();header('Cache-Control: no-store');
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals($_SESSION['auth_csrf'],(string)($_POST['csrf']??''))){http_response_code(403);exit('Solicitud inválida');}
 if(($_POST['auth_action']??'')==='logout'){unset($_SESSION['int_user'],$_SESSION['int_version'],$_SESSION['int_last'],$_SESSION['int_csrf']);session_regenerate_id(true);header('Location: index.html');exit;}
 try{
  $db=docupanel_db();$db->beginTransaction();
  $login=mb_strtolower(trim((string)($_POST['usuario']??'')));$pass=(string)($_POST['password']??'');
  $q=$db->prepare('SELECT *, (bloqueo_hasta > NOW()) AS bloqueado FROM international_users WHERE usuario=? FOR UPDATE');$q->execute([$login]);$u=$q->fetch();
  if($u&&(int)$u['activo']===1&&!(int)$u['bloqueado']&&strlen($pass)<=128&&password_verify($pass,$u['password_hash'])){
   $db->prepare('UPDATE international_users SET intentos=0,bloqueo_hasta=NULL WHERE id=?')->execute([$u['id']]);$db->commit();
   session_regenerate_id(true);$_SESSION['int_user']=(int)$u['id'];$_SESSION['int_version']=hash('sha256',$u['password_hash']);$_SESSION['int_last']=time();$_SESSION['int_csrf']=bin2hex(random_bytes(32));$_SESSION['auth_csrf']=bin2hex(random_bytes(32));header('Location: internacionalizacion.php');exit;
  }
  if($u&&!(int)$u['bloqueado']){$count=($u['bloqueo_hasta']!==null?0:(int)$u['intentos'])+1;$db->prepare('UPDATE international_users SET intentos=?,bloqueo_hasta=IF(? >= 5,DATE_ADD(NOW(),INTERVAL 15 MINUTE),NULL) WHERE id=?')->execute([$count,$count,$u['id']]);}
  $db->commit();$error='Credenciales incorrectas o cuenta temporalmente bloqueada.';
 }catch(Throwable $e){if(isset($db)&&$db->inTransaction())$db->rollBack();error_log($e->getMessage());$error='No se pudo iniciar sesión. Verifique la instalación.';}
}
function auth_h($x):string{return htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Acceso · Internacionalización</title><link rel="stylesheet" href="styles.css?v=20261202"></head><body><section id="loginScreen" style="min-height:100vh;display:grid;place-items:center;padding:24px"><form id="loginForm" method="post" style="width:100%;max-width:440px;background:white"><a href="index.html">← Volver a DocuPanel</a><h1>Internacionalización</h1><p>Acceso individual · UNAD CCAV Sahagún</p><input type="hidden" name="csrf" value="<?=auth_h($_SESSION['auth_csrf'])?>"><label class="field">Usuario<input name="usuario" required maxlength="100" autocomplete="username"></label><label class="field">Contraseña personal<input name="password" type="password" required maxlength="128" autocomplete="current-password"></label><button class="primary">Ingresar</button><p id="loginError" role="alert"><?=auth_h($error)?></p><p>Solicita tu cuenta al responsable del aplicativo.</p></form></section></body></html>
