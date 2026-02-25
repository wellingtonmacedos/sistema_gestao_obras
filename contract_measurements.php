<?php
require_once 'config/config.php';
require_once 'includes/functions.php';
checkLogin();

$contract_id = $_GET['contract_id'] ?? 0;

if (!$contract_id) {
    header('Location: contracts.php');
    exit;
}

// Buscar dados do contrato
$stmt = $pdo->prepare("SELECT * FROM contracts WHERE id = ?");
$stmt->execute([$contract_id]);
$contract = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$contract) {
    die("Contrato não encontrado.");
}

// Buscar etapas para o select
$stmt = $pdo->prepare("SELECT * FROM contract_stages WHERE contract_id = ? ORDER BY id ASC");
$stmt->execute([$contract_id]);
$stages = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Buscar medições existentes
$stmt = $pdo->prepare("SELECT m.*, s.descricao as stage_name, s.valor_previsto 
                       FROM contract_measurements m 
                       LEFT JOIN contract_stages s ON m.stage_id = s.id 
                       WHERE m.contract_id = ? 
                       ORDER BY m.data_medicao DESC");
$stmt->execute([$contract_id]);
$measurements = $stmt->fetchAll(PDO::FETCH_ASSOC);

$msg = '';
$msg_type = '';

// Processar Nova Medição
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_measurement'])) {
    verify_csrf();
    
    $stage_id = $_POST['stage_id'];
    $percentual_executado = (float) str_replace(',', '.', $_POST['percentual_executado']);
    $data_medicao = $_POST['data_medicao'];
    $descricao = cleanString($_POST['descricao']);
    
    // Buscar valor previsto da etapa
    $stmt = $pdo->prepare("SELECT valor_previsto FROM contract_stages WHERE id = ?");
    $stmt->execute([$stage_id]);
    $stage_val = $stmt->fetchColumn();
    
    if ($stage_val) {
        $valor_medido = ($stage_val * $percentual_executado) / 100;
        
        try {
            $stmt = $pdo->prepare("INSERT INTO contract_measurements (contract_id, stage_id, descricao, percentual_executado, valor_medido, data_medicao, status) VALUES (?, ?, ?, ?, ?, ?, 'PENDENTE')");
            $stmt->execute([$contract_id, $stage_id, $descricao, $percentual_executado, $valor_medido, $data_medicao]);
            
            header("Location: contract_measurements.php?contract_id=$contract_id&msg=added");
            exit;
        } catch (PDOException $e) {
            $msg = "Erro ao registrar medição: " . $e->getMessage();
            $msg_type = "danger";
        }
    } else {
        $msg = "Etapa inválida.";
        $msg_type = "danger";
    }
}

// Processar Aprovação (Integração Financeira)
if (isset($_POST['approve_measurement'])) {
    verify_csrf();
    
    $measurement_id = $_POST['measurement_id'];
    
    // Buscar dados da medição para integração
    $stmt = $pdo->prepare("SELECT m.*, c.project_id, s.descricao as stage_name 
                           FROM contract_measurements m 
                           JOIN contracts c ON m.contract_id = c.id 
                           LEFT JOIN contract_stages s ON m.stage_id = s.id 
                           WHERE m.id = ? AND m.status = 'PENDENTE'");
    $stmt->execute([$measurement_id]);
    $measurement = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($measurement) {
        try {
            $pdo->beginTransaction();
            
            // 1. Atualizar Status
            $stmt = $pdo->prepare("UPDATE contract_measurements SET status = 'APROVADA' WHERE id = ?");
            $stmt->execute([$measurement_id]);
            
            // 2. Inserir em project_transactions (RECEITA)
            $trans_desc = "Medição contrato #{$contract_id} - " . ($measurement['stage_name'] ?? 'Geral');
            $stmt = $pdo->prepare("INSERT INTO project_transactions (project_id, description, amount, type, category, classificacao, transaction_date) VALUES (?, ?, ?, 'income', 'Medição', 'RECEITA', NOW())");
            $stmt->execute([$measurement['project_id'], $trans_desc, $measurement['valor_medido']]);
            
            // 3. Inserir em cashflow_forecast (REALIZADO)
            $stmt = $pdo->prepare("INSERT INTO cashflow_forecast (project_id, description, amount, due_date, type, status) VALUES (?, ?, ?, NOW(), 'income', 'paid')");
            $stmt->execute([$measurement['project_id'], $trans_desc, $measurement['valor_medido']]);
            
            $pdo->commit();
            
            header("Location: contract_measurements.php?contract_id=$contract_id&msg=approved");
            exit;
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $msg = "Erro na aprovação: " . $e->getMessage();
            $msg_type = "danger";
        }
    }
}

if (isset($_GET['msg'])) {
    if ($_GET['msg'] == 'added') {
        $msg = "Medição registrada com sucesso!";
        $msg_type = "success";
    } elseif ($_GET['msg'] == 'approved') {
        $msg = "Medição aprovada e integrada ao financeiro!";
        $msg_type = "success";
    }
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
            <h2>Medições - Contrato #<?php echo $contract['id']; ?></h2>
            <a href="contract_view.php?id=<?php echo $contract['id']; ?>" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Voltar ao Dashboard</a>
        </div>

        <?php if ($msg): ?>
            <div class="alert alert-<?php echo $msg_type; ?>"><?php echo $msg; ?></div>
        <?php endif; ?>

        <div class="row">
            <!-- Formulário de Nova Medição -->
            <div class="col-md-4">
                <div class="card mb-4">
                    <div class="card-header bg-success text-white">Nova Medição</div>
                    <div class="card-body">
                        <form method="POST">
                            <?php echo csrf_field(); ?>
                            <div class="mb-3">
                                <label class="form-label">Etapa Referência</label>
                                <select name="stage_id" class="form-select" required>
                                    <option value="">Selecione...</option>
                                    <?php foreach ($stages as $s): ?>
                                        <option value="<?php echo $s['id']; ?>">
                                            <?php echo htmlspecialchars($s['descricao']); ?> (<?php echo formatCurrency($s['valor_previsto']); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Percentual Executado (%)</label>
                                <input type="number" name="percentual_executado" class="form-control" step="0.01" min="0.01" max="100" required>
                                <small class="text-muted">Percentual desta medição sobre a etapa.</small>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Data da Medição</label>
                                <input type="date" name="data_medicao" class="form-control" required value="<?php echo date('Y-m-d'); ?>">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Observações</label>
                                <textarea name="descricao" class="form-control" rows="2"></textarea>
                            </div>
                            <div class="d-grid">
                                <button type="submit" name="add_measurement" class="btn btn-success">
                                    <i class="fas fa-save"></i> Registrar Medição
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Lista de Medições -->
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">Histórico de Medições</div>
                    <div class="card-body p-0">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Data</th>
                                    <th>Etapa</th>
                                    <th>% Exec.</th>
                                    <th>Valor Medido</th>
                                    <th>Status</th>
                                    <th>Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($measurements)): ?>
                                    <tr><td colspan="6" class="text-center py-3">Nenhuma medição registrada.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($measurements as $m): ?>
                                        <tr>
                                            <td><?php echo date('d/m/Y', strtotime($m['data_medicao'])); ?></td>
                                            <td><?php echo htmlspecialchars($m['stage_name'] ?? '-'); ?></td>
                                            <td><?php echo number_format($m['percentual_executado'], 2, ',', '.'); ?>%</td>
                                            <td><?php echo formatCurrency($m['valor_medido']); ?></td>
                                            <td>
                                                <?php echo getStatusBadge($m['status']); ?>
                                            </td>
                                            <td>
                                                <?php if ($m['status'] == 'PENDENTE'): ?>
                                                    <form method="POST" style="display:inline;">
                                                        <?php echo csrf_field(); ?>
                                                        <input type="hidden" name="measurement_id" value="<?php echo $m['id']; ?>">
                                                        <button type="submit" name="approve_measurement" class="btn btn-sm btn-primary" title="Aprovar e Integrar Financeiro">
                                                            <i class="fas fa-check"></i> Aprovar
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="text-muted"><i class="fas fa-lock"></i> Integrado</span>
                                                <?php endif; ?>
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
