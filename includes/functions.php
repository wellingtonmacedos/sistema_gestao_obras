<?php
function validateCPF($cpf) {
    // Extrai somente os números
    $cpf = preg_replace( '/[^0-9]/is', '', $cpf );
     
    // Verifica se foi informado todos os digitos corretamente
    if (strlen($cpf) != 11) {
        return false;
    }

    // Verifica se foi informada uma sequência de digitos repetidos. Ex: 111.111.111-11
    if (preg_match('/(\d)\1{10}/', $cpf)) {
        return false;
    }

    // Faz o calculo para validar o CPF
    for ($t = 9; $t < 11; $t++) {
        for ($d = 0, $c = 0; $c < $t; $c++) {
            $d += $cpf[$c] * (($t + 1) - $c);
        }
        $d = ((10 * $d) % 11) % 10;
        if ($cpf[$c] != $d) {
            return false;
        }
    }
    return true;
}

function validateCNPJ($cnpj) {
    $cnpj = preg_replace('/[^0-9]/', '', (string) $cnpj);
    
    // Valida tamanho
    if (strlen($cnpj) != 14)
        return false;

    // Valida primeiro dígito verificador
    for ($i = 0, $j = 5, $soma = 0; $i < 12; $i++)
    {
        $soma += $cnpj[$i] * $j;
        $j = ($j == 2) ? 9 : $j - 1;
    }

    $resto = $soma % 11;

    if ($cnpj[12] != ($resto < 2 ? 0 : 11 - $resto))
        return false;

    // Valida segundo dígito verificador
    for ($i = 0, $j = 6, $soma = 0; $i < 13; $i++)
    {
        $soma += $cnpj[$i] * $j;
        $j = ($j == 2) ? 9 : $j - 1;
    }

    $resto = $soma % 11;

    return $cnpj[13] == ($resto < 2 ? 0 : 11 - $resto);
}

function formatCPF($cpf) {
    return preg_replace("/(\d{3})(\d{3})(\d{3})(\d{2})/", "\$1.\$2.\$3-\$4", $cpf);
}

function cleanString($str) {
    return htmlspecialchars(strip_tags(trim($str)));
}

function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

function verify_csrf() {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die('Erro de segurança: Token CSRF inválido.');
    }
}

// Helpers Visuais e de Formatação (v2.5)

function getStatusBadge($status) {
    $badges = [
        'planning' => ['warning', 'Planejamento'],
        'in_progress' => ['primary', 'Em Andamento'],
        'completed' => ['success', 'Concluída'],
        'on_hold' => ['danger', 'Parada']
    ];
    $status_info = $badges[$status] ?? ['secondary', 'Desconhecido'];
    return "<span class='badge bg-{$status_info[0]}'>{$status_info[1]}</span>";
}

function formatCurrency($value) {
    return 'R$ ' . number_format((float)$value, 2, ',', '.');
}

function formatDate($date) {
    if (!$date) return '-';
    return date('d/m/Y', strtotime($date));
}

function formatPercent($value) {
    return number_format((float)$value, 1, ',', '.') . '%';
}

// v3.0 ERP Helpers

function calculateDRE($project_id) {
    global $pdo;
    
    // Receita Bruta (classificacao = RECEITA)
    $stmt = $pdo->prepare("SELECT SUM(amount) FROM project_transactions WHERE project_id = ? AND classificacao = 'RECEITA'");
    $stmt->execute([$project_id]);
    $gross_revenue = (float)$stmt->fetchColumn();
    
    // Custo Direto (classificacao = CUSTO_DIRETO)
    $stmt = $pdo->prepare("SELECT SUM(amount) FROM project_transactions WHERE project_id = ? AND classificacao = 'CUSTO_DIRETO'");
    $stmt->execute([$project_id]);
    $direct_costs = (float)$stmt->fetchColumn();
    
    // Custo Indireto (classificacao = CUSTO_INDIRETO)
    $stmt = $pdo->prepare("SELECT SUM(amount) FROM project_transactions WHERE project_id = ? AND classificacao = 'CUSTO_INDIRETO'");
    $stmt->execute([$project_id]);
    $indirect_costs = (float)$stmt->fetchColumn();
    
    $gross_profit = $gross_revenue - ($direct_costs + $indirect_costs);
    $margin_percent = $gross_revenue > 0 ? ($gross_profit / $gross_revenue) * 100 : 0;
    
    return [
        'gross_revenue' => $gross_revenue,
        'direct_costs' => $direct_costs,
        'indirect_costs' => $indirect_costs,
        'gross_profit' => $gross_profit,
        'margin_percent' => $margin_percent
    ];
}

function calculateCashflow($days = 30, $project_id = null) {
    global $pdo;
    
    $where_project = "";
    $params = [];
    
    if ($project_id) {
        $where_project = " AND project_id = ?";
        $params[] = $project_id;
    }
    
    // Entradas Previstas
    $sql_income = "SELECT SUM(amount) FROM cashflow_forecast 
                   WHERE type = 'income' AND status = 'pending' 
                   AND due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL $days DAY)" . $where_project;
    $stmt = $pdo->prepare($sql_income);
    $stmt->execute($params);
    $expected_income = (float)$stmt->fetchColumn();
    
    // Saídas Previstas
    $sql_expense = "SELECT SUM(amount) FROM cashflow_forecast 
                    WHERE type = 'expense' AND status = 'pending' 
                    AND due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL $days DAY)" . $where_project;
    $stmt = $pdo->prepare($sql_expense);
    $stmt->execute($params);
    $expected_expense = (float)$stmt->fetchColumn();
    
    $projected_balance = $expected_income - $expected_expense;
    
    return [
        'expected_income' => $expected_income,
        'expected_expense' => $expected_expense,
        'projected_balance' => $projected_balance
    ];
}
?>
