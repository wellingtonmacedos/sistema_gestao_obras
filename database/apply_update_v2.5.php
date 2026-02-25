<?php
require_once __DIR__ . '/../config/config.php';

try {
    $sql = file_get_contents(__DIR__ . '/update_v2.5.sql');
    
    // Split SQL by semicolon and execute each statement
    // Simple split might fail with stored procedures, but for this schema it's fine
    $statements = explode(';', $sql);
    
    foreach ($statements as $statement) {
        $statement = trim($statement);
        if (!empty($statement)) {
            try {
                $pdo->exec($statement);
                echo "Executado: " . substr($statement, 0, 50) . "...\n";
            } catch (PDOException $e) {
                // Ignore "duplicate column" errors if running multiple times
                if (strpos($e->getMessage(), 'Duplicate column name') !== false) {
                    echo "Coluna já existe: " . substr($statement, 0, 50) . "...\n";
                } else {
                    echo "Erro: " . $e->getMessage() . "\nSQL: $statement\n";
                }
            }
        }
    }
    
    echo "Atualização v2.5 concluída com sucesso!\n";
    
} catch (Exception $e) {
    echo "Erro fatal: " . $e->getMessage() . "\n";
}
?>
