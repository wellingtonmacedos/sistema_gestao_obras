<?php
// Script de Backup Automático
// Pode ser executado via CLI (Cron) ou via Web (com permissão)

if (php_sapi_name() !== 'cli') {
    // Se acessado via web, verificar permissão
    require_once '../config/config.php';
    if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
        die("Acesso negado.");
    }
} else {
    // Se CLI, definir constantes manualmente se necessário ou carregar config
    require_once __DIR__ . '/../config/config.php';
}

$backup_dir = __DIR__ . '/';
$date = date('Y-m-d_H-i-s');
$filename = "backup_{$date}.sql";
$filepath = $backup_dir . $filename;

// Comando mysqldump
// Nota: Em hospedagem compartilhada, o caminho do mysqldump pode variar ou não estar disponível via exec()
// Alternativa seria usar biblioteca PHP, mas o requisito pede mysqldump
$cmd = "mysqldump --user=" . DB_USER . " --password=" . DB_PASS . " --host=" . DB_HOST . " " . DB_NAME . " > " . $filepath;

system($cmd, $output, $return_var);

if ($return_var === 0) {
    // Registrar no banco
    try {
        $user_id = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null;
        $tipo = (php_sapi_name() === 'cli') ? 'AUTOMATICO' : 'MANUAL';
        
        $stmt = $pdo->prepare("INSERT INTO system_backups (arquivo, usuario_id, tipo) VALUES (?, ?, ?)");
        $stmt->execute([$filename, $user_id, $tipo]);
    } catch (Exception $e) {
        // Silencioso se tabela não existir ainda
    }

    if (php_sapi_name() !== 'cli') {
        header("Location: ../admin_backup.php?msg=backup_success");
    } else {
        echo "Backup realizado com sucesso: $filename\n";
    }
} else {
    if (php_sapi_name() !== 'cli') {
        header("Location: ../admin_backup.php?error=backup_failed");
    } else {
        echo "Erro ao realizar backup.\n";
    }
}
?>
