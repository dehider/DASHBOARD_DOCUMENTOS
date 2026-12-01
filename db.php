<?php
declare(strict_types=1);
function docupanel_db(): PDO {
 static $pdo = null;
 if ($pdo instanceof PDO) return $pdo;
 $config = require 'C:/DocuPanel/credentials/database.php';
 $pdo = new PDO('mysql:host=127.0.0.1;dbname=docupanel;charset=utf8mb4', $config['user'], $config['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
 return $pdo;
}
