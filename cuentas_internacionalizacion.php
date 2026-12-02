<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/internacionalizacion_auth.php';
try{
 $db=docupanel_db();$action=$argv[1]??'';
 if($action==='pendientes'){foreach($db->query('SELECT id,nombre,responsable FROM international_activities WHERE owner_name IS NULL ORDER BY id') as $u)echo implode(' | ',$u).PHP_EOL;exit;}
 if($action==='asignar'){
  $id=(int)($argv[2]??0);$name=int_name_key($argv[3]??'');
  $q=$db->prepare('UPDATE international_activities SET owner_name=? WHERE id=? AND owner_name IS NULL');$q->execute([$name,$id]);if(!$q->rowCount())throw new RuntimeException('Actividad no encontrada o ya asignada.');echo 'Propietario asignado.'.PHP_EOL;exit;
 }
 throw new RuntimeException('Comandos: pendientes; asignar ID "Nombre completo"');
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}
