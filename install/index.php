<?php
// Previne reinstalação se já existir lock
if (file_exists(__DIR__ . '/../install.lock') || file_exists(__DIR__ . '/../config_installed.lock')) {
    die("O sistema já foi instalado. Remova os arquivos install.lock e config_installed.lock se deseja reinstalar.");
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

    // Tentar conexão direta com o banco (Hospedagem Compartilhada)
    try {
        $pdo = new PDO("mysql:host=$db_host;dbname=$db_name;charset=utf8", $db_user, $db_pass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        // Tenta criar o banco APENAS se não conectar direto (para localhost/dev)
        // Em hospedagem, geralmente o usuário já tem o banco criado e não tem permissão global
        // Então se conectou acima, o banco existe e temos acesso.
        // Se não conectou, vai pro catch.
        
        // Ler schema e executar em ordem
        $sql_files = [
            'schema.sql',
            'update_v2.sql',
            'update_v2.5.sql',
            'update_v3.0.sql',
            'update_v3.5.sql',
            'update_v4.0.sql',
            'update_v4.5.sql',
            'update_v5.1.sql',
            'update_v5.2.sql',
            'update_v6.2.sql'
        ];

        foreach ($sql_files as $file) {
            $path = __DIR__ . '/../database/' . $file;
            if (file_exists($path)) {
                $sql = file_get_contents($path);
                if ($sql) {
                    // Executa o SQL. Nota: PDO::exec executa apenas um comando por vez em algumas configurações,
                    // mas para scripts SQL complexos, pode ser necessário partir em comandos.
                    // Aqui assumimos que os arquivos SQL são compatíveis ou o driver suporta múltiplas queries.
                    // Se falhar, uma abordagem alternativa é dividir por ';'
                    try {
                        $pdo->exec($sql);
                    } catch (PDOException $e) {
                        // Se falhar a execução direta, tenta dividir por ponto e vírgula
                        $queries = explode(';', $sql);
                        foreach ($queries as $query) {
                            $query = trim($query);
                            if (!empty($query)) {
                                try {
                                    $pdo->exec($query);
                                } catch (Exception $ex) {
                                    // Ignora erros de "tabela já existe" ou "coluna já existe" em updates
                                    // Continua para a próxima query
                                }
                            }
                        }
                    }
                }
            }
        }
        
        // Atualizar admin
        $hash = password_hash($admin_pass, PASSWORD_DEFAULT);
        
        // Limpar usuários existentes (fresh install) com segurança de FK
        try {
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
            $pdo->exec("TRUNCATE TABLE users");
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
        } catch (PDOException $e) {
            // Se falhar o truncate por algum motivo, tenta delete
            $pdo->exec("DELETE FROM users WHERE role='admin'");
        }
        
        $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role, cpf) VALUES (?, ?, ?, 'admin', '000.000.000-00')");
        $stmt->execute(['Administrador', $admin_email, $hash]);
        
        // Atualizar nome da empresa
        $stmt = $pdo->prepare("UPDATE settings SET company_name = ?");
        $stmt->execute([$company_name]);

        // Gerar database.php (Novo Padrão)
        $db_config_content = "<?php
define('DB_HOST', '$db_host');
define('DB_NAME', '$db_name');
define('DB_USER', '$db_user');
define('DB_PASS', '$db_pass');
";
        file_put_contents(__DIR__ . '/../database.php', $db_config_content);
        
        // Criar Locks
        file_put_contents(__DIR__ . '/../install.lock', date('Y-m-d H:i:s'));
        file_put_contents(__DIR__ . '/../config_installed.lock', 'installed');
        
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
    <title>Instalador - Gestão Estratégica de Obras v6.3</title>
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
                        <h3 class="mb-0">Instalação do Sistema v6.3 ERP</h3>
                    </div>
                    <div class="card-body">
                        <?php if ($success): ?>
                            <div class="alert alert-success">
                                <h4>Instalação Concluída com Sucesso!</h4>
                                <p>O banco de dados foi configurado e atualizado para a versão mais recente.</p>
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
                                        <input type="text" name="db_name" class="form-control" value="cwcompa1_gestao-obras" required>
                                    </div>
                                </div>
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Usuário</label>
                                        <input type="text" name="db_user" class="form-control" value="cwcompa1_gestao-obras" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Senha</label>
                                        <input type="password" name="db_pass" class="form-control" value="">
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

                                <button type="submit" class="btn btn-primary w-100">Instalar Sistema v6.3</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
