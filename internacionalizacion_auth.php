<?php
declare(strict_types=1);
require_once __DIR__.'/lan_access.php';
require_once __DIR__.'/db.php';
function int_forbidden(): void {http_response_code(403);header('Content-Type: text/plain; charset=utf-8');exit('Solo el nombre registrado como propietario puede modificar esta actividad.');}
function int_normal_name(string $name): string {
 $name=trim(preg_replace('/\s+/u',' ',$name)??'');
 if(class_exists('Normalizer'))$name=Normalizer::normalize($name,Normalizer::FORM_C)?:$name;
 if($name===''||mb_strlen($name)>150||preg_match('/[\p{Cc}\p{Cf}]/u',$name))throw new InvalidArgumentException('Ingrese un nombre válido.');
 return $name;
}
function int_name_key(string $name): string{return mb_strtolower(int_normal_name($name),'UTF-8');}
function int_session(): void {
 if(session_status()!==PHP_SESSION_ACTIVE){ini_set('session.use_strict_mode','1');session_set_cookie_params(['httponly'=>true,'secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','samesite'=>'Strict']);session_start();}
 $_SESSION['auth_csrf']??=bin2hex(random_bytes(32));
}
function int_require_user(): array {
 docupanel_require_lan();int_session();
 if(!empty($_SESSION['int_name']))return ['nombre'=>$_SESSION['int_name'],'key'=>int_name_key($_SESSION['int_name'])];
 header('Location: internacionalizacion_auth.php');exit;
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)return;
docupanel_require_lan();int_session();header('Cache-Control: no-store');
$api=isset($_GET['api']);$error='';
function int_json(array $v,int $status=200):void{http_response_code($status);header('Content-Type: application/json; charset=utf-8');echo json_encode($v,JSON_UNESCAPED_UNICODE);exit;}
if($api&&$_SERVER['REQUEST_METHOD']==='GET')int_json(['csrf'=>$_SESSION['auth_csrf']]);
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals($_SESSION['auth_csrf'],(string)($_POST['csrf']??''))){if($api)int_json(['error'=>'Solicitud inválida'],403);http_response_code(403);exit('Solicitud inválida');}
 if(($_POST['auth_action']??'')==='logout'){unset($_SESSION['int_name'],$_SESSION['int_user'],$_SESSION['int_version'],$_SESSION['int_last'],$_SESSION['int_csrf']);session_regenerate_id(true);$_SESSION['auth_csrf']=bin2hex(random_bytes(32));if($api)int_json(['ok'=>true]);header('Location: index.html');exit;}
 try{
  $name=int_normal_name((string)($_POST['nombre']??''));
  if(($_SESSION['int_name']??'')!==$name){session_regenerate_id(true);$_SESSION['int_csrf']=bin2hex(random_bytes(32));$_SESSION['auth_csrf']=bin2hex(random_bytes(32));}
  $_SESSION['int_name']=$name;
  if($api)int_json(['ok'=>true,'nombre'=>$name]);
  header('Location: internacionalizacion.php');exit;
 }catch(InvalidArgumentException $e){$error=$e->getMessage();if($api)int_json(['error'=>$error],400);}
}
function auth_h($x):string{return htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Acceso · Internacionalización</title><link rel="stylesheet" href="styles.css?v=20261202"></head><body><section id="loginScreen" style="min-height:100vh;display:grid;place-items:center;padding:24px"><form id="loginForm" method="post" style="width:100%;max-width:440px;background:white"><a href="index.html">← Volver a DocuPanel</a><h1>Internacionalización</h1><p>Identificación por nombre · UNAD CCAV Sahagún</p><input type="hidden" name="csrf" value="<?=auth_h($_SESSION['auth_csrf'])?>"><label class="field">Nombre completo<input name="nombre" required maxlength="150" autocomplete="name"></label><button class="primary">Ingresar</button><p id="loginError" role="alert"><?=auth_h($error)?></p></form></section></body></html>
