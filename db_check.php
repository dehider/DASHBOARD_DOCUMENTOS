<?php
declare(strict_types=1);
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'],true) || !in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost','localhost:80'],true)) {http_response_code(403);exit('Solo localhost');}
try {
 require __DIR__.'/db.php';
 $db=docupanel_db();
 echo "Conexion MariaDB: OK\n";
 foreach (['categories','units','documents','drive_folders'] as $table) {
 echo $table.': '.$db->query("SELECT COUNT(*) FROM ".$table)->fetchColumn()." registros\n";
 }
 echo "Prueba de lectura completada.";
} catch(Throwable $e) {http_response_code(500);echo 'Error de conexion o consulta. Revisa database.php, permisos y servicio MySQL.';}
