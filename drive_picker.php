<?php
declare(strict_types=1);
header('Cache-Control: no-store');
header('Referrer-Policy: strict-origin-when-cross-origin');
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true) || !in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost','localhost:80'], true)) { http_response_code(403); exit('Solo desde localhost.'); }
try {
 require __DIR__.'/vendor/autoload.php';
 $dir='C:/DocuPanel/credentials/';
 $config=json_decode(file_get_contents($dir.'client_secret.json'),true,512,JSON_THROW_ON_ERROR);
 $key=trim(file_get_contents($dir.'picker_api_key.txt'));
 if (!$key) throw new RuntimeException();
 $client=new Google\Client();
 $client->setAuthConfig($config);
 $token=json_decode(file_get_contents($dir.'drive_token.json'),true,512,JSON_THROW_ON_ERROR);
 $client->setAccessToken($token);
 if ($client->isAccessTokenExpired()) {
 $new=$client->fetchAccessTokenWithRefreshToken($token['refresh_token']);
 if(isset($new['error'])) throw new RuntimeException();
 $client->setAccessToken($new);
 $new['refresh_token']=$token['refresh_token'];
 if(file_put_contents($dir.'drive_token.json',json_encode($new,JSON_THROW_ON_ERROR),LOCK_EX)===false) throw new RuntimeException();
 }
 $access=$client->getAccessToken()['access_token'];
 $project=explode('-', $config['web']['client_id'])[0];
} catch(Throwable $e) { http_response_code(500); exit('Revisa los tres archivos de credenciales y las dependencias.'); }
?>
<!doctype html><html lang="es"><meta charset="utf-8"><title>DocuPanel | Autorizar carpeta</title>
<body style="font:16px system-ui;max-width:720px;margin:60px auto;padding:20px">
<h1>Autorizar carpeta institucional</h1><p>Selecciona la carpeta institucional existente. No se crearán documentos.</p>
<button id="pick" disabled>Seleccionar carpeta</button><p id="status" role="status">Cargando Google Picker...</p>
<script>
const cfg=<?=json_encode(['key'=>$key,'token'=>$access,'project'=>$project],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
const status=document.getElementById('status');
function ready(){gapi.load('picker',{callback:()=>{document.getElementById('pick').disabled=false;status.textContent='Selector listo.';}});}
document.getElementById('pick').onclick=()=>{
const view=new google.picker.DocsView(google.picker.ViewId.FOLDERS).setIncludeFolders(true).setSelectFolderEnabled(true);
const shared=new google.picker.DocsView(google.picker.ViewId.FOLDERS).setEnableDrives(true).setIncludeFolders(true).setSelectFolderEnabled(true);
new google.picker.PickerBuilder().addView(view).addView(shared).setOAuthToken(cfg.token).setDeveloperKey(cfg.key).setAppId(cfg.project).setOrigin(location.origin).setCallback(data=>{
if(data.action===google.picker.Action.PICKED){
const doc=data[google.picker.Response.DOCUMENTS]?.[0];
if(!doc){status.textContent='Google no devolvió una carpeta.';return;}
const id=doc[google.picker.Document.ID];
const name=doc[google.picker.Document.NAME];
if(id!=='1ICG8rtGG3y2TQNTIFPjpZljIvybS7cM_'){status.textContent='Carpeta seleccionada: '+name+' | ID: '+id+' | No coincide con el destino configurado.';return;}
status.textContent='Carpeta seleccionada: '+name+' | ID: '+id+' | Comprobando acceso...';
fetch('drive_check.php',{cache:'no-store'}).then(async r=>{status.textContent='Carpeta: '+name+' | ID: '+id+' | HTTP '+r.status+' | '+await r.text();}).catch(()=>{status.textContent='No se pudo ejecutar la comprobación local.';});
const a=document.createElement('a');a.href='drive_check.php';a.textContent=' Verificar acceso';status.append(a);
}else if(data.action===google.picker.Action.CANCEL){status.textContent='Selección cancelada.';} }).build().setVisible(true);
};
</script><script async defer src="https://apis.google.com/js/api.js" onload="ready()"></script></body></html>