<?php
require 'config/config.php';

$email = "demo@erp.com";
$password = password_hash("123456", PASSWORD_DEFAULT);

$stmt = $pdo->prepare("SELECT id FROM users WHERE email=?");
$stmt->execute([$email]);

if ($stmt->rowCount() == 0) {
    $insert = $pdo->prepare("
        INSERT INTO users (name, email, password, role)
        VALUES ('Usuário Demo', ?, ?, 'admin')
    ");
    $insert->execute([$email, $password]);
    echo "Usuário demo criado com sucesso.<br>";
} else {
    echo "Usuário demo já existe.<br>";
}

echo "Login: demo@erp.com<br>";
echo "Senha: 123456";
?>