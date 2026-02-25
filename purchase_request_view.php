<?php
require_once 'config/config.php';
require_once 'includes/functions.php';
checkLogin();

$id = $_GET['id'] ?? 0;
$msg = '';

// Buscar Solicitação
$stmt = $pdo->prepare("SELECT r.*, p.name as project_name 
                       FROM purchase_requests r 
                       JOIN projects p ON r.project_id = p.id 
                       WHERE r.id = ?");
$stmt->execute([$id]);
$request = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$request) {
    header('Location: purchase_requests.php');
    exit;
}

// Buscar Itens
$stmt_items = $pdo->prepare("SELECT * FROM purchase_request_items WHERE request_id = ?");
$stmt_items->execute([$id]);
$items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);

// Buscar Fornecedores Ativos para Seleção
$suppliers = $pdo->query("SELECT id, razao_social, cnpj_cpf FROM suppliers WHERE status = 'ATIVO' ORDER BY razao_social")->fetchAll(PDO::FETCH_ASSOC);

// Ações
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    verify_csrf();

    if (isset($_POST['approve'])) {
        $stmt = $pdo->prepare("UPDATE purchase_requests SET status = 'APROVADA' WHERE id = ?");
        $stmt->execute([$id]);
        $msg = "Solicitação aprovada com sucesso!";
        $request['status'] = 'APROVADA';
    } elseif (isset($_POST['reject'])) {
        $stmt = $pdo->prepare("UPDATE purchase_requests SET status = 'REJEITADA' WHERE id = ?");
        $stmt->execute([$id]);
        $msg = "Solicitação rejeitada.";
        $request['status'] = 'REJEITADA';
    } elseif (isset($_POST['generate_oc'])) {
        if ($request['status'] == 'APROVADA') {
            try {
                $supplier_id = $_POST['supplier_id'];
                
                // Verificar se fornecedor está bloqueado
                $stmt_check = $pdo->prepare("SELECT status FROM suppliers WHERE id = ?");
                $stmt_check->execute([$supplier_id]);
                $supplier_status = $stmt_check->fetchColumn();
                
                if ($supplier_status == 'BLOQUEADO') {
                     throw new Exception("Fornecedor BLOQUEADO! Não é permitido gerar ordens para este fornecedor.");
                }

                $pdo->beginTransaction();

                // Criar OC
                $stmt = $pdo->prepare("INSERT INTO purchase_orders (request_id, project_id, supplier_id, valor_total, data_emissao, status) VALUES (?, ?, ?, ?, CURDATE(), 'ABERTA')");
                $stmt->execute([$id, $request['project_id'], $supplier_id, $request['valor_estimado']]);
                $order_id = $pdo->lastInsertId();

                // Copiar Itens
                $stmt_item = $pdo->prepare("INSERT INTO purchase_order_items (order_id, descricao, quantidade, valor_unitario, total) VALUES (?, ?, ?, ?, ?)");
                foreach ($items as $item) {
                    $stmt_item->execute([$order_id, $item['descricao'], $item['quantidade'], $item['valor_unitario'], $item['total']]);
                }

                // Atualizar Status da Solicitação
                $pdo->prepare("UPDATE purchase_requests SET status = 'GERADA_OC' WHERE id = ?")->execute([$id]);

                $pdo->commit();
                header("Location: purchase_orders.php?msg=generated");
                exit;

            } catch (Exception $e) {
                $pdo->rollBack();
                $msg = "Erro ao gerar OC: " . $e->getMessage();
            }
        }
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
            <h2>Detalhes da Solicitação #<?php echo $request['id']; ?></h2>
            <a href="purchase_requests.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Voltar</a>
        </div>

        <?php if ($msg): ?>
            <div class="alert alert-info"><?php echo $msg; ?></div>
        <?php endif; ?>

        <div class="row">
            <div class="col-md-8">
                <div class="card mb-4">
                    <div class="card-header bg-dark text-white">Informações Gerais</div>
                    <div class="card-body">
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <strong>Obra:</strong> <?php echo htmlspecialchars($request['project_name']); ?>
                            </div>
                            <div class="col-md-6">
                                <strong>Solicitante:</strong> <?php echo htmlspecialchars($request['solicitante']); ?>
                            </div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <strong>Prioridade:</strong> <?php echo getPriorityBadge($request['prioridade']); ?>
                            </div>
                            <div class="col-md-6">
                                <strong>Status:</strong> <span class="badge bg-secondary"><?php echo $request['status']; ?></span>
                            </div>
                        </div>
                        <div class="mb-3">
                            <strong>Descrição:</strong>
                            <p class="text-muted"><?php echo nl2br(htmlspecialchars($request['descricao'])); ?></p>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header bg-light">Itens Solicitados</div>
                    <div class="card-body p-0">
                        <table class="table table-striped mb-0">
                            <thead>
                                <tr>
                                    <th>Descrição</th>
                                    <th>Qtd.</th>
                                    <th>Valor Unit.</th>
                                    <th>Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($items as $item): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($item['descricao']); ?></td>
                                        <td><?php echo number_format($item['quantidade'], 2, ',', '.'); ?></td>
                                        <td><?php echo formatCurrency($item['valor_unitario']); ?></td>
                                        <td><?php echo formatCurrency($item['total']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                                <tr class="fw-bold">
                                    <td colspan="3" class="text-end">TOTAL ESTIMADO</td>
                                    <td><?php echo formatCurrency($request['valor_estimado']); ?></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card mb-4">
                    <div class="card-header bg-primary text-white">Ações</div>
                    <div class="card-body d-grid gap-2">
                        <?php if ($request['status'] == 'PENDENTE'): ?>
                            <form method="POST">
                                <?php echo csrf_field(); ?>
                                <button type="submit" name="approve" class="btn btn-success w-100 mb-2">
                                    <i class="fas fa-check"></i> Aprovar Solicitação
                                </button>
                                <button type="submit" name="reject" class="btn btn-danger w-100">
                                    <i class="fas fa-times"></i> Rejeitar
                                </button>
                            </form>
                        <?php elseif ($request['status'] == 'APROVADA'): ?>
                            <div class="alert alert-success">Solicitação Aprovada!</div>
                            <form method="POST">
                                <?php echo csrf_field(); ?>
                                <div class="mb-3">
                                    <label class="form-label">Fornecedor Definido</label>
                                    <select name="supplier_id" class="form-select" required>
                                        <option value="">Selecione um Fornecedor...</option>
                                        <?php foreach ($suppliers as $s): ?>
                                            <option value="<?php echo $s['id']; ?>"><?php echo htmlspecialchars($s['razao_social']); ?> (<?php echo htmlspecialchars($s['cnpj_cpf']); ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <button type="submit" name="generate_oc" class="btn btn-primary w-100">
                                    <i class="fas fa-file-invoice"></i> Gerar Ordem de Compra
                                </button>
                            </form>
                        <?php elseif ($request['status'] == 'GERADA_OC'): ?>
                            <div class="alert alert-primary">Ordem de Compra já gerada.</div>
                            <a href="purchase_orders.php" class="btn btn-outline-primary w-100">Ver Ordens de Compra</a>
                        <?php else: ?>
                            <div class="alert alert-secondary">Nenhuma ação disponível.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
