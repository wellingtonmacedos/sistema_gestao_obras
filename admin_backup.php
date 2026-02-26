<?php
require 'config.php';
require 'includes/functions.php';

// session_start(); // config.php já inicia sessão
checkLogin();

// Ajuste para compatibilidade com sistema atual (user_role vs role)
if ((isset($_SESSION['user_role']) && $_SESSION['user_role'] !== 'admin') && (!isset($_SESSION['role']) || $_SESSION['role'] !== 'Admin')) {
    die("Acesso restrito.");
}

include 'includes/header.php';
?>

<?php include 'includes/sidebar.php'; ?>

<div id="content">
    <?php include 'includes/navbar.php'; ?>

    <h2>Backup & Restauração do Sistema</h2>

    <a href="backup_generate.php" class="btn btn-success">
        Gerar Backup Completo
    </a>

    <hr>

    <h4>Backups Disponíveis</h4>

    <table class="table table-striped">
        <tr>
            <th>Arquivo</th>
            <th>Data</th>
            <th>Ação</th>
        </tr>

        <?php
        // Handle Delete
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['filename'])) {
            $filename = cleanString($_POST['filename']);
            $filepath = 'backups/' . $filename;
            
            if (file_exists($filepath) && is_file($filepath)) {
                if (unlink($filepath)) {
                    // Delete from DB if exists
                    try {
                        $stmt = $pdo->prepare("DELETE FROM system_backups WHERE arquivo = ?");
                        $stmt->execute([$filename]);
                    } catch (Exception $e) {
                        // Ignore DB error
                    }
                    echo "<div class='alert alert-success'>Backup excluído com sucesso!</div>";
                } else {
                    echo "<div class='alert alert-danger'>Erro ao excluir arquivo de backup.</div>";
                }
            } else {
                echo "<div class='alert alert-danger'>Arquivo não encontrado.</div>";
            }
        }

        // List Backups
        $backup_files = glob('backups/*.sql');
        rsort($backup_files); // Newest first

        foreach ($backup_files as $file) {
            $filename = basename($file);
            $date = date("Y-m-d H:i:s", filemtime($file));
            $file_url = $file;
            
            echo "<tr>
            <td>{$filename}</td>
            <td>{$date}</td>
            <td>
                <a href='{$file_url}' class='btn btn-primary btn-sm' download>Download</a>
                <form action='' method='POST' style='display:inline;'>
                    <input type='hidden' name='filename' value='{$filename}'>
                    <button type='submit' class='btn btn-danger btn-sm' onclick=\"return confirm('Tem certeza que deseja excluir este backup?');\">Excluir</button>
                </form>
                <a href='restore.php?file={$filename}' class='btn btn-warning btn-sm' onclick=\"return confirm('Atenção! Isso substituirá todo o banco de dados atual. Continuar?');\">Restaurar</a>
            </td>
            </tr>";
        }
        ?>

    </table>
</div>

<?php include 'includes/footer.php'; ?>