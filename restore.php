<?php 
require 'config.php'; 
// session_start(); // config.php já inicia sessão

// Ajuste para compatibilidade com sistema atual (user_role vs role)
if ((isset($_SESSION['user_role']) && $_SESSION['user_role'] !== 'admin') && (!isset($_SESSION['role']) || $_SESSION['role'] !== 'Admin')) {
    die("Acesso restrito.");
}

if (defined('DEMO_MODE') && DEMO_MODE === true) {
    die("Restauração bloqueada na versão demonstrativa.");
}

$id = intval($_GET['id']); 

$stmt = $pdo->prepare("SELECT arquivo FROM system_backups WHERE id=?"); 
$stmt->execute([$id]); 
$backup = $stmt->fetch(); 

if (!$backup) die("Backup não encontrado."); 

$filepath = "backups/" . $backup['arquivo']; 

// Executa restauração via mysql
$cmd = "mysql --user=" . DB_USER . " --password=" . DB_PASS . " --host=" . DB_HOST . " " . DB_NAME . " < " . $filepath;
exec($cmd, $output, $return_var); 

if ($return_var === 0) {
    echo "Sistema restaurado com sucesso.";
} else {
    echo "Erro ao restaurar sistema. Verifique logs ou permissões.";
}
?>