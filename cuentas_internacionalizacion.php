<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/db.php';
try{
 $db=docupanel_db();$action=$argv[1]??'';$login=mb_strtolower(trim($argv[2]??''));
 if($action==='listar'){foreach($db->query('SELECT id,usuario,nombre,activo FROM international_users ORDER BY usuario') as $u)echo implode(' | ',$u).PHP_EOL;exit;}
 if($action==='pendientes'){foreach($db->query('SELECT id,nombre,responsable FROM international_activities WHERE owner_id IS NULL ORDER BY id') as $u)echo implode(' | ',$u).PHP_EOL;exit;}
 if(!preg_match('/^[a-z0-9][a-z0-9._@-]{1,99}$/D',$login))throw new RuntimeException('Usuario inválido.');
 if($action==='crear'||$action==='clave'){
  $password=bin2hex(random_bytes(12));$hash=password_hash($password,PASSWORD_DEFAULT);
  if($action==='crear'){$name=trim($argv[3]??'');if($name===''||mb_strlen($name)>200)throw new RuntimeException('Indique el nombre completo.');$db->prepare('INSERT INTO international_users(usuario,nombre,password_hash) VALUES(?,?,?)')->execute([$login,$name,$hash]);}
  else{$q=$db->prepare('UPDATE international_users SET password_hash=?,intentos=0,bloqueo_hasta=NULL WHERE usuario=?');$q->execute([$hash,$login]);if(!$q->rowCount())throw new RuntimeException('Cuenta inexistente.');}
  echo 'Usuario: '.$login.PHP_EOL.'Contraseña personal: '.$password.PHP_EOL.'Entregar únicamente a su titular.'.PHP_EOL;exit;
 }
 if($action==='asignar'){
  $id=(int)($argv[3]??0);$q=$db->prepare('UPDATE international_activities SET owner_id=(SELECT id FROM international_users WHERE usuario=? AND activo=1) WHERE id=? AND owner_id IS NULL AND EXISTS(SELECT 1 FROM international_users WHERE usuario=? AND activo=1)');$q->execute([$login,$id,$login]);if(!$q->rowCount())throw new RuntimeException('Actividad no encontrada, ya asignada o usuario no activo.');echo 'Propietario asignado.'.PHP_EOL;exit;
 }
 if($action==='desactivar'){$db->prepare('UPDATE international_users SET activo=0 WHERE usuario=?')->execute([$login]);echo 'Cuenta desactivada.'.PHP_EOL;exit;}
 throw new RuntimeException('Comandos: crear usuario "Nombre", clave usuario, listar, pendientes, asignar usuario ID, desactivar usuario');
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
