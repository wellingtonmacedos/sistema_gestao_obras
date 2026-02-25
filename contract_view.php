<?php
require_once 'config/config.php';
require_once 'includes/functions.php';
checkLogin();

$contract_id = $_GET['id'] ?? 0;

if (!$contract_id) {
    header('Location: contracts.php');
    exit;
}

// Buscar dados do contrato
$stmt = $pdo->prepare("SELECT c.*, p.name as project_name 
                       FROM contracts c 
                       JOIN projects p ON c.project_id = p.id 
                       WHERE c.id = ?");
$stmt->execute([$contract_id]);
$contract = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$contract) {
    die("Contrato não encontrado.");
}

// Buscar Etapas
$stmt = $pdo->prepare("SELECT * FROM contract_stages WHERE contract_id = ? ORDER BY id ASC");
$stmt->execute([$contract_id]);
$stages = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Buscar Medições
$stmt = $pdo->prepare("SELECT m.*, s.descricao as stage_name 
                       FROM contract_measurements m 
                       LEFT JOIN contract_stages s ON m.stage_id = s.id 
                       WHERE m.contract_id = ? 
                       ORDER BY m.data_medicao DESC");
$stmt->execute([$contract_id]);
$measurements = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Cálculos
$total_medido = 0;
foreach ($measurements as $m) {
    if ($m['status'] == 'APROVADA') {
        $total_medido += $m['valor_medido'];
    }
}

$saldo = $contract['valor_total'] - $total_medido;
$percentual_executado = ($contract['valor_total'] > 0) ? ($total_medido / $contract['valor_total']) * 100 : 0;

include 'includes/header.php';
?>

<!-- Sidebar -->
<?php include 'includes/sidebar.php'; ?>

<!-- Page Content -->
<div id="content">
    <?php include 'includes/navbar.php'; ?>

    <div class="container-fluid">
        <!-- Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2>Dashboard do Contrato #<?php echo $contract['id']; ?></h2>
                <h5 class="text-muted"><?php echo htmlspecialchars($contract['project_name']); ?> - <?php echo htmlspecialchars($contract['cliente_nome']); ?></h5>
            </div>
            <div>
                <a href="contract_stages.php?contract_id=<?php echo $contract['id']; ?>" class="btn btn-warning"><i class="fas fa-list-ol"></i> Gerenciar Etapas</a>
                <a href="contract_measurements.php?contract_id=<?php echo $contract['id']; ?>" class="btn btn-success"><i class="fas fa-ruler-combined"></i> Nova Medição</a>
                <a href="contracts.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Voltar</a>
            </div>
        </div>

        <!-- KPIs -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card text-white bg-primary mb-3">
                    <div class="card-header">Valor Total</div>
                    <div class="card-body">
                        <h4 class="card-title"><?php echo formatCurrency($contract['valor_total']); ?></h4>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card text-white bg-success mb-3">
                    <div class="card-header">Total Medido</div>
                    <div class="card-body">
                        <h4 class="card-title"><?php echo formatCurrency($total_medido); ?></h4>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card text-white bg-info mb-3">
                    <div class="card-header">Saldo a Medir</div>
                    <div class="card-body">
                        <h4 class="card-title"><?php echo formatCurrency($saldo); ?></h4>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card text-white bg-secondary mb-3">
                    <div class="card-header">Execução Física</div>
                    <div class="card-body">
                        <h4 class="card-title"><?php echo number_format($percentual_executado, 2, ',', '.'); ?>%</h4>
                        <?php if ($percentual_executado >= 100): ?>
                            <span class="badge bg-light text-dark">CONTRATO EXECUTADO</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Etapas -->
            <div class="col-md-6">
                <div class="card mb-4">
                    <div class="card-header bg-dark text-white">
                        <i class="fas fa-tasks"></i> Etapas do Contrato
                    </div>
                    <div class="card-body p-0">
                        <table class="table table-striped mb-0">
                            <thead>
                                <tr>
                                    <th>Descrição</th>
                                    <th>%</th>
                                    <th>Valor Previsto</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($stages)): ?>
                                    <tr><td colspan="3" class="text-center">Nenhuma etapa definida.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($stages as $s): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($s['descricao']); ?></td>
                                            <td><?php echo number_format($s['percentual'], 2, ',', '.'); ?>%</td>
                                            <td><?php echo formatCurrency($s['valor_previsto']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Últimas Medições -->
            <div class="col-md-6">
                <div class="card mb-4">
                    <div class="card-header bg-dark text-white">
                        <i class="fas fa-history"></i> Histórico de Medições
                    </div>
                    <div class="card-body p-0">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Data</th>
                                    <th>Etapa</th>
                                    <th>Valor</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($measurements)): ?>
                                    <tr><td colspan="4" class="text-center">Nenhuma medição registrada.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($measurements as $m): ?>
                                        <tr>
                                            <td><?php echo date('d/m/Y', strtotime($m['data_medicao'])); ?></td>
                                            <td><?php echo htmlspecialchars($m['stage_name'] ?? '-'); ?></td>
                                            <td><?php echo formatCurrency($m['valor_medido']); ?></td>
                                            <td>
                                                <?php echo getStatusBadge($m['status']); ?>
                                            </td>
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

<?php include 'includes/footer.php'; ?>
