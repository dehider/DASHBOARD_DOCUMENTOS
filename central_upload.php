<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'],true) || !in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost','localhost:80'],true)) {http_response_code(403);exit(json_encode(['error'=>'Integración de prueba: solo localhost']));}
session_start();
try {
 require __DIR__.'/db.php';
 $db=docupanel_db();
 if ($_SERVER['REQUEST_METHOD']==='GET') {
  $_SESSION['upload_csrf'] ??= bin2hex(random_bytes(32));
  if (isset($_GET['list'])) {
 $rows=$db->query("SELECT d.id,d.name,d.mime,d.size,d.description,d.uploaded_by AS uploadedBy,d.favorite,c.name AS category,COALESCE(u.name,'') AS unit,UNIX_TIMESTAMP(d.created_at)*1000 AS createdAt,UNIX_TIMESTAMP(d.deleted_at)*1000 AS deletedAt FROM documents d JOIN categories c ON c.id=d.category_id LEFT JOIN units u ON u.id=d.unit_id")->fetchAll();
 echo json_encode($rows);exit;
 }
 echo json_encode(['csrf'=>$_SESSION['upload_csrf'],'categories'=>$db->query('SELECT id,name FROM categories ORDER BY name')->fetchAll(),'units'=>$db->query('SELECT id,category_id,name FROM units ORDER BY name')->fetchAll()]);exit;
 }
 if ($_SERVER['REQUEST_METHOD']!=='POST'||!isset($_SESSION['upload_csrf'])||!hash_equals($_SESSION['upload_csrf'],(string)($_POST['csrf']??''))) {http_response_code(403);exit(json_encode(['error'=>'Solicitud inválida']));}
 $f=$_FILES['file']??null;
 $name=trim((string)($_POST['user']??''));
 if (!$f||$f['error']!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name'])||$f['size']>26214400||$name===''||mb_strlen($name)>200) throw new InvalidArgumentException('Archivo o responsable inválido');
 $q=$db->prepare('SELECT id,name FROM categories WHERE id=?');$q->execute([(int)($_POST['category']??0)]);$cat=$q->fetch();
 if(!$cat)throw new InvalidArgumentException('Categoría inválida');
 $q=$db->prepare('SELECT id,name FROM units WHERE category_id=?');$q->execute([$cat['id']]);$units=$q->fetchAll();$unit=null;
 foreach($units as $u)if($u['id']==(int)($_POST['unit']??0))$unit=$u;
 if($units&&!$unit)throw new InvalidArgumentException('Selecciona una unidad válida');
 require __DIR__.'/vendor/autoload.php';
 $client=new Google\Client();$client->setAuthConfig('C:/DocuPanel/credentials/client_secret.json');
 $token=json_decode(file_get_contents('C:/DocuPanel/credentials/drive_token.json'),true,512,JSON_THROW_ON_ERROR);$client->setAccessToken($token);
 if($client->isAccessTokenExpired()){ $new=$client->fetchAccessTokenWithRefreshToken($token['refresh_token']);if(isset($new['error']))throw new RuntimeException('OAuth');$client->setAccessToken($new);}
 $drive=new Google\Service\Drive($client);
 $parent='1ICG8rtGG3y2TQNTIFPjpZljIvybS7cM_';$year=(int)date('Y');$parts=[(string)$year,$cat['name']];if($unit)$parts[]=$unit['name'];
 $lock=$db->query("SELECT GET_LOCK('docupanel_folders',15)")->fetchColumn();if((int)$lock!==1)throw new RuntimeException('Lock');
 try {
 $path='';foreach($parts as $part){$path.='/'.$part;$q=$db->prepare('SELECT drive_id FROM drive_folders WHERE path_key=?');$q->execute([$path]);$id=$q->fetchColumn();if(!$id){$folder=$drive->files->create(new Google\Service\Drive\DriveFile(['name'=>$part,'mimeType'=>'application/vnd.google-apps.folder','parents'=>[$parent]]),['fields'=>'id','supportsAllDrives'=>true]);$id=$folder->getId();$db->prepare('INSERT INTO drive_folders(path_key,drive_id) VALUES (?,?)')->execute([$path,$id]);}$parent=$id;}
 }finally{$db->query("SELECT RELEASE_LOCK('docupanel_folders')");}
 $filename=mb_substr(basename(str_replace(chr(92),'/',$f['name'])),0,255);$mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name'])?:'application/octet-stream';
 $file=$drive->files->create(new Google\Service\Drive\DriveFile(['name'=>$filename,'parents'=>[$parent]]),['data'=>file_get_contents($f['tmp_name']),'mimeType'=>$mime,'uploadType'=>'multipart','fields'=>'id','supportsAllDrives'=>true]);
 $id=bin2hex(random_bytes(16));
 try{$db->prepare('INSERT INTO documents(id,drive_id,name,mime,size,category_id,unit_id,description,uploaded_by,year) VALUES (?,?,?,?,?,?,?,?,?,?)')->execute([$id,$file->getId(),$filename,$mime,$f['size'],$cat['id'],$unit['id']??null,mb_substr((string)($_POST['description']??''),0,1000),$name,$year]);}catch(Throwable $e){try{$drive->files->update($file->getId(),new Google\Service\Drive\DriveFile(['trashed'=>true]),['supportsAllDrives'=>true]);}catch(Throwable $ignored){}throw $e;}
 echo json_encode(['ok'=>true,'name'=>$filename,'path'=>$path,'id'=>$id],JSON_UNESCAPED_UNICODE);
} catch(InvalidArgumentException $e){http_response_code(400);echo json_encode(['error'=>$e->getMessage()]);}catch(Throwable $e){http_response_code(500);echo json_encode(['error'=>'Carga incompleta. Revisa configuración y Drive antes de reintentar.']);}
