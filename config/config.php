<?php
// Versão do Sistema
define('SYSTEM_VERSION', '6.2 ERP - Backup & Maintenance');
define('DEMO_MODE', true);

// Configurações do Banco de Dados
// Se o arquivo config.php for acessado diretamente sem instalação, redirecionar
if (!file_exists(__DIR__ . '/../install.lock') && file_exists(__DIR__ . '/../install/index.php')) {
    header("Location: install/index.php");
    exit;
}

// Carregar credenciais (idealmente em .env, mas mantendo simples para cPanel)
// As credenciais abaixo devem ser preenchidas pelo instalador
define('DB_HOST', 'localhost');
define('DB_NAME', 'sistema_obras');
define('DB_USER', 'root');
define('DB_PASS', '');

try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8", DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Se não conseguir conectar, pode ser que não esteja instalado
    if (!file_exists(__DIR__ . '/../install.lock') && file_exists(__DIR__ . '/../install/index.php')) {
        header("Location: install/index.php");
        exit;
    }
    die("Erro crítico: " . $e->getMessage());
}

// Configurações Gerais
define('SITE_URL', 'http://' . $_SERVER['HTTP_HOST'] . '/Sistema_gestao_obras'); 

// Carregar Configurações do Banco (White-label)
$stmt = $pdo->query("SELECT * FROM settings LIMIT 1");
$settings = $stmt->fetch();

if ($settings) {
    define('SITE_NAME', $settings['company_name']);
    define('PRIMARY_COLOR', $settings['primary_color']);
    define('SECONDARY_COLOR', $settings['secondary_color']);
    define('COMPANY_LOGO', $settings['company_logo']);
} else {
    define('SITE_NAME', 'Gestão de Obras');
    define('PRIMARY_COLOR', '#0d6efd');
    define('SECONDARY_COLOR', '#6c757d');
    define('COMPANY_LOGO', '');
}

// Iniciar Sessão
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// CSRF Protection
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Verificação de Licença
function checkLicense($pdo) {
    $domain = $_SERVER['HTTP_HOST'];
    // Remover porta se houver (localhost:8080 -> localhost)
    $domain = preg_replace('/:\d+$/', '', $domain);
    
    // Ignorar localhost para desenvolvimento, se desejar
    // if ($domain == 'localhost' || $domain == '127.0.0.1') return true;

    $stmt = $pdo->prepare("SELECT * FROM license WHERE domain = ? AND status = 'active' LIMIT 1");
    $stmt->execute([$domain]);
    $license = $stmt->fetch();

    if (!$license) {
        return false;
    }

    if ($license['expires_at'] && strtotime($license['expires_at']) < time()) {
        return false;
    }

    return true;
}

// Redirecionar para página de licença se inválido e não estivermos já nela ou no login/install
$current_script = basename($_SERVER['PHP_SELF']);
if ($current_script != 'license.php' && $current_script != 'login.php' && !strpos($_SERVER['REQUEST_URI'], '/install/')) {
    if (!checkLicense($pdo)) {
        header("Location: license.php");
        exit;
    }
}

// Função para verificar login
function checkLogin() {
    if (!isset($_SESSION['user_id'])) {
        header("Location: login.php");
        exit;
    }
}

// Função para verificar permissão
function checkPermission($allowed_roles) {
    if (!in_array($_SESSION['user_role'], $allowed_roles)) {
        echo "Acesso negado.";
        exit;
    }
}
?>
