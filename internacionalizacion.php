<?php
declare(strict_types=1);
require __DIR__.'/lan_access.php';docupanel_require_lan();
session_start();header('Cache-Control: no-store');
require __DIR__.'/db.php';
$_SESSION['int_csrf']??=bin2hex(random_bytes(32));
$types=['INT-01'=>'Eventos académicos internacionales','INT-02'=>'Clases espejo y currículo','INT-03'=>'Experiencias COIL','INT-04'=>'Movilidad académica entrante y saliente','INT-05'=>'Cooperación internacional','INT-06'=>'Alianzas y relacionamiento','INT-07'=>'Redes, encuentros y convocatorias','INT-08'=>'Acciones zonales y transversales'];
$groups=['Académico'=>['ECACEN','ECAPMA','ECISA','ECBTI','ECSAH','ECJP','ECEDU'],'Administrativo'=>['RYC','GTHUM','GPIT','DIRECCIÓN'],'Misional'=>[]];
$people=['Estudiantes','Docentes','Egresados','Administrativos','Externos'];
$evtypes=['Informe del evento','Fotografías','Convocatoria','Correos de invitación'];
function h($v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function drive_int(){
 require_once __DIR__.'/vendor/autoload.php';
 $c=new Google\Client();$c->setAuthConfig('C:/DocuPanel/credentials/client_secret.json');
 $t=json_decode(file_get_contents('C:/DocuPanel/credentials/drive_token.json'),true,512,JSON_THROW_ON_ERROR);$c->setAccessToken($t);
 if($c->isAccessTokenExpired()){ $n=$c->fetchAccessTokenWithRefreshToken($t['refresh_token']);if(isset($n['error']))throw new RuntimeException('OAuth');$c->setAccessToken($n);}
 return new Google\Service\Drive($c);
}
$error='';$rows=[];$detail=null;$evidence=[];$db=null;
try{
 $db=docupanel_db();
 if(isset($_GET['download'])){
  $q=$db->prepare('SELECT * FROM international_evidence WHERE id=?');$q->execute([(int)$_GET['download']]);$e=$q->fetch();if(!$e){http_response_code(404);exit;}
  $data=(string)drive_int()->files->get($e['drive_id'],['alt'=>'media','supportsAllDrives'=>true])->getBody();
  if(strlen($data)!==(int)$e['size'])throw new RuntimeException('Size');
  header('Content-Type: application/octet-stream');header('X-Content-Type-Options: nosniff');header("Content-Disposition: attachment; filename*=UTF-8''".rawurlencode($e['nombre']));echo $data;exit;
 }
 if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!hash_equals($_SESSION['int_csrf'],(string)($_POST['csrf']??'')))throw new InvalidArgumentException('Solicitud inválida');
  $d=[];foreach(['vigencia','nombre','tipo','inicio','fin','modalidad','componente','dependencia','responsable','institucion','pais','descripcion','resultados','enlace','nombres_evidencias','observaciones'] as $k){$d[$k]=trim((string)($_POST[$k]??''));if(mb_strlen($d[$k])>10000)throw new InvalidArgumentException('Texto demasiado largo');}
  foreach(['nombre','tipo','inicio','modalidad','componente','dependencia','responsable','descripcion'] as $k)if($d[$k]==='')throw new InvalidArgumentException('Complete los campos obligatorios');
  if(!ctype_digit($d['vigencia'])||(int)$d['vigencia']<2000||(int)$d['vigencia']>2100||!isset($types[$d['tipo']],$groups[$d['componente']])||!in_array($d['modalidad'],['Presencial','Virtual','Híbrida'],true))throw new InvalidArgumentException('Datos inválidos');
  if(mb_strlen($d['nombre'])>255||mb_strlen($d['responsable'])>200||mb_strlen($d['dependencia'])>200)throw new InvalidArgumentException('Nombre demasiado largo');
  if($d['componente']!=='Misional'&&!in_array($d['dependencia'],$groups[$d['componente']],true))throw new InvalidArgumentException('Dependencia inválida');
  foreach(['inicio','fin'] as $k){if($d[$k]===''&&$k==='fin')continue;$dt=DateTime::createFromFormat('!Y-m-d',$d[$k]);if(!$dt||$dt->format('Y-m-d')!==$d[$k])throw new InvalidArgumentException('Fecha inválida');}
  if($d['fin']!==''&&$d['fin']<$d['inicio'])throw new InvalidArgumentException('Revise las fechas');
  $d['centro']='CCAV Sahagún';$d['estado']=($_POST['accion']??'')==='borrador'?'Borrador':'Pendiente de revisión';
  $d['evidencias']=array_values(array_intersect($evtypes,(array)($_POST['evidencias']??[])));
  foreach($people as $i=>$p){foreach(['n','i'] as $k){$v=(string)($_POST[$k][$i]??'0');if(!ctype_digit($v)||(int)$v>1000000)throw new InvalidArgumentException('Participación inválida');$d['participacion'][$p][$k]=(int)$v;}}
  $files=[];$f=$_FILES['archivos']??[];foreach($f['error']??[] as $i=>$code){if($code===UPLOAD_ERR_NO_FILE)continue;if($code!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name'][$i])||$f['size'][$i]>26214400)throw new InvalidArgumentException('Archivo inválido o supera 25 MB');$name=mb_substr(basename(str_replace(chr(92),'/',$f['name'][$i])),0,255);if(!in_array(strtolower(pathinfo($name,PATHINFO_EXTENSION)),['pdf','doc','docx','xls','xlsx','jpg','jpeg','png'],true))throw new InvalidArgumentException('Formato no permitido');$files[]=[$name,$f['tmp_name'][$i],$f['size'][$i]];}
  if(count($files)>10)throw new InvalidArgumentException('Máximo 10 archivos');
  $db->beginTransaction();$folder=null;$drive=null;
  try{
   $db->prepare('INSERT INTO international_activities(vigencia,nombre,tipo,responsable,dependencia,estado,ficha) VALUES(?,?,?,?,?,?,?)')->execute([$d['vigencia'],$d['nombre'],$d['tipo'],$d['responsable'],$d['dependencia'],$d['estado'],json_encode($d,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
   $id=$db->lastInsertId();
   if($files){
    $drive=drive_int();$parent='1ICG8rtGG3y2TQNTIFPjpZljIvybS7cM_';$path='';
    if((int)$db->query("SELECT GET_LOCK('docupanel_folders',15)")->fetchColumn()!==1)throw new RuntimeException('Lock');
    try{foreach([$d['vigencia'],'Internacionalización',$d['tipo'].' - '.$types[$d['tipo']]] as $part){$path.='/'.$part;$q=$db->prepare('SELECT drive_id FROM drive_folders WHERE path_key=?');$q->execute([$path]);$found=$q->fetchColumn();if(!$found){$found=$drive->files->create(new Google\Service\Drive\DriveFile(['name'=>$part,'mimeType'=>'application/vnd.google-apps.folder','parents'=>[$parent]]),['fields'=>'id','supportsAllDrives'=>true])->getId();$db->prepare('INSERT INTO drive_folders(path_key,drive_id) VALUES (?,?)')->execute([$path,$found]);}$parent=$found;}}finally{$db->query("SELECT RELEASE_LOCK('docupanel_folders')");}
    $folder=$drive->files->create(new Google\Service\Drive\DriveFile(['name'=>'INT-'.$d['vigencia'].'-'.$id.' - '.mb_substr($d['nombre'],0,150),'mimeType'=>'application/vnd.google-apps.folder','parents'=>[$parent]]),['fields'=>'id','supportsAllDrives'=>true])->getId();
    foreach($files as [$name,$tmp,$size]){$fid=$drive->files->create(new Google\Service\Drive\DriveFile(['name'=>$name,'parents'=>[$folder]]),['data'=>file_get_contents($tmp),'mimeType'=>'application/octet-stream','uploadType'=>'multipart','fields'=>'id','supportsAllDrives'=>true])->getId();$db->prepare('INSERT INTO international_evidence(activity_id,drive_id,nombre,size) VALUES(?,?,?,?)')->execute([$id,$fid,$name,$size]);}
   }
   $db->commit();
  }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($folder&&$drive){try{$drive->files->update($folder,new Google\Service\Drive\DriveFile(['trashed'=>true]),['supportsAllDrives'=>true]);}catch(Throwable $ignored){}}throw $e;}
  header('Location: internacionalizacion.php?ver='.$id);exit;
 }
 $rows=$db->query('SELECT id,vigencia,nombre,tipo,responsable,dependencia,estado,ficha FROM international_activities ORDER BY id DESC')->fetchAll();
 if(isset($_GET['ver'])){foreach($rows as $row)if((int)$row['id']===(int)$_GET['ver'])$detail=json_decode($row['ficha'],true);$q=$db->prepare('SELECT id,nombre FROM international_evidence WHERE activity_id=?');$q->execute([(int)$_GET['ver']]);$evidence=$q->fetchAll();}
}catch(InvalidArgumentException $e){$error=$e->getMessage();}catch(Throwable $e){error_log($e->getMessage());$error='No se pudo completar la operación. Verifique la instalación SQL, PHP y Drive.';}
function field($name,$label,$type='text',$required=false,$value=''){echo '<label>'.h($label).'<input name="'.h($name).'" type="'.h($type).'" value="'.h($_POST[$name]??$value).'" '.($required?'required':'').'></label>';}
function area($name,$label,$required=false){echo '<label>'.h($label).'<textarea name="'.h($name).'" rows="4" '.($required?'required':'').'>'.h($_POST[$name]??'').'</textarea></label>';}
function options($name,$label,$opts){echo '<label>'.h($label).'<select name="'.h($name).'" required><option value="">Seleccione</option>';foreach($opts as $k=>$v){$key=is_int($k)?$v:$k;echo '<option value="'.h($key).'" '.(($_POST[$name]??'')===$key?'selected':'').'>'.h($v).'</option>';}echo '</select></label>';}
?>
<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Internacionalización | DocuPanel</title><style>
*{box-sizing:border-box}body{margin:0;background:#edf2f7;color:#153b63;font:16px system-ui,sans-serif}header{background:#153b63;color:white;padding:24px;border-bottom:5px solid #ed9227}main{max-width:1100px;margin:auto;padding:20px}section{background:white;border-radius:12px;padding:20px;margin-bottom:18px}h2{background:#153b63;color:white;padding:10px;border-radius:6px;font-size:18px}label{display:block;font-weight:600;margin:10px 0}input,select,textarea{display:block;width:100%;padding:10px;border:1px solid #b8c5d3;border-radius:5px;background:#f7f9fc;font:inherit}input[type=checkbox]{display:inline;width:auto}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}table{width:100%;border-collapse:collapse}td,th{padding:8px;border-bottom:1px solid #ddd;text-align:left}td input{min-width:65px}button,a.btn{background:#153b63;color:white;border:0;padding:12px;border-radius:6px;text-decoration:none;display:inline-block;cursor:pointer}header a{color:white} .scroll{overflow:auto}.error{color:#a00}pre{white-space:pre-wrap}a{color:#153b63}
</style><header><a href="index.html">← Volver a DocuPanel</a><h1>Registro de acciones de internacionalización</h1>UNAD | CCAV Sahagún</header><main>
<?php if($error):?><section class="error"><?=h($error)?></section><?php endif;?>
<?php if($detail):?><section><h2>Ficha registrada · INT-<?=h($detail['vigencia'])?>-<?=h($_GET['ver'])?></h2><?php foreach($detail as $k=>$v):?><p><strong><?=h(ucfirst(str_replace('_',' ',$k)))?>:</strong> <?=h(is_array($v)?json_encode($v,JSON_UNESCAPED_UNICODE):$v)?></p><?php endforeach;?><h3>Evidencias</h3><?php foreach($evidence as $e):?><p><a href="?download=<?=h($e['id'])?>"><?=h($e['nombre'])?></a></p><?php endforeach;?></section><?php endif;?>
<form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=h($_SESSION['int_csrf'])?>">
<section><h2>01 · Identificación de la actividad</h2><?php field('vigencia','Vigencia *','number',true,date('Y'));field('nombre','Nombre de la actividad *','text',true);options('tipo','Tipo de acción *',array_map(fn($k,$v)=>$k.' · '.$v,array_keys($types),$types) ? array_combine(array_keys($types),array_map(fn($k,$v)=>$k.' · '.$v,array_keys($types),$types)) : []);?><div class="grid"><?php field('inicio','Fecha de inicio *','date',true);field('fin','Fecha de finalización','date');?></div><?php options('modalidad','Modalidad *',['Presencial','Virtual','Híbrida']);?></section>
<section><h2>02 · Responsable y vinculación</h2><label>Centro *<input value="CCAV Sahagún" readonly></label><?php options('componente','Componente *',array_keys($groups));field('dependencia','Escuela / dependencia *','text',true);field('responsable','Docente o funcionario responsable *','text',true);?><div class="grid"><?php field('institucion','Institución aliada');field('pais','País vinculado');?></div></section>
<section><h2>03 · Participación y resultados</h2><div class="scroll"><table><thead><tr><th>Participante</th><th>Nacionales</th><th>Internacionales</th><th>Total</th></tr></thead><tbody><?php foreach($people as $i=>$p):?><tr><td><?=h($p)?></td><?php foreach(['n','i'] as $k):?><td><input aria-label="<?=h($p.' '.$k)?>" type="number" min="0" max="1000000" required name="<?=$k?>[<?=$i?>]" value="<?=h($_POST[$k][$i]??0)?>" class="<?=$k?>"></td><?php endforeach;?><td class="sum">0</td></tr><?php endforeach;?><tr><th>Total de participaciones</th><th id="tn">0</th><th id="ti">0</th><th id="tt">0</th></tr></tbody></table></div><?php area('descripcion','Descripción de la actividad *',true);area('resultados','Resultados e impacto');?></section>
<section><h2>04 · Evidencias y seguimiento</h2><div class="grid"><?php foreach($evtypes as $v):?><label><input type="checkbox" name="evidencias[]" value="<?=h($v)?>" <?=in_array($v,(array)($_POST['evidencias']??[]),true)?'checked':''?>> <?=h($v)?></label><?php endforeach;?></div><?php field('enlace','Enlace de evidencia','url');area('nombres_evidencias','Archivos / nombres de evidencias');?><label>Adjuntar archivos (máximo 10, 25 MB por archivo)<input type="file" name="archivos[]" multiple accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png"></label><p>Estado inicial: borrador o pendiente de revisión.</p><?php area('observaciones','Observaciones');?><button name="accion" value="borrador">Guardar borrador</button> <button name="accion" value="registrar">Registrar actividad</button></section></form>
<section><h2>Actividades registradas (<?=count($rows)?>)</h2><div class="scroll"><table><tr><th>Vigencia</th><th>Actividad</th><th>Tipo</th><th>Responsable</th><th>Dependencia</th><th>Estado</th></tr><?php foreach($rows as $row):?><tr><td><?=h($row['vigencia'])?></td><td><a href="?ver=<?=h($row['id'])?>"><?=h($row['nombre'])?></a></td><?php foreach(['tipo','responsable','dependencia','estado'] as $k):?><td><?=h($row[$k])?></td><?php endforeach;?></tr><?php endforeach;?></table></div></section></main>
<script>const groups=<?=json_encode($groups,JSON_HEX_TAG|JSON_UNESCAPED_UNICODE)?>;const c=document.querySelector('[name=componente]');let dep=document.querySelector('[name=dependencia]');function update(){let val=dep.value;let list=groups[c.value]||[];let el=document.createElement(list.length?'select':'input');el.name='dependencia';el.required=true;if(list.length){for(const v of ['Seleccione',...list]){let o=new Option(v,v==='Seleccione'?'':v);el.add(o);}}el.value=val;dep.replaceWith(el);dep=el;}c.addEventListener('change',update);update();function sums(){let n=0,i=0;document.querySelectorAll('td.sum').forEach(td=>{let r=td.parentElement,a=Number(r.querySelector('.n').value)||0,b=Number(r.querySelector('.i').value)||0;n+=a;i+=b;td.textContent=a+b});document.querySelector('#tn').textContent=n;document.querySelector('#ti').textContent=i;document.querySelector('#tt').textContent=n+i;}document.addEventListener('input',sums);sums();</script></html>
