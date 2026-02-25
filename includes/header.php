<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Carregar Configurações (se já não carregadas)
if (!isset($settings)) {
    global $pdo;
    $stmt = $pdo->query("SELECT * FROM settings LIMIT 1");
    $settings = $stmt->fetch();
}

// Definir constantes de cores para uso no CSS inline
if ($settings) {
    define('PRIMARY_COLOR_DYN', $settings['primary_color'] ?? '#0d6efd');
    define('SECONDARY_COLOR_DYN', $settings['secondary_color'] ?? '#6c757d');
    define('COMPANY_LOGO_DYN', $settings['company_logo'] ?? '');
} else {
    define('PRIMARY_COLOR_DYN', '#0d6efd');
    define('SECONDARY_COLOR_DYN', '#6c757d');
    define('COMPANY_LOGO_DYN', '');
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $settings['company_name'] ?? SITE_NAME; ?> - Gestão Estratégica</title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <!-- Custom CSS -->
    <link href="assets/css/style.css" rel="stylesheet">
    
    <style>
        :root {
            --primary-color: <?php echo PRIMARY_COLOR_DYN; ?>;
            --secondary-color: <?php echo SECONDARY_COLOR_DYN; ?>;
        }
        
        /* Sobrescrever cores do Bootstrap/Custom */
        .bg-primary { background-color: var(--primary-color) !important; }
        .btn-primary { background-color: var(--primary-color); border-color: var(--primary-color); }
        .text-primary { color: var(--primary-color) !important; }
        
        #sidebar { background: var(--primary-color); }
        #sidebar .sidebar-header { background: var(--secondary-color); }
    </style>
</head>
<body>

<?php if (defined('DEMO_MODE') && DEMO_MODE === true): ?> 
<div style="background:#dc3545;color:#fff;text-align:center;padding:6px;font-weight:bold;"> 
 🚀 VERSÃO DEMONSTRATIVA — Dados Fictícios para Apresentação Comercial 
</div> 
<?php endif; ?>

<div class="wrapper">
