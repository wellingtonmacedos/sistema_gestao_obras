<?php
require_once 'config/config.php';
require_once 'includes/functions.php';

checkLogin();

$days = $_GET['days'] ?? 30;
$project_id = $_GET['project_id'] ?? '';

// Filtros
$where = "status = 'pending'";
$params = [];

if ($project_id) {
    $where .= " AND project_id = ?";
    $params[] = $project_id;
}

// Data Limite
$date_limit = date('Y-m-d', strtotime("+$days days"));
$where .= " AND due_date BETWEEN CURDATE() AND ?";
$params[] = $date_limit;

// 1. KPIs (Resumo)
$kpis = calculateCashflow($days, $project_id ?: null);

// 2. Dados para o Gráfico (Agrupado por Dia)
$sql_chart = "SELECT due_date, 
              SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END) as income,
              SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END) as expense
              FROM cashflow_forecast
              WHERE $where
              GROUP BY due_date
              ORDER BY due_date ASC";

$stmt = $pdo->prepare($sql_chart);
$stmt->execute($params);
$chart_data = $stmt->fetchAll();

$dates = [];
$incomes = [];
$expenses = [];
$balances = [];
$accumulated_balance = 0;

foreach ($chart_data as $row) {
    $dates[] = date('d/m', strtotime($row['due_date']));
    $incomes[] = (float)$row['income'];
    $expenses[] = (float)$row['expense'];
    $accumulated_balance += ($row['income'] - $row['expense']);
    $balances[] = $accumulated_balance;
}

// Buscar Projetos para Filtro
$projects = $pdo->query("SELECT id, name FROM projects ORDER BY name")->fetchAll();

include 'includes/header.php';
?>

<?php include 'includes/sidebar.php'; ?>

<div id="content">
    <?php include 'includes/navbar.php'; ?>

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2>Fluxo de Caixa Consolidado</h2>
        
        <form class="d-flex gap-2" method="GET">
            <select name="project_id" class="form-select">
                <option value="">Todos os Projetos</option>
                <?php foreach ($projects as $p): ?>
                    <option value="<?php echo $p['id']; ?>" <?php echo $project_id == $p['id'] ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($p['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <select name="days" class="form-select">
                <option value="30" <?php echo $days == 30 ? 'selected' : ''; ?>>Próximos 30 dias</option>
                <option value="60" <?php echo $days == 60 ? 'selected' : ''; ?>>Próximos 60 dias</option>
                <option value="90" <?php echo $days == 90 ? 'selected' : ''; ?>>Próximos 90 dias</option>
            </select>
            
            <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> Filtrar</button>
        </form>
    </div>

    <!-- KPIs -->
    <div class="row mb-4">
        <div class="col-md-4">
            <div class="card text-white bg-success h-100">
                <div class="card-body">
                    <h6 class="card-title">Entradas Previstas</h6>
                    <h3><?php echo formatCurrency($kpis['expected_income']); ?></h3>
                    <small>Próximos <?php echo $days; ?> dias</small>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card text-white bg-danger h-100">
                <div class="card-body">
                    <h6 class="card-title">Saídas Previstas</h6>
                    <h3><?php echo formatCurrency($kpis['expected_expense']); ?></h3>
                    <small>Próximos <?php echo $days; ?> dias</small>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card text-white bg-<?php echo $kpis['projected_balance'] >= 0 ? 'primary' : 'warning'; ?> h-100">
                <div class="card-body">
                    <h6 class="card-title">Saldo Projetado</h6>
                    <h3><?php echo formatCurrency($kpis['projected_balance']); ?></h3>
                    <small>Resultado do Período</small>
                </div>
            </div>
        </div>
    </div>

    <!-- Gráfico -->
    <div class="card mb-4">
        <div class="card-header">
            <h5 class="mb-0">Evolução do Caixa (Previsão)</h5>
        </div>
        <div class="card-body">
            <canvas id="cashflowChart" height="100"></canvas>
        </div>
    </div>
    
    <!-- Lista Detalhada (Opcional, mas útil) -->
    <div class="card">
        <div class="card-header">
            <h5 class="mb-0">Detalhamento Diário</h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped table-sm">
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Entradas</th>
                            <th>Saídas</th>
                            <th>Saldo do Dia</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($chart_data as $row): ?>
                        <tr>
                            <td><?php echo formatDate($row['due_date']); ?></td>
                            <td class="text-success"><?php echo formatCurrency($row['income']); ?></td>
                            <td class="text-danger"><?php echo formatCurrency($row['expense']); ?></td>
                            <td><strong><?php echo formatCurrency($row['income'] - $row['expense']); ?></strong></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

<?php include 'includes/footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    var ctx = document.getElementById('cashflowChart').getContext('2d');
    var cashflowChart = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode($dates); ?>,
            datasets: [
                {
                    label: 'Entradas',
                    data: <?php echo json_encode($incomes); ?>,
                    backgroundColor: 'rgba(25, 135, 84, 0.7)',
                    borderColor: 'rgba(25, 135, 84, 1)',
                    borderWidth: 1,
                    order: 2
                },
                {
                    label: 'Saídas',
                    data: <?php echo json_encode($expenses); ?>,
                    backgroundColor: 'rgba(220, 53, 69, 0.7)',
                    borderColor: 'rgba(220, 53, 69, 1)',
                    borderWidth: 1,
                    order: 3
                },
                {
                    label: 'Saldo Acumulado',
                    data: <?php echo json_encode($balances); ?>,
                    type: 'line',
                    borderColor: '#0d6efd',
                    borderWidth: 2,
                    fill: false,
                    tension: 0.1,
                    order: 1
                }
            ]
        },
        options: {
            responsive: true,
            interaction: {
                mode: 'index',
                intersect: false,
            },
            plugins: {
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            let label = context.dataset.label || '';
                            if (label) {
                                label += ': ';
                            }
                            if (context.parsed.y !== null) {
                                label += new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(context.parsed.y);
                            }
                            return label;
                        }
                    }
                }
            }
        }
    });
</script>
