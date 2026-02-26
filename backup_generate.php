<?php 
require 'config.php'; 
// session_start(); // config.php já inicia sessão

// Ajuste user_role
if ((isset($_SESSION['user_role']) && $_SESSION['user_role'] !== 'admin') && (!isset($_SESSION['role']) || $_SESSION['role'] !== 'Admin')) { 
    die("Acesso restrito."); 
} 

$filename = "backup_" . date("Ymd_His") . ".sql"; 
$filepath = "backups/" . $filename; 

// Ajuste para comando mais robusto (igual ao backup/backup.php)
$cmd = "mysqldump --user=" . DB_USER . " --password=" . DB_PASS . " --host=" . DB_HOST . " " . DB_NAME . " > " . $filepath;
exec($cmd); 

$stmt = $pdo->prepare(" 
INSERT INTO system_backups (arquivo,usuario_id,tipo) 
VALUES (?,?, 'MANUAL') 
"); 

$user_id = $_SESSION['user_id'] ?? 0;
$stmt->execute([$filename, $user_id]); 

header("Location: admin_backup.php?msg=backup_success");
