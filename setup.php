<?php

if (file_exists('config_installed.lock')) {
    die("Sistema já instalado.");
}

if ($_POST) {

    $db_host = $_POST['db_host'];
    $db_name = $_POST['db_name'];
    $db_user = $_POST['db_user'];
    $db_pass = $_POST['db_pass'];

    $config = "<?php
define('DB_HOST','$db_host');
define('DB_NAME','$db_name');
define('DB_USER','$db_user');
define('DB_PASS','$db_pass');
";

    file_put_contents("database.php",$config);
    file_put_contents("config_installed.lock","installed");

    echo "Instalação concluída. Remova setup.php por segurança.";
    exit;
}

?>

<form method="POST">
<h2>Instalação do ERP</h2>
<input name="db_host" placeholder="Host do Banco"><br>
<input name="db_name" placeholder="Nome do Banco"><br>
<input name="db_user" placeholder="Usuário do Banco"><br>
<input name="db_pass" placeholder="Senha do Banco"><br>
<button type="submit">Instalar</button>
</form>