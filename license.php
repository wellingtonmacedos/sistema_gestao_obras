<?php
require_once 'config/config.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $license_key = $_POST['license_key'] ?? '';
    
    // Simulação de validação de chave (Em produção, validaria com servidor externo)
    // Aqui vamos apenas salvar a chave no banco para o domínio atual
    if ($license_key) {
        $domain = $_SERVER['HTTP_HOST'];
        $domain = preg_replace('/:\d+$/', '', $domain);

        // Verifica se já existe licença para este domínio
        $stmt = $pdo->prepare("SELECT id FROM license WHERE domain = ?");
        $stmt->execute([$domain]);
        $existing = $stmt->fetch();

        if ($existing) {
            $stmt = $pdo->prepare("UPDATE license SET license_key = ?, status = 'active', expires_at = DATE_ADD(NOW(), INTERVAL 1 YEAR) WHERE id = ?");
            $stmt->execute([$license_key, $existing['id']]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO license (license_key, domain, status, expires_at) VALUES (?, ?, 'active', DATE_ADD(NOW(), INTERVAL 1 YEAR))");
            $stmt->execute([$license_key, $domain]);
        }
        
        $success = "Licença ativada com sucesso! Você será redirecionado.";
        echo "<meta http-equiv='refresh' content='2;url=index.php'>";
    } else {
        $error = "Chave de licença inválida.";
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ativação de Licença - <?php echo SITE_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #f8f9fa; display: flex; align-items: center; justify-content: center; height: 100vh; }
        .card { width: 100%; max-width: 500px; padding: 2rem; border-radius: 15px; box-shadow: 0 10px 20px rgba(0,0,0,0.1); }
        .btn-primary { background-color: <?php echo PRIMARY_COLOR; ?>; border-color: <?php echo PRIMARY_COLOR; ?>; }
    </style>
</head>
<body>
    <div class="card text-center">
        <h2 class="mb-4">Licença Necessária</h2>
        <p class="text-muted mb-4">Este domínio (<strong><?php echo $_SERVER['HTTP_HOST']; ?></strong>) não possui uma licença ativa.</p>
        
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="mb-3 text-start">
                <label class="form-label">Chave de Licença</label>
                <input type="text" name="license_key" class="form-control form-control-lg" placeholder="XXXX-XXXX-XXXX-XXXX" required>
            </div>
            <button type="submit" class="btn btn-primary w-100 btn-lg">Ativar Sistema</button>
        </form>
        <div class="mt-4 text-muted small">
            Sistema de Gestão Estratégica de Obras v<?php echo SYSTEM_VERSION; ?>
        </div>
    </div>
</body>
</html>
