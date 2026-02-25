<?php
require_once 'config/config.php';
require_once 'includes/functions.php';
checkLogin();

// Estatísticas
$stats = [
    'active_projects' => 0,
    'total_budget' => 0,
    'team_members' => 0,
    'completed_projects' => 0
];

// Alertas Financeiros Globais (v3.0 ERP)
$cashflow_30 = calculateCashflow(30);
$dashboard_alerts = [];

if ($cashflow_30['projected_balance'] < 0) {
    $dashboard_alerts[] = [
        'type' => 'danger',
        'message' => 'ALERTA DE CAIXA: Saldo projetado negativo para os próximos 30 dias (' . formatCurrency($cashflow_30['projected_balance']) . ').'
    ];
} elseif ($cashflow_30['expected_expense'] > $cashflow_30['expected_income']) {
    // Fluxo negativo (mesmo que saldo total seja positivo? O requisito diz "Se fluxo negativo em 30 dias")
    // Assumindo "fluxo negativo" = despesas > receitas no período
    $dashboard_alerts[] = [
        'type' => 'warning',
        'message' => 'Risco de Caixa: Despesas superam receitas nos próximos 30 dias.'
    ];
}

// Alertas de Contratos (v3.5 ERP)
try {
    // 1. Contratos próximos do vencimento (30 dias)
    $stmt = $pdo->query("SELECT id, cliente_nome, data_fim FROM contracts WHERE status = 'ATIVO' AND data_fim BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)");
    $expiring_contracts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($expiring_contracts as $c) {
        $dashboard_alerts[] = [
            'type' => 'warning',
            'message' => "Contrato #{$c['id']} ({$c['cliente_nome']}) vence em " . date('d/m/Y', strtotime($c['data_fim'])) . "."
        ];
    }

    // 2. Medições Pendentes de Aprovação
    $stmt = $pdo->query("SELECT COUNT(*) FROM contract_measurements WHERE status = 'PENDENTE'");
    $pending_measurements = $stmt->fetchColumn();
    if ($pending_measurements > 0) {
        $dashboard_alerts[] = [
            'type' => 'info',
            'message' => "Há {$pending_measurements} medição(ões) pendente(s) de aprovação."
        ];
    }

    // 3. Alertas de Compras (v4.0 ERP)
    // 3.1 Solicitações Urgentes Pendentes
    $stmt = $pdo->query("SELECT COUNT(*) FROM purchase_requests WHERE status = 'PENDENTE' AND prioridade = 'URGENTE'");
    $urgent_requests = $stmt->fetchColumn();
    if ($urgent_requests > 0) {
        $dashboard_alerts[] = [
            'type' => 'danger',
            'message' => "Há {$urgent_requests} solicitação(ões) de compra URGENTE(S) pendente(s)."
        ];
    }

    // 3.2 OCs Abertas há mais de 15 dias
    $stmt = $pdo->query("SELECT COUNT(*) FROM purchase_orders WHERE status = 'ABERTA' AND data_emissao < DATE_SUB(CURDATE(), INTERVAL 15 DAY)");
    $old_orders = $stmt->fetchColumn();
    if ($old_orders > 0) {
        $dashboard_alerts[] = [
            'type' => 'warning',
            'message' => "Há {$old_orders} Ordem(ns) de Compra aberta(s) há mais de 15 dias."
        ];
    }

    // 4. Alertas de Fornecedores (v4.5 ERP)
    // 4.1 Fornecedores Bloqueados
    $stmt = $pdo->query("SELECT COUNT(*) FROM suppliers WHERE status = 'BLOQUEADO'");
    $blocked_suppliers = $stmt->fetchColumn();
    if ($blocked_suppliers > 0) {
        $dashboard_alerts[] = [
            'type' => 'danger',
            'message' => "ATENÇÃO: Há {$blocked_suppliers} fornecedor(es) BLOQUEADO(S)."
        ];
    }
    
    // 4.2 Fornecedores com Nota Baixa (< 3)
    $stmt = $pdo->query("SELECT s.razao_social, AVG(e.nota) as media 
                         FROM suppliers s 
                         JOIN supplier_evaluations e ON s.id = e.supplier_id 
                         GROUP BY s.id 
                         HAVING media < 3");
    $low_rating_suppliers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($low_rating_suppliers as $s) {
        $dashboard_alerts[] = [
            'type' => 'warning',
            'message' => "Fornecedor '{$s['razao_social']}' com avaliação CRÍTICA (" . number_format($s['media'], 1) . ")."
        ];
    }

} catch (PDOException $e) {
    // Silencioso
}

try {
    // Projetos Ativos
    $stmt = $pdo->query("SELECT COUNT(*) FROM projects WHERE status = 'in_progress'");
    $stats['active_projects'] = $stmt->fetchColumn();

    // Orçamento Total (Projetos Ativos)
    $stmt = $pdo->query("SELECT SUM(budget) FROM projects WHERE status = 'in_progress'");
    $stats['total_budget'] = $stmt->fetchColumn() ?: 0;

    // Membros da Equipe
    $stmt = $pdo->query("SELECT COUNT(*) FROM team_members");
    $stats['team_members'] = $stmt->fetchColumn();

    // Projetos Concluídos
    $stmt = $pdo->query("SELECT COUNT(*) FROM projects WHERE status = 'completed'");
    $stats['completed_projects'] = $stmt->fetchColumn();

} catch (PDOException $e) {
    // Log erro
}

include 'includes/header.php';
?>

<!-- Sidebar -->
<?php include 'includes/sidebar.php'; ?>

<!-- Page Content -->
<div id="content">
    <?php include 'includes/navbar.php'; ?>

    <h2>Dashboard</h2>
    
    <!-- Global Alerts (v3.0 ERP) -->
    <?php if (!empty($dashboard_alerts)): ?>
        <?php foreach ($dashboard_alerts as $alert): ?>
            <div class="alert alert-<?php echo $alert['type']; ?> alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <?php echo $alert['message']; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card text-white bg-primary mb-3">
                <div class="card-header">Obras em Andamento</div>
                <div class="card-body">
                    <h5 class="card-title"><?php echo $stats['active_projects']; ?></h5>
                    <p class="card-text">Projetos ativos no momento.</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-white bg-success mb-3">
                <div class="card-header">Orçamento Ativo</div>
                <div class="card-body">
                    <h5 class="card-title">R$ <?php echo number_format($stats['total_budget'], 2, ',', '.'); ?></h5>
                    <p class="card-text">Valor total em execução.</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-white bg-warning mb-3">
                <div class="card-header">Equipe</div>
                <div class="card-body">
                    <h5 class="card-title"><?php echo $stats['team_members']; ?></h5>
                    <p class="card-text">Profissionais cadastrados.</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-white bg-info mb-3">
                <div class="card-header">Obras Concluídas</div>
                <div class="card-body">
                    <h5 class="card-title"><?php echo $stats['completed_projects']; ?></h5>
                    <p class="card-text">Projetos finalizados.</p>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">Status dos Projetos</div>
                <div class="card-body">
                    <canvas id="projectStatusChart"></canvas>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">Tendência de Custos (Simulado)</div>
                <div class="card-body">
                    <canvas id="costTrendChart"></canvas>
                </div>
            </div>
        </div>
    </div>

</div>

<?php include 'includes/footer.php'; ?>

<script>
    // Configuração dos Gráficos
    document.addEventListener('DOMContentLoaded', function() {
        // Gráfico de Status
        var ctxStatus = document.getElementById('projectStatusChart').getContext('2d');
        var statusChart = new Chart(ctxStatus, {
            type: 'doughnut',
            data: {
                labels: ['Em Planejamento', 'Em Andamento', 'Concluído', 'Parado'],
                datasets: [{
                    data: [
                        <?php 
                        // Buscar dados reais
                        $statuses = ['planning', 'in_progress', 'completed', 'on_hold'];
                        $counts = [];
                        foreach ($statuses as $status) {
                            $stmt = $pdo->prepare("SELECT COUNT(*) FROM projects WHERE status = ?");
                            $stmt->execute([$status]);
                            $counts[] = $stmt->fetchColumn();
                        }
                        echo implode(',', $counts);
                        ?>
                    ],
                    backgroundColor: ['#ffc107', '#0d6efd', '#198754', '#dc3545']
                }]
            }
        });

        // Gráfico de Custos (Simulado por enquanto, pois tabela financeira pode estar vazia)
        var ctxCost = document.getElementById('costTrendChart').getContext('2d');
        var costChart = new Chart(ctxCost, {
            type: 'line',
            data: {
                labels: ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun'],
                datasets: [{
                    label: 'Despesas',
                    data: [12000, 19000, 3000, 5000, 2000, 3000], // Dados de exemplo
                    borderColor: '#dc3545',
                    tension: 0.1
                }, {
                    label: 'Receitas',
                    data: [15000, 25000, 5000, 10000, 8000, 12000], // Dados de exemplo
                    borderColor: '#198754',
                    tension: 0.1
                }]
            }
        });
    });
</script>
