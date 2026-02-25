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

// Buscar etapas existentes
$stmt = $pdo->prepare("SELECT * FROM contract_stages WHERE contract_id = ? ORDER BY id ASC");
$stmt->execute([$contract_id]);
$stages = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calcular total percentual já alocado
$total_percent = 0;
foreach ($stages as $s) {
    $total_percent += $s['percentual'];
}

$msg = '';
$msg_type = '';

// Processar formulário de adição
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_stage'])) {
    verify_csrf();
    
    $descricao = cleanString($_POST['descricao']);
    $percentual = (float) str_replace(',', '.', $_POST['percentual']);
    
    // Validação
    if (($total_percent + $percentual) > 100) {
        $msg = "Erro: O somatório das etapas não pode ultrapassar 100%. Disponível: " . (100 - $total_percent) . "%.";
        $msg_type = "danger";
    } else {
        $valor_previsto = ($contract['valor_total'] * $percentual) / 100;
        
        try {
            $stmt = $pdo->prepare("INSERT INTO contract_stages (contract_id, descricao, percentual, valor_previsto) VALUES (?, ?, ?, ?)");
            $stmt->execute([$contract_id, $descricao, $percentual, $valor_previsto]);
            
            // Recarregar página para atualizar lista
            header("Location: contract_stages.php?contract_id=$contract_id&msg=added");
            exit;
        } catch (PDOException $e) {
            $msg = "Erro ao adicionar etapa: " . $e->getMessage();
            $msg_type = "danger";
        }
    }
}

// Processar exclusão
if (isset($_GET['delete_id'])) {
    $delete_id = $_GET['delete_id'];
    // Verificar se tem medições vinculadas antes de excluir?
    // O banco tem ON DELETE SET NULL em contract_measurements.stage_id, mas cascade em contract_stages?
    // O SQL diz: FOREIGN KEY (stage_id) REFERENCES contract_stages(id) ON DELETE SET NULL
    // Então pode excluir tranquilo.
    
    $stmt = $pdo->prepare("DELETE FROM contract_stages WHERE id = ? AND contract_id = ?");
    $stmt->execute([$delete_id, $contract_id]);
    
    header("Location: contract_stages.php?contract_id=$contract_id&msg=deleted");
    exit;
}

if (isset($_GET['msg'])) {
    if ($_GET['msg'] == 'added') {
        $msg = "Etapa adicionada com sucesso!";
        $msg_type = "success";
    } elseif ($_GET['msg'] == 'deleted') {
        $msg = "Etapa removida com sucesso!";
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
            <h2>Gerenciar Etapas - Contrato #<?php echo $contract['id']; ?></h2>
            <a href="contract_view.php?id=<?php echo $contract['id']; ?>" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Voltar ao Dashboard</a>
        </div>

        <?php if ($msg): ?>
            <div class="alert alert-<?php echo $msg_type; ?>"><?php echo $msg; ?></div>
        <?php endif; ?>

        <div class="row">
            <!-- Formulário de Adição -->
            <div class="col-md-4">
                <div class="card mb-4">
                    <div class="card-header bg-primary text-white">Nova Etapa</div>
                    <div class="card-body">
                        <form method="POST">
                            <?php echo csrf_field(); ?>
                            <div class="mb-3">
                                <label class="form-label">Descrição da Etapa</label>
                                <input type="text" name="descricao" class="form-control" required placeholder="Ex: Fundação, Estrutura...">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Percentual (%)</label>
                                <div class="input-group">
                                    <input type="number" name="percentual" class="form-control" step="0.01" min="0.01" max="100" required>
                                    <span class="input-group-text">%</span>
                                </div>
                                <small class="text-muted">Disponível: <?php echo number_format(100 - $total_percent, 2, ',', '.'); ?>%</small>
                            </div>
                            <div class="d-grid">
                                <button type="submit" name="add_stage" class="btn btn-success" <?php echo ($total_percent >= 100) ? 'disabled' : ''; ?>>
                                    <i class="fas fa-plus"></i> Adicionar
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
                
                <div class="card bg-light">
                    <div class="card-body">
                        <h6>Resumo do Contrato</h6>
                        <p class="mb-1"><strong>Valor Total:</strong> <?php echo formatCurrency($contract['valor_total']); ?></p>
                        <p class="mb-1"><strong>Total Alocado:</strong> <?php echo number_format($total_percent, 2, ',', '.'); ?>%</p>
                    </div>
                </div>
            </div>

            <!-- Lista de Etapas -->
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">Etapas Definidas</div>
                    <div class="card-body p-0">
                        <table class="table table-striped mb-0">
                            <thead>
                                <tr>
                                    <th>Descrição</th>
                                    <th>Percentual</th>
                                    <th>Valor Previsto</th>
                                    <th>Ações</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($stages)): ?>
                                    <tr><td colspan="4" class="text-center py-3">Nenhuma etapa cadastrada.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($stages as $s): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($s['descricao']); ?></td>
                                            <td><?php echo number_format($s['percentual'], 2, ',', '.'); ?>%</td>
                                            <td><?php echo formatCurrency($s['valor_previsto']); ?></td>
                                            <td>
                                                <a href="contract_stages.php?contract_id=<?php echo $contract_id; ?>&delete_id=<?php echo $s['id']; ?>" 
                                                   class="btn btn-sm btn-danger"
                                                   onclick="return confirm('Tem certeza que deseja remover esta etapa?');">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                            <tfoot>
                                <tr class="fw-bold">
                                    <td>TOTAL</td>
                                    <td class="<?php echo $total_percent == 100 ? 'text-success' : 'text-warning'; ?>">
                                        <?php echo number_format($total_percent, 2, ',', '.'); ?>%
                                    </td>
                                    <td>
                                        <?php 
                                        $total_val = 0;
                                        foreach($stages as $s) $total_val += $s['valor_previsto'];
                                        echo formatCurrency($total_val); 
                                        ?>
                                    </td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
