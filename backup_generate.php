<?php 
require 'config.php'; 
// session_start(); // config.php já inicia sessão

// Ajuste user_role
if ((isset($_SESSION['user_role']) && $_SESSION['user_role'] !== 'admin') && (!isset($_SESSION['role']) || $_SESSION['role'] !== 'Admin')) { 
    die("Acesso restrito."); 
} 

$filename = "backup_" . date("Ymd_His") . ".sql"; 
$filepath = "backups/" . $filename; 

// Ajuste para comando mais robusto
$command = "mysqldump -h " . DB_HOST . " -u " . DB_USER . " -p'" . DB_PASS . "' " . DB_NAME . " > " . $filepath;
shell_exec($command); 

$stmt = $pdo->prepare(" 
INSERT INTO system_backups (arquivo,usuario_id,tipo) 
VALUES (?,?, 'MANUAL') 
"); 

$user_id = $_SESSION['user_id'] ?? 0;
$stmt->execute([$filename, $user_id]); 

header("Location: admin_backup.php?msg=backup_success");
