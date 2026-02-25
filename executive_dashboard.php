<?php
require_once 'config/config.php';
require_once 'includes/functions.php';
checkLogin();

// Permissão: Apenas Admin e Gerente podem ver painel executivo
if (!checkPermission(['admin', 'manager'], false)) {
    $_SESSION['error_msg'] = "Acesso negado ao Painel Executivo.";
    header("Location: index.php");
    exit;
}

// =============================================================================================
// 1. KPIs
// =============================================================================================

// 1.1 Margem Média das Obras
// Margem = (Receita - Custo) / Receita
// Vamos calcular por obra e tirar a média.
// Consideramos apenas obras com Receita > 0 para não dividir por zero.

$sql_margin = "
    SELECT 
        p.id,
        COALESCE(SUM(CASE WHEN t.classificacao = 'RECEITA' THEN t.amount ELSE 0 END), 0) as receita,
        COALESCE(SUM(CASE WHEN t.classificacao != 'RECEITA' THEN t.amount ELSE 0 END), 0) as custo
    FROM projects p
    LEFT JOIN project_transactions t ON p.id = t.project_id
    GROUP BY p.id
    HAVING receita > 0
";
$stmt = $pdo->query($sql_margin);
$projects_financials = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total_margin_percent = 0;
$count_margin = 0;

foreach ($projects_financials as $pf) {
    $lucro = $pf['receita'] - $pf['custo'];
    $margem = ($lucro / $pf['receita']) * 100;
    $total_margin_percent += $margem;
    $count_margin++;
}
$avg_margin = $count_margin > 0 ? ($total_margin_percent / $count_margin) : 0;


// 1.2 Fluxo de Caixa 30 Dias (Projeção)
// Saldo projetado = Entradas Previstas - Saídas Previstas (nos próximos 30 dias)
$date_start = date('Y-m-d');
$date_end = date('Y-m-d', strtotime('+30 days'));

$sql_cashflow = "
    SELECT 
        SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END) as entradas,
        SUM(CASE WHEN type != 'income' THEN amount ELSE 0 END) as saidas
    FROM cashflow_forecast
    WHERE due_date BETWEEN ? AND ? AND status = 'pending'
";
$stmt = $pdo->prepare($sql_cashflow);
$stmt->execute([$date_start, $date_end]);
$cf_30d = $stmt->fetch(PDO::FETCH_ASSOC);
$saldo_30d = ($cf_30d['entradas'] ?? 0) - ($cf_30d['saidas'] ?? 0);


// 1.3 Obras com Orçamento Estourado
// Comparar Total Previsto (project_budgets) vs Total Realizado (project_transactions CUSTO_DIRETO)
// Precisamos somar por projeto.

$sql_budgets = "
    SELECT 
        p.id, 
        p.name,
        (SELECT COALESCE(SUM(valor_previsto), 0) FROM project_budgets WHERE project_id = p.id) as total_previsto,
        (SELECT COALESCE(SUM(amount), 0) FROM project_transactions WHERE project_id = p.id AND classificacao = 'CUSTO_DIRETO') as total_realizado
    FROM projects p
";
$stmt = $pdo->query($sql_budgets);
$projects_budgets = $stmt->fetchAll(PDO::FETCH_ASSOC);

$count_over_budget = 0;
$over_budget_projects = [];

foreach ($projects_budgets as $pb) {
    if ($pb['total_previsto'] > 0 && $pb['total_realizado'] > $pb['total_previsto']) {
        $count_over_budget++;
        $over_budget_projects[] = $pb;
    }
}


// 1.4 Top 5 Fornecedores (Volume de Compras em OCs não canceladas)
$sql_top_suppliers = "
    SELECT 
        s.razao_social, 
        SUM(o.valor_total) as total_compras
    FROM purchase_orders o
    JOIN suppliers s ON o.supplier_id = s.id
    WHERE o.status != 'CANCELADA'
    GROUP BY s.id
    ORDER BY total_compras DESC
    LIMIT 5
";
$top_suppliers = $pdo->query($sql_top_suppliers)->fetchAll(PDO::FETCH_ASSOC);


// 1.5 Contratos Próximos do Vencimento (30 dias)
$sql_contracts_expiring = "
    SELECT c.*, p.name as project_name
    FROM contracts c
    JOIN projects p ON c.project_id = p.id
    WHERE c.data_fim BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
    AND c.status = 'ATIVO'
";
$expiring_contracts = $pdo->query($sql_contracts_expiring)->fetchAll(PDO::FETCH_ASSOC);


// =============================================================================================
// 2. ALERTAS CONSOLIDADOS
// =============================================================================================

$alerts = [];

// Orçamento Estourado
if ($count_over_budget > 0) {
    $alerts[] = [
        'type' => 'danger',
        'icon' => 'fas fa-exclamation-circle',
        'message' => "<strong>$count_over_budget obra(s)</strong> excederam o orçamento previsto.",
        'details' => $over_budget_projects
    ];
}

// Estoque Negativo
// Verificar saldo de todos os itens em todas as obras
$sql_stock_negative = "
    SELECT 
        p.name as project_name,
        i.nome as item_name,
        SUM(CASE WHEN m.tipo='ENTRADA' THEN m.quantidade ELSE -m.quantidade END) as saldo
    FROM stock_movements m
    JOIN projects p ON m.project_id = p.id
    JOIN stock_items i ON m.item_id = i.id
    GROUP BY m.project_id, m.item_id
    HAVING saldo < 0
";
$negative_stock_items = $pdo->query($sql_stock_negative)->fetchAll(PDO::FETCH_ASSOC);

if (count($negative_stock_items) > 0) {
    $alerts[] = [
        'type' => 'danger',
        'icon' => 'fas fa-boxes',
        'message' => "<strong>" . count($negative_stock_items) . " ite(ns)</strong> com saldo negativo no estoque.",
        'link' => 'stock_consumption.php'
    ];
}

// Fornecedores Bloqueados
$sql_blocked_suppliers = "SELECT COUNT(*) FROM suppliers WHERE status = 'BLOQUEADO'";
$count_blocked = $pdo->query($sql_blocked_suppliers)->fetchColumn();

if ($count_blocked > 0) {
    $alerts[] = [
        'type' => 'warning',
        'icon' => 'fas fa-ban',
        'message' => "<strong>$count_blocked fornecedor(es)</strong> estão bloqueados no sistema.",
        'link' => 'suppliers.php?status=BLOQUEADO'
    ];
}

// Fluxo de Caixa Negativo
if ($saldo_30d < 0) {
    $alerts[] = [
        'type' => 'warning',
        'icon' => 'fas fa-money-bill-wave',
        'message' => "Fluxo de caixa projetado para 30 dias está <strong>NEGATIVO (" . formatCurrency($saldo_30d) . ")</strong>.",
        'link' => 'cashflow.php'
    ];
}

// Medições Pendentes
$sql_pending_measurements = "
    SELECT COUNT(*) 
    FROM contract_measurements 
    WHERE status = 'PENDENTE'
";
$count_pending_measurements = $pdo->query($sql_pending_measurements)->fetchColumn();

if ($count_pending_measurements > 0) {
    $alerts[] = [
        'type' => 'info',
        'icon' => 'fas fa-ruler-combined',
        'message' => "<strong>$count_pending_measurements medição(ões)</strong> de contrato aguardando aprovação.",
        // Idealmente linkar para uma lista de medições pendentes, mas contracts.php serve
        'link' => 'contracts.php' 
    ];
}


include 'includes/header.php';
?>

<!-- Sidebar -->
<?php include 'includes/sidebar.php'; ?>

<!-- Page Content -->
<div id="content">
    <?php include 'includes/navbar.php'; ?>

    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Painel Executivo</h2>
            <div class="text-muted">Visão Estratégica Consolidada</div>
        </div>

        <!-- KPIs Cards -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card text-white bg-primary h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="card-title mb-0">Margem Média</h6>
                                <h2 class="mt-2 mb-0"><?php echo number_format($avg_margin, 1); ?>%</h2>
                            </div>
                            <i class="fas fa-percentage fa-2x opacity-50"></i>
                        </div>
                        <small>Média de lucratividade das obras</small>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card text-white <?php echo $saldo_30d >= 0 ? 'bg-success' : 'bg-danger'; ?> h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="card-title mb-0">Fluxo (30d)</h6>
                                <h2 class="mt-2 mb-0"><?php echo formatCurrency($saldo_30d); ?></h2>
                            </div>
                            <i class="fas fa-chart-line fa-2x opacity-50"></i>
                        </div>
                        <small>Projeção de Saldo (30 dias)</small>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card text-white <?php echo $count_over_budget > 0 ? 'bg-danger' : 'bg-success'; ?> h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="card-title mb-0">Orçamento Crítico</h6>
                                <h2 class="mt-2 mb-0"><?php echo $count_over_budget; ?></h2>
                            </div>
                            <i class="fas fa-exclamation-triangle fa-2x opacity-50"></i>
                        </div>
                        <small>Obras acima do orçamento</small>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card text-white bg-info h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="card-title mb-0">Pendências</h6>
                                <h2 class="mt-2 mb-0"><?php echo $count_pending_measurements; ?></h2>
                            </div>
                            <i class="fas fa-tasks fa-2x opacity-50"></i>
                        </div>
                        <small>Medições aguardando aprovação</small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Alertas -->
        <?php if (!empty($alerts)): ?>
            <h4 class="mb-3">Alertas e Atenção</h4>
            <div class="row mb-4">
                <?php foreach ($alerts as $alert): ?>
                    <div class="col-md-12 mb-2">
                        <div class="alert alert-<?php echo $alert['type']; ?> d-flex align-items-center" role="alert">
                            <i class="<?php echo $alert['icon']; ?> me-3 fa-lg"></i>
                            <div class="flex-grow-1">
                                <?php echo $alert['message']; ?>
                                <?php if (isset($alert['details']) && !empty($alert['details'])): ?>
                                    <ul class="mb-0 mt-1 small">
                                        <?php foreach ($alert['details'] as $det): ?>
                                            <li><?php echo htmlspecialchars($det['name']); ?> (Prev: <?php echo formatCurrency($det['total_previsto']); ?> | Real: <?php echo formatCurrency($det['total_realizado']); ?>)</li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                            <?php if (isset($alert['link'])): ?>
                                <a href="<?php echo $alert['link']; ?>" class="btn btn-sm btn-outline-dark ms-3">Ver Detalhes</a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="row">
            <!-- Top Fornecedores -->
            <div class="col-md-6 mb-4">
                <div class="card h-100">
                    <div class="card-header">Top 5 Fornecedores (Volume de Compras)</div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Fornecedor</th>
                                        <th class="text-end">Total Comprado</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($top_suppliers)): ?>
                                        <tr><td colspan="2" class="text-center text-muted">Nenhum dado disponível</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($top_suppliers as $s): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($s['razao_social']); ?></td>
                                                <td class="text-end"><?php echo formatCurrency($s['total_compras']); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Contratos Vencendo -->
            <div class="col-md-6 mb-4">
                <div class="card h-100">
                    <div class="card-header">Contratos a Vencer (Próximos 30 dias)</div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Obra</th>
                                        <th>Cliente</th>
                                        <th>Vencimento</th>
                                        <th class="text-end">Valor</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($expiring_contracts)): ?>
                                        <tr><td colspan="4" class="text-center text-muted">Nenhum contrato vencendo em breve</td></tr>
                                    <?php else: ?>
                                        <?php foreach ($expiring_contracts as $c): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($c['project_name']); ?></td>
                                                <td><?php echo htmlspecialchars($c['cliente_nome']); ?></td>
                                                <td><?php echo formatDate($c['data_fim']); ?></td>
                                                <td class="text-end"><?php echo formatCurrency($c['valor_total']); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<?php include 'includes/footer.php'; ?>
