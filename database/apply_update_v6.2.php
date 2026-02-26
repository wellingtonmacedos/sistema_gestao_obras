<?php
require_once __DIR__ . '/../config/config.php';

try {
    $sql = file_get_contents(__DIR__ . '/update_v6.2.sql');
    
    // Split SQL into individual queries to handle errors better
    $queries = explode(';', $sql);
    
    foreach ($queries as $query) {
        $query = trim($query);
        if (!empty($query)) {
            try {
                $pdo->exec($query);
                echo "Executado: " . substr($query, 0, 50) . "...\n";
            } catch (PDOException $e) {
                // Ignore "Table already exists" or "Duplicate column" errors
                if (strpos($e->getMessage(), "Table") !== false && strpos($e->getMessage(), "already exists") !== false) {
                    echo "Nota: Tabela já existe (ignorado).\n";
                } elseif (strpos($e->getMessage(), "Duplicate column name") !== false) {
                    echo "Nota: Coluna já existe (ignorado).\n";
                } else {
                    echo "Erro ao executar query: " . $e->getMessage() . "\n";
                }
            }
        }
    }
    
    echo "Atualização v6.2 (Backup & Maintenance) aplicada com sucesso!\n";
} catch (Exception $e) {
    echo "Erro fatal: " . $e->getMessage() . "\n";
}
?>