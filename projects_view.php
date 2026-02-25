<?php
require_once 'config/config.php';
require_once 'includes/functions.php';

checkLogin();

$id = $_GET['id'] ?? 0;
$stmt = $pdo->prepare("SELECT * FROM projects WHERE id = ?");
$stmt->execute([$id]);
$project = $stmt->fetch();

if (!$project) {
    die("Obra não encontrada.");
}

// Processar formulário de Orçamento (Novo Item - v5.1)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_budget'])) {
    verify_csrf();
    $categoria = cleanString($_POST['categoria']);
    $valor_previsto = str_replace('.', '', $_POST['valor_previsto']);
    $valor_previsto = str_replace(',', '.', $valor_previsto);
    $valor_previsto = (float) $valor_previsto;

    try {
        $stmt = $pdo->prepare("INSERT INTO project_budgets (project_id, categoria, valor_previsto) VALUES (?, ?, ?)");
        $stmt->execute([$id, $categoria, $valor_previsto]);
        header("Location: projects_view.php?id=$id&msg=budget_added");
        exit;
    } catch (Exception $e) {
        $error = "Erro ao adicionar orçamento: " . $e->getMessage();
    }
}

// Processar formulário financeiro (Nova Transação)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_transaction'])) {
    
    verify_csrf();

    $type = $_POST['type'];
    $category = cleanString($_POST['category']);
    $description = cleanString($_POST['description']);
    $classificacao = cleanString($_POST['classificacao']);
    
    // Format BRL to Decimal
    $amount = str_replace('.', '', $_POST['amount']);
    $amount = str_replace(',', '.', $amount);
    $amount = (float) $amount;
    
    $transaction_date = $_POST['transaction_date'];

    $pdo->beginTransaction();

    try {
        // v5.1: Salvar também na coluna 'categoria'
        $stmt = $pdo->prepare("INSERT INTO project_transactions (project_id, type, category, description, amount, transaction_date, classificacao, categoria) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$id, $type, $category, $description, $amount, $transaction_date, $classificacao, $category]);
        
        // Integração Automática com Fluxo de Caixa (v3.0 ERP)
        $cashflow_type = ($classificacao == 'RECEITA') ? 'income' : 'expense';
        $cashflow_stmt = $pdo->prepare("INSERT INTO cashflow_forecast (project_id, type, description, amount, due_date, status) VALUES (?, ?, ?, ?, ?, 'paid')");
        $cashflow_stmt->execute([$id, $cashflow_type, "Ref. Transação: $description", $amount, $transaction_date]);

        // Log Action
        $logStmt = $pdo->prepare("INSERT INTO project_logs (project_id, user_id, action) VALUES (?, ?, ?)");
        $logStmt->execute([$id, $_SESSION['user_id'], "Nova transação financeira ($classificacao): " . ($type == 'income' ? 'Receita' : 'Despesa') . " - R$ " . number_format($amount, 2, ',', '.')]);

        $pdo->commit();
        
        // Redirect to avoid form resubmission
        header("Location: projects_view.php?id=$id&msg=transaction_added");
        exit;
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "Erro ao adicionar transação: " . $e->getMessage();
    }
}

// Buscar transações
$stmt = $pdo->prepare("SELECT * FROM project_transactions WHERE project_id = ? ORDER BY transaction_date DESC");
$stmt->execute([$id]);
$transactions = $stmt->fetchAll();

// Calcular Totais e KPIs
$total_income = 0;
$total_expenses = 0;

foreach ($transactions as $t) {
    if ($t['type'] == 'income') {
        $total_income += $t['amount'];
    } else {
        $total_expenses += $t['amount'];
    }
}

// DRE da Obra (v3.0 ERP)
$dre = calculateDRE($id);

$balance = $total_income - $total_expenses; // Saldo de Caixa
$budget_balance = $project['budget'] - $total_expenses; // Saldo do Orçamento
$budget_execution_percent = $project['budget'] > 0 ? ($total_expenses / $project['budget']) * 100 : 0;

// v5.1: Controle Orçamentário (Previsto x Realizado)
$stmt = $pdo->prepare("SELECT * FROM project_budgets WHERE project_id = ? ORDER BY categoria");
$stmt->execute([$id]);
$budgets = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Mapear Realizado (apenas CUSTO_DIRETO conforme requisito)
$stmt = $pdo->prepare("SELECT categoria, SUM(amount) as realizado FROM project_transactions WHERE project_id = ? AND classificacao = 'CUSTO_DIRETO' GROUP BY categoria");
$stmt->execute([$id]);
$realized_by_cat = [];
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $realized_by_cat[$row['categoria']] = $row['realizado'];
}

// Buscar Logs
$stmt = $pdo->prepare("SELECT l.*, u.username FROM project_logs l LEFT JOIN users u ON l.user_id = u.id WHERE l.project_id = ? ORDER BY l.created_at DESC");
$stmt->execute([$id]);
$logs = $stmt->fetchAll();

// Lógica de Alertas
$alerts = [];

// 1. Orçamento Excedido
if ($total_expenses > $project['budget']) {
    $alerts[] = ['type' => 'danger', 'message' => 'Orçamento Excedido!', 'icon' => 'exclamation-circle'];
}

// 2. Risco de Atraso
$today = new DateTime();
$start = new DateTime($project['start_date']);
$end = new DateTime($project['expected_end_date']);
$total_days = $start->diff($end)->days;
$elapsed_days = $start->diff($today)->days;

if ($total_days > 0 && $today > $start) {
    $expected_progress = min(100, ($elapsed_days / $total_days) * 100);
    // Se o progresso real estiver 10% abaixo do esperado
    if ($project['completion_percentage'] < ($expected_progress - 10)) {
        $alerts[] = ['type' => 'warning', 'message' => 'Risco de Atraso (Cronograma defasado)', 'icon' => 'clock'];
    }
}

// 3. Margem Baixa
// Considerando Margem Prevista (Campo) vs 10% do Orçamento?
// O requisito diz: "Se margem < 10% -> alerta amarelo". 
// Vamos assumir que se a margem de lucro prevista for menor que 10% do orçamento.
if ($project['budget'] > 0 && ($project['expected_profit_margin'] / $project['budget']) < 0.10) {
    $alerts[] = ['type' => 'warning', 'message' => 'Margem de Lucro Baixa (< 10%)', 'icon' => 'chart-line'];
}

include 'includes/header.php';
?>

<?php include 'includes/sidebar.php'; ?>

<div id="content">
    <?php include 'includes/navbar.php'; ?>

    <!-- Header & Actions -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2><?php echo htmlspecialchars($project['name']); ?></h2>
            <small class="text-muted">Código: <?php echo htmlspecialchars($project['project_code'] ?? 'N/A'); ?></small>
        </div>
        <div>
            <a href="project_export.php?id=<?php echo $id; ?>" target="_blank" class="btn btn-outline-danger me-2">
                <i class="fas fa-file-pdf"></i> Relatório Executivo
            </a>
            <a href="projects.php?action=edit&id=<?php echo $id; ?>" class="btn btn-warning me-2">
                <i class="fas fa-edit"></i> Editar
            </a>
            <a href="projects.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Voltar
            </a>
        </div>
    </div>

    <?php if (isset($_GET['msg']) && $_GET['msg'] == 'transaction_added'): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            Transação adicionada com sucesso!
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Alerts Section -->
    <?php if (!empty($alerts)): ?>
        <div class="mb-4">
            <?php foreach ($alerts as $alert): ?>
                <div class="alert alert-<?php echo $alert['type']; ?> d-flex align-items-center" role="alert">
                    <i class="fas fa-<?php echo $alert['icon']; ?> me-2"></i>
                    <div><?php echo $alert['message']; ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- DRE da Obra (v3.0 ERP) -->
    <div class="card mb-4 border-dark">
        <div class="card-header bg-dark text-white">
            <h5 class="mb-0"><i class="fas fa-file-invoice-dollar"></i> DRE - Demonstrativo de Resultado da Obra</h5>
        </div>
        <div class="card-body">
            <div class="row text-center">
                <div class="col-md-2">
                    <small class="text-muted d-block">Receita Bruta</small>
                    <h5 class="text-success"><?php echo formatCurrency($dre['gross_revenue']); ?></h5>
                </div>
                <div class="col-md-1 d-flex align-items-center justify-content-center text-muted">
                    <i class="fas fa-minus"></i>
                </div>
                <div class="col-md-2">
                    <small class="text-muted d-block">Custos Diretos</small>
                    <h5 class="text-danger"><?php echo formatCurrency($dre['direct_costs']); ?></h5>
                </div>
                <div class="col-md-1 d-flex align-items-center justify-content-center text-muted">
                    <i class="fas fa-minus"></i>
                </div>
                <div class="col-md-2">
                    <small class="text-muted d-block">Custos Indiretos</small>
                    <h5 class="text-danger"><?php echo formatCurrency($dre['indirect_costs']); ?></h5>
                </div>
                <div class="col-md-1 d-flex align-items-center justify-content-center text-muted">
                    <i class="fas fa-equals"></i>
                </div>
                <div class="col-md-3">
                    <small class="text-muted d-block">Lucro Operacional</small>
                    <h4 class="<?php echo $dre['gross_profit'] >= 0 ? 'text-success' : 'text-danger'; ?>">
                        <?php echo formatCurrency($dre['gross_profit']); ?>
                    </h4>
                    <span class="badge <?php echo $dre['margin_percent'] < 10 ? 'bg-warning text-dark' : 'bg-success'; ?>">
                        Margem: <?php echo formatPercent($dre['margin_percent']); ?>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <!-- Controle Orçamentário (v5.1 ERP) -->
    <div class="card mb-4 border-primary">
        <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="fas fa-chart-pie"></i> Controle Orçamentário (Previsto x Realizado)</h5>
            <button class="btn btn-sm btn-light text-primary" data-bs-toggle="modal" data-bs-target="#budgetModal">
                <i class="fas fa-plus"></i> Definir Orçamento
            </button>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Categoria</th>
                            <th class="text-end">Previsto</th>
                            <th class="text-end">Realizado (Custo Direto)</th>
                            <th class="text-end">Diferença</th>
                            <th class="text-center" style="width: 20%;">% Execução</th>
                            <th class="text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $total_previsto = 0;
                        $total_realizado = 0;
                        
                        foreach ($budgets as $b): 
                            $cat = $b['categoria'];
                            $previsto = $b['valor_previsto'];
                            $realizado = $realized_by_cat[$cat] ?? 0;
                            $diff = $previsto - $realizado;
                            $percent = $previsto > 0 ? ($realizado / $previsto) * 100 : 0;
                            
                            $total_previsto += $previsto;
                            $total_realizado += $realizado;
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars($cat); ?></td>
                            <td class="text-end"><?php echo formatCurrency($previsto); ?></td>
                            <td class="text-end"><?php echo formatCurrency($realizado); ?></td>
                            <td class="text-end <?php echo $diff < 0 ? 'text-danger' : 'text-success'; ?>">
                                <?php echo formatCurrency($diff); ?>
                            </td>
                            <td class="text-center">
                                <div class="progress" style="height: 20px;">
                                    <div class="progress-bar <?php echo $percent > 100 ? 'bg-danger' : 'bg-success'; ?>" 
                                         role="progressbar" 
                                         style="width: <?php echo min(100, $percent); ?>%;">
                                        <?php echo number_format($percent, 1); ?>%
                                    </div>
                                </div>
                            </td>
                            <td class="text-center">
                                <?php if ($realizado > $previsto): ?>
                                    <span class="badge bg-danger">Estourado</span>
                                <?php else: ?>
                                    <span class="badge bg-success">No Prazo</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        
                        <?php if (empty($budgets)): ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted">Nenhum orçamento definido. Clique em "Definir Orçamento" para começar.</td>
                        </tr>
                        <?php else: ?>
                        <tr class="table-dark">
                            <td><strong>TOTAL</strong></td>
                            <td class="text-end"><strong><?php echo formatCurrency($total_previsto); ?></strong></td>
                            <td class="text-end"><strong><?php echo formatCurrency($total_realizado); ?></strong></td>
                            <td class="text-end"><strong><?php echo formatCurrency($total_previsto - $total_realizado); ?></strong></td>
                            <td class="text-center">
                                <strong><?php echo $total_previsto > 0 ? number_format(($total_realizado/$total_previsto)*100, 1) : 0; ?>%</strong>
                            </td>
                            <td></td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Financial KPIs -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card text-white bg-primary h-100">
                <div class="card-body">
                    <h6 class="card-title">Orçado</h6>
                    <h3><?php echo formatCurrency($project['budget']); ?></h3>
                    <small>Orçamento Total</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-white bg-danger h-100">
                <div class="card-body">
                    <h6 class="card-title">Realizado</h6>
                    <h3><?php echo formatCurrency($total_expenses); ?></h3>
                    <small><?php echo number_format($budget_execution_percent, 1); ?>% do Orçamento</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-white bg-<?php echo $budget_balance >= 0 ? 'success' : 'danger'; ?> h-100">
                <div class="card-body">
                    <h6 class="card-title">Saldo do Orçamento</h6>
                    <h3><?php echo formatCurrency($budget_balance); ?></h3>
                    <small>Disponível para gastar</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card text-white bg-info h-100">
                <div class="card-body">
                    <h6 class="card-title">Margem Prevista</h6>
                    <h3><?php echo formatCurrency($project['expected_profit_margin']); ?></h3>
                    <small>Lucro Estimado</small>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <!-- Left Column: Details & Status -->
        <div class="col-md-4">
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0">Detalhes do Projeto</h5>
                </div>
                <div class="card-body">
                    <p><strong>Status:</strong> <?php echo getStatusBadge($project['status']); ?></p>
                    <p><strong>Gerente:</strong> <?php echo htmlspecialchars($project['manager_name'] ?? 'Não definido'); ?></p>
                    <p><strong>Centro de Custo:</strong> <?php echo htmlspecialchars($project['cost_center'] ?? 'Não definido'); ?></p>
                    <hr>
                    <p><strong>Início:</strong> <?php echo formatDate($project['start_date']); ?></p>
                    <p><strong>Previsão Término:</strong> <?php echo formatDate($project['expected_end_date']); ?></p>
                    <p><strong>Término Real:</strong> <?php echo $project['end_date'] ? formatDate($project['end_date']) : '-'; ?></p>
                    <hr>
                    <p><strong>Progresso Físico:</strong></p>
                    <div class="progress" style="height: 25px;">
                        <div class="progress-bar bg-success" role="progressbar" style="width: <?php echo $project['completion_percentage']; ?>%;" aria-valuenow="<?php echo $project['completion_percentage']; ?>" aria-valuemin="0" aria-valuemax="100">
                            <?php echo $project['completion_percentage']; ?>%
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0">Descrição</h5>
                </div>
                <div class="card-body">
                    <p class="text-muted"><?php echo nl2br(htmlspecialchars($project['description'])); ?></p>
                </div>
            </div>

            <!-- Chart -->
            <div class="card mb-4">
                <div class="card-header">
                    <h5 class="mb-0">Execução Orçamentária</h5>
                </div>
                <div class="card-body">
                    <canvas id="budgetChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Right Column: Transactions & Logs -->
        <div class="col-md-8">
            <!-- Transactions -->
            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">Transações Financeiras</h5>
                    <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#transactionModal">
                        <i class="fas fa-plus"></i> Nova Transação
                    </button>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover">
                            <thead>
                                <tr>
                                    <th>Data</th>
                                    <th>Tipo</th>
                                    <th>Classificação</th>
                                    <th>Categoria</th>
                                    <th>Descrição</th>
                                    <th>Valor</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($transactions) > 0): ?>
                                    <?php foreach ($transactions as $t): ?>
                                    <tr>
                                        <td><?php echo formatDate($t['transaction_date']); ?></td>
                                        <td>
                                            <?php if ($t['type'] == 'income'): ?>
                                                <span class="badge bg-success"><i class="fas fa-arrow-up"></i> Receita</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger"><i class="fas fa-arrow-down"></i> Despesa</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="badge bg-secondary"><?php echo htmlspecialchars($t['classificacao'] ?? '-'); ?></span></td>
                                        <td><?php echo htmlspecialchars($t['category'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($t['description']); ?></td>
                                        <td class="<?php echo $t['type'] == 'income' ? 'text-success' : 'text-danger'; ?>">
                                            <strong><?php echo formatCurrency($t['amount']); ?></strong>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-muted">Nenhuma transação registrada.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Logs -->
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Histórico de Atividades</h5>
                </div>
                <div class="card-body">
                    <ul class="list-group list-group-flush">
                        <?php if (count($logs) > 0): ?>
                            <?php foreach ($logs as $log): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <small class="text-muted"><?php echo date('d/m/Y H:i', strtotime($log['created_at'])); ?></small><br>
                                    <strong><?php echo htmlspecialchars($log['username'] ?? 'Sistema'); ?>:</strong> 
                                    <?php echo htmlspecialchars($log['action']); ?>
                                </div>
                            </li>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <li class="list-group-item text-muted">Nenhuma atividade registrada.</li>
                        <?php endif; ?>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Nova Transação -->
<div class="modal fade" id="transactionModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Nova Transação Financeira</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="add_transaction" value="1">
                    
                    <div class="mb-3">
                        <label>Tipo de Movimentação</label>
                        <select name="type" id="transactionType" class="form-select" required onchange="updateClassificacao()">
                            <option value="expense">Despesa (Saída)</option>
                            <option value="income">Receita (Entrada)</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label>Classificação DRE (ERP)</label>
                        <select name="classificacao" id="classificacaoSelect" class="form-select" required>
                            <option value="CUSTO_DIRETO">Custo Direto (Obra)</option>
                            <option value="CUSTO_INDIRETO">Custo Indireto (Adm)</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label>Categoria</label>
                        <input type="text" name="category" class="form-control" placeholder="Ex: Material, Mão de Obra, Serviços..." list="categories">
                        <datalist id="categories">
                            <?php foreach ($budgets as $b): ?>
                                <option value="<?php echo htmlspecialchars($b['categoria']); ?>">
                            <?php endforeach; ?>
                            <option value="Material">
                            <option value="Mão de Obra">
                            <option value="Serviços">
                            <option value="Administrativo">
                            <option value="Impostos">
                        </datalist>
                    </div>

                    <div class="mb-3">
                        <label>Descrição</label>
                        <input type="text" name="description" class="form-control" required placeholder="Detalhes da transação">
                    </div>

                    <div class="mb-3">
                        <label>Valor (R$)</label>
                        <input type="text" name="amount" class="form-control money" required placeholder="0,00">
                    </div>

                    <div class="mb-3">
                        <label>Data da Transação</label>
                        <input type="date" name="transaction_date" class="form-control" required value="<?php echo date('Y-m-d'); ?>">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Salvar Transação</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Budget Modal (v5.1) -->
<div class="modal fade" id="budgetModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="add_budget" value="1">
                <div class="modal-header">
                    <h5 class="modal-title">Definir Orçamento</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label>Categoria</label>
                        <input type="text" name="categoria" class="form-control" required placeholder="Ex: Material, Mão de Obra..." list="budget_categories_list">
                        <datalist id="budget_categories_list">
                             <option value="Material">
                             <option value="Mão de Obra">
                             <option value="Serviços">
                             <option value="Equipamentos">
                             <option value="Administrativo">
                        </datalist>
                    </div>
                    <div class="mb-3">
                        <label>Valor Previsto (R$)</label>
                        <input type="text" name="valor_previsto" class="form-control money" required placeholder="0,00">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Salvar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>

<script src="assets/js/projects.js"></script>
<script>
    // Chart
    var ctx = document.getElementById('budgetChart').getContext('2d');
    var budgetChart = new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: ['Realizado (Gasto)', 'Saldo Orçamento'],
            datasets: [{
                data: [<?php echo $total_expenses; ?>, <?php echo max(0, $project['budget'] - $total_expenses); ?>],
                backgroundColor: ['#dc3545', '#198754']
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: {
                    position: 'bottom'
                }
            }
        }
    });

    function updateClassificacao() {
        const type = document.getElementById('transactionType').value;
        const select = document.getElementById('classificacaoSelect');
        select.innerHTML = '';
        
        if (type === 'income') {
            const opt = document.createElement('option');
            opt.value = 'RECEITA';
            opt.text = 'Receita Operacional';
            select.appendChild(opt);
        } else {
            const opt1 = document.createElement('option');
            opt1.value = 'CUSTO_DIRETO';
            opt1.text = 'Custo Direto (Obra)';
            select.appendChild(opt1);
            
            const opt2 = document.createElement('option');
            opt2.value = 'CUSTO_INDIRETO';
            opt2.text = 'Custo Indireto (Adm)';
            select.appendChild(opt2);
        }
    }
</script>
