<?php 
echo "<h2>Verificação de Ambiente</h2>"; 
 
echo "PHP Version: " . phpversion() . "<br>"; 
 
echo "PDO: " . (extension_loaded('pdo') ? 'OK' : 'ERRO') . "<br>"; 
echo "PDO MySQL: " . (extension_loaded('pdo_mysql') ? 'OK' : 'ERRO') . "<br>"; 
echo "OpenSSL: " . (extension_loaded('openssl') ? 'OK' : 'ERRO') . "<br>"; 
echo "File Permissions (backups): " . (is_writable('backups') ? 'OK' : 'ERRO') . "<br>";
