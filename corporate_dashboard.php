<?php
require_once 'config/config.php';
require_once 'includes/functions.php';
checkLogin();

// Permissão: Apenas Admin e Manager
if (!checkPermission(['admin', 'manager'], false)) {
    $_SESSION['error_msg'] = "Acesso negado ao Painel Corporativo.";
    header("Location: index.php");
    exit;
}

// =============================================================================================
// 1. DADOS CONSOLIDADOS (RECEITA, CUSTO, LUCRO, MARGEM)
// =============================================================================================

// Receita Total
$stmt = $pdo->query("SELECT SUM(amount) FROM project_transactions WHERE classificacao = 'RECEITA'");
$receita_total = (float)$stmt->fetchColumn();

// Custo Total
$stmt = $pdo->query("SELECT SUM(amount) FROM project_transactions WHERE classificacao != 'RECEITA'");
$custo_total = (float)$stmt->fetchColumn();

// Lucro e Margem
$lucro_total = $receita_total - $custo_total;
$margem_total = $receita_total > 0 ? ($lucro_total / $receita_total) * 100 : 0;

// Badge da Margem
$margem_class = 'bg-danger';
if ($margem_total >= 20) {
    $margem_class = 'bg-success';
} elseif ($margem_total >= 10) {
    $margem_class = 'bg-warning text-dark';
}

// =============================================================================================
// 2. FLUXO DE CAIXA CONSOLIDADO (30 DIAS)
// =============================================================================================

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

$entradas_30d = (float)$cf_30d['entradas'];
$saidas_30d = (float)$cf_30d['saidas'];
$saldo_projetado = $entradas_30d - $saidas_30d;

// Capital de Giro (Entradas Previstas - Saídas Previstas) - Neste contexto é igual ao saldo projetado
$capital_giro = $saldo_projetado;

// =============================================================================================
// 3. ENDIVIDAMENTO CORPORATIVO (Passivo Projetado Total)
// =============================================================================================

// Passivo Total (Todas as saídas pendentes, não só 30 dias)
$stmt = $pdo->query("SELECT SUM(amount) FROM cashflow_forecast WHERE type = 'expense' AND status = 'pending'");
$passivo_projetado = (float)$stmt->fetchColumn();

// =============================================================================================
// 4. RANKING DE OBRAS & DADOS PARA GRÁFICOS
// =============================================================================================

$sql_projects = "
    SELECT 
        p.id, 
        p.name,
        COALESCE(SUM(CASE WHEN t.classificacao = 'RECEITA' THEN t.amount ELSE 0 END), 0) as receita,
        COALESCE(SUM(CASE WHEN t.classificacao != 'RECEITA' THEN t.amount ELSE 0 END), 0) as custo
    FROM projects p
    LEFT JOIN project_transactions t ON t.project_id = p.id
    GROUP BY p.id
    ORDER BY (receita - custo) DESC
";
$projects_data = $pdo->query($sql_projects)->fetchAll(PDO::FETCH_ASSOC);

// Processar dados para Ranking e Gráficos
$top_profitable = [];
$low_margin_projects = [];
$chart_labels = [];
$chart_margins = [];

foreach ($projects_data as $p) {
    $lucro = $p['receita'] - $p['custo'];
    $margem = $p['receita'] > 0 ? ($lucro / $p['receita']) * 100 : 0;
    
    // Top 5 (já está ordenado por lucro)
    if (count($top_profitable) < 5) {
        $top_profitable[] = [
            'name' => $p['name'],
            'lucro' => $lucro,
            'margem' => $margem
        ];
    }
    
    // Baixa Margem (< 10%) e com alguma receita (obra ativa)
    if ($margem < 10 && $p['receita'] > 0) {
        $low_margin_projects[] = [
            'name' => $p['name'],
            'margem' => $margem
        ];
    }
    
    // Dados para Gráfico de Margem
    if ($p['receita'] > 0) {
        $chart_labels[] = $p['name'];
        $chart_margins[] = number_format($margem, 1, '.', '');
    }
}

// =============================================================================================
// 5. DRE CONSOLIDADA (DETALHAMENTO)
// =============================================================================================

// Custos Diretos
$stmt = $pdo->query("SELECT SUM(amount) FROM project_transactions WHERE classificacao = 'CUSTO_DIRETO'");
$custo_direto_total = (float)$stmt->fetchColumn();

// Custos Indiretos
$stmt = $pdo->query("SELECT SUM(amount) FROM project_transactions WHERE classificacao = 'CUSTO_INDIRETO'");
$custo_indireto_total = (float)$stmt->fetchColumn();

// Lucro Operacional (Receita - Custos)
$lucro_operacional = $receita_total - ($custo_direto_total + $custo_indireto_total);

// =============================================================================================
// 6. ALERTAS CORPORATIVOS
// =============================================================================================

$alerts = [];

// Risco Corporativo de Caixa
if ($saldo_projetado < 0) {
    $alerts[] = [
        'type' => 'danger',
        'icon' => 'fas fa-money-bill-wave',
        'message' => '<strong>Risco Corporativo de Caixa:</strong> Fluxo projetado (30d) negativo em ' . formatCurrency($saldo_projetado)
    ];
}

// Capital de Giro Negativo (Redundante com fluxo se for o mesmo período, mas vamos manter como KPI separado se necessário)
// O user pediu badge vermelho para capital de giro negativo.

// Obras com Orçamento Estourado
$sql_over_budget = "
    SELECT p.name 
    FROM projects p 
    JOIN project_budgets b ON b.project_id = p.id
    JOIN (
        SELECT project_id, SUM(amount) as realizado 
        FROM project_transactions 
        WHERE classificacao = 'CUSTO_DIRETO' 
        GROUP BY project_id
    ) t ON t.project_id = p.id
    GROUP BY p.id
    HAVING SUM(b.valor_previsto) < t.realizado
";
$over_budget_projects = $pdo->query($sql_over_budget)->fetchAll(PDO::FETCH_COLUMN);

if (!empty($over_budget_projects)) {
    $alerts[] = [
        'type' => 'warning',
        'icon' => 'fas fa-exclamation-triangle',
        'message' => '<strong>Orçamento Estourado:</strong> ' . implode(', ', $over_budget_projects)
    ];
}

// Obras com Margem < 10%
if (!empty($low_margin_projects)) {
    $names = array_column($low_margin_projects, 'name');
    $alerts[] = [
        'type' => 'warning',
        'icon' => 'fas fa-chart-line',
        'message' => '<strong>Baixa Rentabilidade (<10%):</strong> ' . implode(', ', $names)
    ];
}

// Estoque Negativo
$sql_stock_neg = "SELECT COUNT(DISTINCT project_id) FROM stock_movements GROUP BY project_id, item_id HAVING SUM(CASE WHEN tipo='ENTRADA' THEN quantidade ELSE -quantidade END) < 0";
$stmt = $pdo->query($sql_stock_neg);
$projects_with_neg_stock = $stmt->fetchAll();
if (count($projects_with_neg_stock) > 0) {
    $alerts[] = [
        'type' => 'danger',
        'icon' => 'fas fa-boxes',
        'message' => '<strong>Estoque Negativo:</strong> Detectado em ' . count($projects_with_neg_stock) . ' obra(s).'
    ];
}

// Fornecedor Bloqueado com OC Ativa
$sql_blocked_active = "
    SELECT COUNT(DISTINCT s.id) 
    FROM suppliers s
    JOIN purchase_orders o ON o.supplier_id = s.id
    WHERE s.status = 'BLOQUEADO' 
    AND o.status = 'APROVADA'
";
$blocked_active_count = (int)$pdo->query($sql_blocked_active)->fetchColumn();

if ($blocked_active_count > 0) {
    $alerts[] = [
        'type' => 'danger',
        'icon' => 'fas fa-ban',
        'message' => "<strong>Risco Fornecedor:</strong> $blocked_active_count fornecedor(es) bloqueado(s) com Ordens de Compra ativas."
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
            <div>
                <h2>Painel Corporativo</h2>
                <span class="badge bg-secondary">v6.0 Corporate Consolidation</span>
            </div>
            <div class="text-end">
                <small class="text-muted">Dados Consolidados</small>
            </div>
        </div>

        <!-- Alertas -->
        <?php foreach ($alerts as $alert): ?>
            <div class="alert alert-<?php echo $alert['type']; ?> d-flex align-items-center mb-3">
                <i class="<?php echo $alert['icon']; ?> me-3 fa-lg"></i>
                <div><?php echo $alert['message']; ?></div>
            </div>
        <?php endforeach; ?>

        <!-- KPIs Principais -->
        <div class="row mb-4">
            <!-- Receita Total -->
            <div class="col-md-3">
                <div class="card h-100 border-start border-4 border-success">
                    <div class="card-body">
                        <h6 class="text-muted text-uppercase mb-2">Receita Total</h6>
                        <h3 class="mb-0 text-success"><?php echo formatCurrency($receita_total); ?></h3>
                    </div>
                </div>
            </div>
            
            <!-- Custo Total -->
            <div class="col-md-3">
                <div class="card h-100 border-start border-4 border-danger">
                    <div class="card-body">
                        <h6 class="text-muted text-uppercase mb-2">Custo Total</h6>
                        <h3 class="mb-0 text-danger"><?php echo formatCurrency($custo_total); ?></h3>
                    </div>
                </div>
            </div>

            <!-- Margem Consolidada -->
            <div class="col-md-3">
                <div class="card h-100 text-white <?php echo $margem_class; ?>">
                    <div class="card-body">
                        <h6 class="text-uppercase mb-2">Margem Consolidada</h6>
                        <div class="d-flex justify-content-between align-items-end">
                            <h3 class="mb-0"><?php echo number_format($margem_total, 1); ?>%</h3>
                            <small>Lucro: <?php echo formatCurrency($lucro_total); ?></small>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Capital de Giro -->
            <div class="col-md-3">
                <div class="card h-100 text-white <?php echo $capital_giro < 0 ? 'bg-danger' : 'bg-primary'; ?>">
                    <div class="card-body">
                        <h6 class="text-uppercase mb-2">Capital de Giro (30d)</h6>
                        <h3 class="mb-0"><?php echo formatCurrency($capital_giro); ?></h3>
                        <small>Passivo Proj.: <?php echo formatCurrency($passivo_projetado); ?></small>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Coluna Esquerda: DRE e Gráficos -->
            <div class="col-lg-8">
                <!-- DRE Consolidada -->
                <div class="card mb-4">
                    <div class="card-header bg-light fw-bold">
                        <i class="fas fa-file-invoice-dollar me-2"></i> Demonstativo de Resultado Consolidado (DRE)
                    </div>
                    <div class="card-body p-0">
                        <table class="table table-striped mb-0">
                            <tbody>
                                <tr>
                                    <td class="ps-4">Receita Bruta</td>
                                    <td class="text-end fw-bold text-success"><?php echo formatCurrency($receita_total); ?></td>
                                    <td class="text-end text-muted">100%</td>
                                </tr>
                                <tr>
                                    <td class="ps-4">(-) Custos Diretos</td>
                                    <td class="text-end text-danger"><?php echo formatCurrency($custo_direto_total); ?></td>
                                    <td class="text-end text-muted"><?php echo $receita_total > 0 ? number_format(($custo_direto_total/$receita_total)*100, 1) : 0; ?>%</td>
                                </tr>
                                <tr>
                                    <td class="ps-4">(-) Custos Indiretos</td>
                                    <td class="text-end text-danger"><?php echo formatCurrency($custo_indireto_total); ?></td>
                                    <td class="text-end text-muted"><?php echo $receita_total > 0 ? number_format(($custo_indireto_total/$receita_total)*100, 1) : 0; ?>%</td>
                                </tr>
                                <tr class="table-dark">
                                    <td class="ps-4 fw-bold">(=) Lucro Operacional</td>
                                    <td class="text-end fw-bold"><?php echo formatCurrency($lucro_operacional); ?></td>
                                    <td class="text-end"><?php echo number_format($margem_total, 1); ?>%</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Gráficos -->
                <div class="row">
                    <div class="col-md-6 mb-4">
                        <div class="card h-100">
                            <div class="card-header">Margem por Obra (%)</div>
                            <div class="card-body">
                                <canvas id="marginChart"></canvas>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6 mb-4">
                        <div class="card h-100">
                            <div class="card-header">Receita x Custo Consolidado</div>
                            <div class="card-body">
                                <canvas id="revCostChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Coluna Direita: Rankings -->
            <div class="col-lg-4">
                <!-- Top 5 Lucrativas -->
                <div class="card mb-4">
                    <div class="card-header bg-success text-white">
                        <i class="fas fa-trophy me-2"></i> Top 5 Obras (Lucro)
                    </div>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($top_profitable as $idx => $tp): ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <div>
                                <span class="badge bg-white text-success rounded-pill me-2"><?php echo $idx + 1; ?></span>
                                <?php echo htmlspecialchars($tp['name']); ?>
                            </div>
                            <div class="text-end">
                                <div class="fw-bold text-success"><?php echo formatCurrency($tp['lucro']); ?></div>
                                <small class="text-muted"><?php echo number_format($tp['margem'], 1); ?>%</small>
                            </div>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <!-- Obras Baixa Performance -->
                <div class="card mb-4">
                    <div class="card-header bg-warning text-dark">
                        <i class="fas fa-exclamation-circle me-2"></i> Atenção (Margem < 10%)
                    </div>
                    <ul class="list-group list-group-flush">
                        <?php if (empty($low_margin_projects)): ?>
                            <li class="list-group-item text-muted text-center">Nenhuma obra em alerta.</li>
                        <?php else: ?>
                            <?php foreach ($low_margin_projects as $lm): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                <?php echo htmlspecialchars($lm['name']); ?>
                                <span class="badge bg-danger"><?php echo number_format($lm['margem'], 1); ?>%</span>
                            </li>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </ul>
                </div>

                <!-- Fluxo Resumido -->
                <div class="card">
                    <div class="card-header">Fluxo 30 Dias</div>
                    <div class="card-body">
                        <div class="d-flex justify-content-between mb-2">
                            <span>Entradas:</span>
                            <span class="text-success"><?php echo formatCurrency($entradas_30d); ?></span>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span>Saídas:</span>
                            <span class="text-danger"><?php echo formatCurrency($saidas_30d); ?></span>
                        </div>
                        <hr>
                        <div class="d-flex justify-content-between fw-bold">
                            <span>Saldo:</span>
                            <span class="<?php echo $saldo_projetado >= 0 ? 'text-success' : 'text-danger'; ?>">
                                <?php echo formatCurrency($saldo_projetado); ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Gráfico de Margem por Obra
const ctxMargin = document.getElementById('marginChart').getContext('2d');
new Chart(ctxMargin, {
    type: 'bar',
    data: {
        labels: <?php echo json_encode($chart_labels); ?>,
        datasets: [{
            label: 'Margem (%)',
            data: <?php echo json_encode($chart_margins); ?>,
            backgroundColor: 'rgba(54, 162, 235, 0.6)',
            borderColor: 'rgba(54, 162, 235, 1)',
            borderWidth: 1
        }]
    },
    options: {
        responsive: true,
        scales: {
            y: { beginAtZero: true }
        }
    }
});

// Gráfico Receita x Custo
const ctxRC = document.getElementById('revCostChart').getContext('2d');
new Chart(ctxRC, {
    type: 'doughnut',
    data: {
        labels: ['Receita', 'Custo'],
        datasets: [{
            data: [<?php echo $receita_total; ?>, <?php echo $custo_total; ?>],
            backgroundColor: ['#198754', '#dc3545'],
        }]
    },
    options: {
        responsive: true
    }
});
</script>

<?php include 'includes/footer.php'; ?>
