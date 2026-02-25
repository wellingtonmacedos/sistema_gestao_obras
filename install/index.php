<?php
if (file_exists(__DIR__ . '/../install.lock')) {
    die("O sistema já foi instalado. Remova o arquivo install.lock se deseja reinstalar.");
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $db_host = $_POST['db_host'];
    $db_name = $_POST['db_name'];
    $db_user = $_POST['db_user'];
    $db_pass = $_POST['db_pass'];
    
    $admin_email = $_POST['admin_email'];
    $admin_pass = $_POST['admin_pass'];
    $company_name = $_POST['company_name'];

    // Tentar conexão
    try {
        $pdo = new PDO("mysql:host=$db_host;charset=utf8", $db_user, $db_pass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        // Criar banco se não existir
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `$db_name`");
        $pdo->exec("USE `$db_name`");
        
        // Ler schema e executar
        $sql = file_get_contents(__DIR__ . '/../database/schema.sql');
        
        // Adicionar tabelas da V2 (Settings, License, LoginAttempts)
        $sql_v2 = file_get_contents(__DIR__ . '/../database/update_v2.sql');
        
        // Executar Queries
        $pdo->exec($sql);
        $pdo->exec($sql_v2);
        
        // Atualizar admin
        $hash = password_hash($admin_pass, PASSWORD_DEFAULT);
        // Limpar usuários existentes (fresh install)
        $pdo->exec("TRUNCATE TABLE users");
        $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role, cpf) VALUES (?, ?, ?, 'admin', '000.000.000-00')");
        $stmt->execute(['Administrador', $admin_email, $hash]);
        
        // Atualizar nome da empresa
        $stmt = $pdo->prepare("UPDATE settings SET company_name = ?");
        $stmt->execute([$company_name]);

        // Escrever config.php
        $config_content = file_get_contents(__DIR__ . '/../config/config.php');
        
        // Substituir credenciais
        $config_content = preg_replace("/define\('DB_HOST', '.*'\);/", "define('DB_HOST', '$db_host');", $config_content);
        $config_content = preg_replace("/define\('DB_NAME', '.*'\);/", "define('DB_NAME', '$db_name');", $config_content);
        $config_content = preg_replace("/define\('DB_USER', '.*'\);/", "define('DB_USER', '$db_user');", $config_content);
        $config_content = preg_replace("/define\('DB_PASS', '.*'\);/", "define('DB_PASS', '$db_pass');", $config_content);
        
        file_put_contents(__DIR__ . '/../config/config.php', $config_content);
        
        // Criar Lock
        file_put_contents(__DIR__ . '/../install.lock', date('Y-m-d H:i:s'));
        
        $success = true;

    } catch (PDOException $e) {
        $error = "Erro ao conectar/instalar: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Instalador - Gestão Estratégica de Obras</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #e9ecef; padding-top: 50px; }
        .card { border: none; shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15); }
    </style>
</head>
<body>
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h3 class="mb-0">Instalação do Sistema v2.0 PRO</h3>
                    </div>
                    <div class="card-body">
                        <?php if ($success): ?>
                            <div class="alert alert-success">
                                <h4>Instalação Concluída com Sucesso!</h4>
                                <p>O arquivo <code>install.lock</code> foi criado por segurança.</p>
                                <p>Por favor, remova a pasta <code>/install</code> antes de usar o sistema.</p>
                                <a href="../index.php" class="btn btn-success mt-3">Acessar Sistema</a>
                            </div>
                        <?php else: ?>
                            
                            <?php if ($error): ?>
                                <div class="alert alert-danger"><?php echo $error; ?></div>
                            <?php endif; ?>

                            <form method="POST">
                                <h5 class="mb-3">Banco de Dados</h5>
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Host</label>
                                        <input type="text" name="db_host" class="form-control" value="localhost" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Nome do Banco</label>
                                        <input type="text" name="db_name" class="form-control" value="sistema_obras" required>
                                    </div>
                                </div>
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Usuário</label>
                                        <input type="text" name="db_user" class="form-control" value="root" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Senha</label>
                                        <input type="password" name="db_pass" class="form-control">
                                    </div>
                                </div>

                                <hr>

                                <h5 class="mb-3">Configuração Inicial</h5>
                                <div class="mb-3">
                                    <label class="form-label">Nome da Empresa</label>
                                    <input type="text" name="company_name" class="form-control" value="Minha Construtora" required>
                                </div>
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Email do Administrador</label>
                                        <input type="email" name="admin_email" class="form-control" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Senha do Administrador</label>
                                        <input type="password" name="admin_pass" class="form-control" required>
                                    </div>
                                </div>

                                <button type="submit" class="btn btn-primary w-100">Instalar Sistema</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
