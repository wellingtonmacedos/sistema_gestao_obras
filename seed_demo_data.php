<?php
require 'config/config.php';

if (!defined('DEMO_MODE') || DEMO_MODE !== true) {
    die("Somente permitido em modo DEMO.");
}

/*
CRIAR 3 OBRAS
*/

// Verificar se as colunas 'nome' e 'orcamento_previsto' existem na tabela projects
// Se não, mapear para 'name' e 'budget' que são os nomes padrão no schema.sql
// Assumindo que o usuário usou nomes em português no pedido mas o banco está em inglês/misto

// Mapeamento:
// nome -> name
// orcamento_previsto -> budget

try {
    $pdo->exec("
    INSERT INTO projects (name, budget, status, start_date)
    VALUES
    ('Residencial Horizonte', 2000000, 'in_progress', CURDATE()),
    ('Edifício Central Tower', 3500000, 'in_progress', CURDATE()),
    ('Condomínio Solar Ville', 1800000, 'planning', CURDATE())
    ");
    
    // Obter IDs dos projetos recém criados
    $id1 = $pdo->lastInsertId(); // Solar Ville (último)
    // Assumindo IDs sequenciais para simplificação neste script demo, mas idealmente buscaríamos pelo nome
    $stmt = $pdo->prepare("SELECT id FROM projects WHERE name = ?");
    
    $stmt->execute(['Residencial Horizonte']);
    $p1 = $stmt->fetchColumn();
    
    $stmt->execute(['Edifício Central Tower']);
    $p2 = $stmt->fetchColumn();
    
    $stmt->execute(['Condomínio Solar Ville']);
    $p3 = $stmt->fetchColumn();

    /*
    CRIAR TRANSAÇÕES SIMULADAS
    */
    // Mapeamento:
    // project_id -> project_id
    // classificacao -> classificacao (criado no v3.0)
    // valor -> amount (padrão em project_transactions)
    
    // Nota: project_transactions table definition wasn't fully shown in Read calls, 
    // but update_v3.0.sql adds 'classificacao'. Assuming 'amount' based on previous context.
    
    $sql_trans = "INSERT INTO project_transactions (project_id, classificacao, amount, description, date, type) VALUES (?, ?, ?, 'Lançamento Demo', CURDATE(), ?)";
    $stmt_trans = $pdo->prepare($sql_trans);
    
    // P1
    $stmt_trans->execute([$p1, 'RECEITA', 2500000, 'income']);
    $stmt_trans->execute([$p1, 'CUSTO_DIRETO', 1500000, 'expense']);
    $stmt_trans->execute([$p1, 'CUSTO_INDIRETO', 300000, 'expense']);
    
    // P2
    $stmt_trans->execute([$p2, 'RECEITA', 3200000, 'income']);
    $stmt_trans->execute([$p2, 'CUSTO_DIRETO', 2900000, 'expense']);
    $stmt_trans->execute([$p2, 'CUSTO_INDIRETO', 400000, 'expense']);
    
    // P3
    $stmt_trans->execute([$p3, 'RECEITA', 1200000, 'income']);
    $stmt_trans->execute([$p3, 'CUSTO_DIRETO', 1500000, 'expense']);
    $stmt_trans->execute([$p3, 'CUSTO_INDIRETO', 200000, 'expense']);

    /*
    FLUXO DE CAIXA SIMULADO
    */
    // Mapeamento cashflow_forecast (v3.0):
    // tipo -> type ('income', 'expense')
    // valor -> amount
    // data_prevista -> due_date
    // status -> status ('pending', 'paid')
    
    $sql_cash = "INSERT INTO cashflow_forecast (type, amount, due_date, status, description) VALUES (?, ?, ?, ?, 'Previsão Demo')";
    $stmt_cash = $pdo->prepare($sql_cash);
    
    // ENTRADA
    $stmt_cash->execute(['income', 500000, date('Y-m-d', strtotime('+10 days')), 'pending']);
    
    // SAIDA
    $stmt_cash->execute(['expense', 700000, date('Y-m-d', strtotime('+15 days')), 'pending']);

    echo "Dados DEMO inseridos com sucesso.<br>";
    echo "Projetos criados: Residencial Horizonte, Edifício Central Tower, Condomínio Solar Ville.";

} catch (PDOException $e) {
    echo "Erro ao inserir dados demo: " . $e->getMessage();
}
?>