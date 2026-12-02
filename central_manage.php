<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
require __DIR__.'/lan_access.php';
 docupanel_require_lan();
session_start();
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);header('Allow: POST');exit(json_encode(['error'=>'Método no permitido']));}
if(!isset($_SESSION['upload_csrf'])||!hash_equals($_SESSION['upload_csrf'],(string)($_SERVER['HTTP_X_CSRF_TOKEN']??''))){http_response_code(403);exit(json_encode(['error'=>'La sesión del panel cambió. Actualiza la página e inténtalo nuevamente.','code'=>'csrf_invalid'],JSON_UNESCAPED_UNICODE));}
session_write_close();
try{
require __DIR__.'/db.php';$db=docupanel_db();
$in=json_decode(file_get_contents('php://input'),true,512,JSON_THROW_ON_ERROR);
$db->beginTransaction();
$q=$db->prepare('SELECT * FROM documents WHERE id=? FOR UPDATE');$q->execute([(string)($in['id']??'')]);$row=$q->fetch();
if(!$row)throw new InvalidArgumentException('Documento inexistente');
$id=$row['id'];$action=$in['action']??'';
if($action==='favorite'&&!$row['deleted_at']){$db->prepare('UPDATE documents SET favorite=? WHERE id=?')->execute([!empty($in['favorite'])?1:0,$id]);}
elseif($action==='trash'&&!$row['deleted_at']){$db->prepare('UPDATE documents SET deleted_at=NOW() WHERE id=?')->execute([$id]);}
elseif($action==='restore'&&$row['deleted_at']){$db->prepare('UPDATE documents SET deleted_at=NULL WHERE id=?')->execute([$id]);}
elseif($action==='purge'&&$row['deleted_at']){
 require __DIR__.'/vendor/autoload.php';
 $client=new Google\Client();$client->setAuthConfig('C:/DocuPanel/credentials/client_secret.json');
 $token=json_decode(file_get_contents('C:/DocuPanel/credentials/drive_token.json'),true,512,JSON_THROW_ON_ERROR);$client->setAccessToken($token);
 if($client->isAccessTokenExpired()){ $new=$client->fetchAccessTokenWithRefreshToken($token['refresh_token']);if(isset($new['error']))throw new RuntimeException('OAuth');$client->setAccessToken($new);}
 $drive=new Google\Service\Drive($client);

$drive->files->update($row['drive_id'],new Google\Service\Drive\DriveFile(['trashed'=>true]),['supportsAllDrives'=>true]);
$db->prepare('DELETE FROM documents WHERE id=?')->execute([$id]);
}
elseif($action==='edit'&&!$row['deleted_at']){
$name=trim((string)($in['name']??''));if($name===''||mb_strlen($name)>255||preg_match('~[\\\\/\x00-\x1f]~',$name)||pathinfo($name,PATHINFO_EXTENSION)!==pathinfo($row['name'],PATHINFO_EXTENSION))throw new InvalidArgumentException('Nombre inválido o extensión modificada');
$q=$db->prepare('SELECT id,name FROM categories WHERE id=?');$q->execute([(int)($in['category']??0)]);$cat=$q->fetch();if(!$cat)throw new InvalidArgumentException('Categoría inválida');
$q=$db->prepare('SELECT id,name FROM units WHERE category_id=?');$q->execute([$cat['id']]);$units=$q->fetchAll();$unit=null;foreach($units as $u)if($u['id']==(int)($in['unit']??0))$unit=$u;if($units&&!$unit)throw new InvalidArgumentException('Unidad inválida');
 require __DIR__.'/vendor/autoload.php';
 $client=new Google\Client();$client->setAuthConfig('C:/DocuPanel/credentials/client_secret.json');
 $token=json_decode(file_get_contents('C:/DocuPanel/credentials/drive_token.json'),true,512,JSON_THROW_ON_ERROR);$client->setAccessToken($token);
 if($client->isAccessTokenExpired()){ $new=$client->fetchAccessTokenWithRefreshToken($token['refresh_token']);if(isset($new['error']))throw new RuntimeException('OAuth');$client->setAccessToken($new);}
 $drive=new Google\Service\Drive($client);

 $parent='1ICG8rtGG3y2TQNTIFPjpZljIvybS7cM_';$year=(int)$row['year'];$parts=[(string)$year,$cat['name']];if($unit)$parts[]=$unit['name'];
 $lock=$db->query("SELECT GET_LOCK('docupanel_folders',15)")->fetchColumn();if((int)$lock!==1)throw new RuntimeException('Lock');
 try {
 $path='';foreach($parts as $part){$path.='/'.$part;$q=$db->prepare('SELECT drive_id FROM drive_folders WHERE path_key=?');$q->execute([$path]);$id=$q->fetchColumn();if(!$id){$folder=$drive->files->create(new Google\Service\Drive\DriveFile(['name'=>$part,'mimeType'=>'application/vnd.google-apps.folder','parents'=>[$parent]]),['fields'=>'id','supportsAllDrives'=>true]);$id=$folder->getId();$db->prepare('INSERT INTO drive_folders(path_key,drive_id) VALUES (?,?)')->execute([$path,$id]);}$parent=$id;}
 }finally{$db->query("SELECT RELEASE_LOCK('docupanel_folders')");}

$old=$drive->files->get($row['drive_id'],['fields'=>'id,name,parents','supportsAllDrives'=>true]);$parents=$old->getParents()??[];
$options=['supportsAllDrives'=>true];if(!in_array($parent,$parents,true)){$options['addParents']=$parent;if($parents)$options['removeParents']=implode(',',$parents);}
$drive->files->update($row['drive_id'],new Google\Service\Drive\DriveFile(['name'=>$name]),$options);
$db->prepare('UPDATE documents SET name=?,category_id=?,unit_id=?,description=? WHERE id=?')->execute([$name,$cat['id'],$unit['id']??null,mb_substr((string)($in['description']??''),0,1000),$id]);
}else throw new InvalidArgumentException('Acción no válida para el estado actual');
$db->commit();echo json_encode(['ok'=>true]);
}catch(Throwable $e){if(isset($db)&&$db->inTransaction())$db->rollBack();http_response_code($e instanceof InvalidArgumentException?400:500);echo json_encode(['error'=>$e instanceof InvalidArgumentException?$e->getMessage():'Operación incompleta. Verifica Drive y MariaDB antes de reintentar.']);}
