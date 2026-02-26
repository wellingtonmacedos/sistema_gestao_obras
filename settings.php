<?php
require_once 'config/config.php';
require_once 'includes/functions.php';

checkLogin();
checkPermission(['admin']);

$error = '';
$success = '';

// Processar Upload de Logo e Configurações
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (defined('DEMO_MODE') && DEMO_MODE === true) {
        die("Edição bloqueada na versão demonstrativa.");
    }
    
    verify_csrf();

    if (isset($_POST['update_settings'])) {
        $company_name = cleanString($_POST['company_name']);
        $company_cnpj = cleanString($_POST['company_cnpj']);
        $company_address = cleanString($_POST['company_address']);
        $company_phone = cleanString($_POST['company_phone']);
        $primary_color = cleanString($_POST['primary_color']);
        $secondary_color = cleanString($_POST['secondary_color']);
        
        // Upload de Logo
        $logo_path = $settings['company_logo'] ?? '';
        if (isset($_FILES['company_logo']) && $_FILES['company_logo']['error'] == 0) {
            $allowed = ['jpg', 'jpeg', 'png', 'gif'];
            $filename = $_FILES['company_logo']['name'];
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
            
            if (in_array($ext, $allowed)) {
                $new_filename = 'logo_' . time() . '.' . $ext;
                $dest = 'assets/img/' . $new_filename;
                if (move_uploaded_file($_FILES['company_logo']['tmp_name'], $dest)) {
                    $logo_path = $dest;
                }
            } else {
                $error = "Formato de imagem inválido.";
            }
        }

        if (!$error) {
            // Verificar se existe registro
            $stmt = $pdo->query("SELECT id FROM settings LIMIT 1");
            if ($stmt->fetch()) {
                $sql = "UPDATE settings SET company_name=?, company_cnpj=?, company_address=?, company_phone=?, company_logo=?, primary_color=?, secondary_color=?";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$company_name, $company_cnpj, $company_address, $company_phone, $logo_path, $primary_color, $secondary_color]);
            } else {
                $sql = "INSERT INTO settings (company_name, company_cnpj, company_address, company_phone, company_logo, primary_color, secondary_color) VALUES (?, ?, ?, ?, ?, ?, ?)";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$company_name, $company_cnpj, $company_address, $company_phone, $logo_path, $primary_color, $secondary_color]);
            }
            $success = "Configurações atualizadas com sucesso!";
            // Recarregar settings
            header("Refresh:0");
        }
    }
}

// Carregar Configurações Atuais
$stmt = $pdo->query("SELECT * FROM settings LIMIT 1");
$current_settings = $stmt->fetch();

// Listar Backups
$backup_files = glob('backup/*.sql');
rsort($backup_files); // Mais recentes primeiro

// Buscar metadados
$backup_meta = [];
try {
    $stmt = $pdo->query("SELECT * FROM system_backups");
    while ($row = $stmt->fetch()) {
        $backup_meta[$row['arquivo']] = $row;
    }
} catch (Exception $e) {
    // Tabela pode não existir ainda
}

include 'includes/header.php';
?>

<?php include 'includes/sidebar.php'; ?>

<div id="content">
    <?php include 'includes/navbar.php'; ?>

    <h2>Configurações do Sistema</h2>

    <?php if (isset($_GET['msg']) && $_GET['msg'] == 'backup_success'): ?>
        <div class="alert alert-success">Backup realizado com sucesso!</div>
    <?php endif; ?>
    <?php if ($success): ?>
        <div class="alert alert-success"><?php echo $success; ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger"><?php echo $error; ?></div>
    <?php endif; ?>

    <div class="row mt-4">
        <!-- Configurações White-Label -->
        <div class="col-md-7">
            <div class="card mb-4">
                <div class="card-header">Identidade Visual e Dados da Empresa</div>
                <div class="card-body">
                    <form method="POST" enctype="multipart/form-data">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="update_settings" value="1">
                        
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label>Nome da Empresa</label>
                                <input type="text" name="company_name" class="form-control" value="<?php echo $current_settings['company_name'] ?? ''; ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label>CNPJ</label>
                                <input type="text" name="company_cnpj" class="form-control" value="<?php echo $current_settings['company_cnpj'] ?? ''; ?>">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label>Endereço Completo</label>
                            <input type="text" name="company_address" class="form-control" value="<?php echo $current_settings['company_address'] ?? ''; ?>">
                        </div>

                        <div class="mb-3">
                            <label>Telefone</label>
                            <input type="text" name="company_phone" class="form-control" value="<?php echo $current_settings['company_phone'] ?? ''; ?>">
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label>Cor Primária</label>
                                <input type="color" name="primary_color" class="form-control form-control-color" value="<?php echo $current_settings['primary_color'] ?? '#0d6efd'; ?>">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label>Cor Secundária</label>
                                <input type="color" name="secondary_color" class="form-control form-control-color" value="<?php echo $current_settings['secondary_color'] ?? '#6c757d'; ?>">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label>Logotipo</label>
                            <input type="file" name="company_logo" class="form-control">
                            <?php if (!empty($current_settings['company_logo'])): ?>
                                <div class="mt-2">
                                    <img src="<?php echo $current_settings['company_logo']; ?>" alt="Logo Atual" style="max-height: 50px;">
                                    <small class="text-muted">Logo Atual</small>
                                </div>
                            <?php endif; ?>
                        </div>

                        <button type="submit" class="btn btn-primary">Salvar Alterações</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Backups -->
        <div class="col-md-5">
            <div class="card mb-4">
                <div class="card-header">Backups do Banco de Dados</div>
                <div class="card-body">
                    <p>Gerar cópia de segurança completa do banco de dados.</p>
                    <a href="backup/backup.php" class="btn btn-warning mb-3 w-100">
                        <i class="fas fa-database"></i> Gerar Novo Backup
                    </a>

                    <h6 class="mt-3">Backups Disponíveis</h6>
                    <ul class="list-group">
                        <?php foreach ($backup_files as $file_path): 
                            $filename = basename($file_path);
                            $meta = $backup_meta[$filename] ?? null;
                            $user_name = 'Sistema';
                            $type = 'AUTOMATICO';
                            
                            if ($meta) {
                                $type = $meta['tipo'];
                                if (!empty($meta['usuario_id'])) {
                                    $stmt_u = $pdo->prepare("SELECT name FROM users WHERE id = ?");
                                    $stmt_u->execute([$meta['usuario_id']]);
                                    $u = $stmt_u->fetch();
                                    if ($u) $user_name = $u['name'];
                                }
                            }
                        ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <strong><?php echo $filename; ?></strong><br>
                                    <small class="text-muted">
                                        Data: <?php echo date('d/m/Y H:i', filemtime($file_path)); ?> | 
                                        Tipo: <?php echo $type; ?> | 
                                        Por: <?php echo $user_name; ?>
                                    </small>
                                </div>
                                <a href="<?php echo $file_path; ?>" class="btn btn-sm btn-outline-secondary" download>
                                    <i class="fas fa-download"></i>
                                </a>
                            </li>
                        <?php endforeach; ?>
                        <?php if (empty($backup_files)): ?>
                            <li class="list-group-item text-muted">Nenhum backup encontrado.</li>
                        <?php endif; ?>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
