<?php
require_once 'config/config.php';
require_once 'includes/functions.php';

if (isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$error = '';
$ip_address = $_SERVER['REMOTE_ADDR'];

// Verificar tentativas de login
$stmt = $pdo->prepare("SELECT attempts, last_attempt FROM login_attempts WHERE ip_address = ?");
$stmt->execute([$ip_address]);
$attempt = $stmt->fetch();

if ($attempt && $attempt['attempts'] >= 5) {
    $last_attempt_time = strtotime($attempt['last_attempt']);
    if (time() - $last_attempt_time < 600) { // 10 minutos
        $error = "Muitas tentativas falhas. Tente novamente em 10 minutos.";
    } else {
        // Resetar tentativas após 10 min
        $pdo->prepare("DELETE FROM login_attempts WHERE ip_address = ?")->execute([$ip_address]);
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && !$error) {
    verify_csrf();
    
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'];

    if ($email && $password) {
        $stmt = $pdo->prepare("SELECT id, name, password, role FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            // Login sucesso
            session_regenerate_id(true); // Previne Session Fixation
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_role'] = $user['role'];
            
            // Limpar tentativas falhas
            $pdo->prepare("DELETE FROM login_attempts WHERE ip_address = ?")->execute([$ip_address]);

            header("Location: index.php");
            exit;
        } else {
            $error = "E-mail ou senha inválidos.";
            
            // Registrar tentativa falha
            if ($attempt) {
                $pdo->prepare("UPDATE login_attempts SET attempts = attempts + 1, last_attempt = NOW() WHERE ip_address = ?")->execute([$ip_address]);
            } else {
                $pdo->prepare("INSERT INTO login_attempts (ip_address, attempts, last_attempt) VALUES (?, 1, NOW())")->execute([$ip_address]);
            }
        }
    } else {
        $error = "Por favor, preencha todos os campos.";
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: <?php echo PRIMARY_COLOR; ?>;
            --secondary-color: <?php echo SECONDARY_COLOR; ?>;
        }
        body {
            background-color: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
            height: 100vh;
        }
        .login-card {
            width: 100%;
            max-width: 400px;
            padding: 2rem;
            background: white;
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            border-top: 5px solid var(--primary-color);
        }
        .login-header {
            text-align: center;
            margin-bottom: 2rem;
        }
        .login-header h1 {
            font-size: 1.5rem;
            color: #333;
        }
        .btn-primary {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
        }
        .btn-primary:hover {
            opacity: 0.9;
        }
    </style>
</head>
<body>

<div class="login-card">
    <div class="login-header">
        <?php if (defined('COMPANY_LOGO') && COMPANY_LOGO): ?>
            <img src="<?php echo COMPANY_LOGO; ?>" alt="Logo" style="max-height: 50px; margin-bottom: 10px;">
        <?php else: ?>
            <h1><?php echo SITE_NAME; ?></h1>
        <?php endif; ?>
        <p class="text-muted">Plataforma de Gestão Estratégica</p>
    </div>
    
    <?php if ($error): ?>
        <div class="alert alert-danger"><?php echo $error; ?></div>
    <?php endif; ?>

    <form method="POST" action="">
        <?php echo csrf_field(); ?>
        <div class="mb-3">
            <label for="email" class="form-label">E-mail Corporativo</label>
            <input type="email" class="form-control" id="email" name="email" required>
        </div>
        <div class="mb-3">
            <label for="password" class="form-label">Senha</label>
            <input type="password" class="form-control" id="password" name="password" required>
        </div>
        <button type="submit" class="btn btn-primary w-100">Acessar Plataforma</button>
    </form>
    
    <div class="mt-4 text-center text-muted small">
        <p>Versão <?php echo SYSTEM_VERSION; ?></p>
    </div>
</div>

</body>
</html>
