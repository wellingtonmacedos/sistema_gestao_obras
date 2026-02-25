<?php
require_once 'config/config.php';
require_once 'includes/functions.php';
checkLogin();

$id = $_GET['id'] ?? 0;

// Buscar Fornecedor
$stmt = $pdo->prepare("SELECT * FROM suppliers WHERE id = ?");
$stmt->execute([$id]);
$supplier = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$supplier) {
    header("Location: suppliers.php");
    exit;
}

// Buscar Categorias
$stmt_cats = $pdo->prepare("SELECT c.nome FROM supplier_categories c JOIN supplier_category_link l ON l.category_id = c.id WHERE l.supplier_id = ?");
$stmt_cats->execute([$id]);
$categories = $stmt_cats->fetchAll(PDO::FETCH_COLUMN);

// KPIs
// Total Contratado
$stmt = $pdo->prepare("SELECT COALESCE(SUM(valor_total),0) FROM purchase_orders WHERE supplier_id = ? AND status != 'CANCELADA'");
$stmt->execute([$id]);
$total_contratado = $stmt->fetchColumn();

// Total Pago
$stmt = $pdo->prepare("SELECT COALESCE(SUM(pr.valor_recebido),0) 
                       FROM purchase_receipts pr 
                       JOIN purchase_orders po ON pr.order_id = po.id 
                       WHERE po.supplier_id = ? AND pr.status = 'FINALIZADO'");
$stmt->execute([$id]);
$total_pago = $stmt->fetchColumn();

// Total em Aberto (Risco)
$stmt = $pdo->prepare("SELECT COALESCE(SUM(valor_total),0) FROM purchase_orders WHERE supplier_id = ? AND status IN ('ABERTA', 'PARCIAL')");
$stmt->execute([$id]);
$total_aberto = $stmt->fetchColumn();

// Avaliação Média
$stmt = $pdo->prepare("SELECT COALESCE(AVG(nota),0) FROM supplier_evaluations WHERE supplier_id = ?");
$stmt->execute([$id]);
$media_nota = $stmt->fetchColumn();

// Histórico de OCs
$stmt = $pdo->prepare("SELECT po.*, p.name as project_name 
                       FROM purchase_orders po 
                       JOIN projects p ON po.project_id = p.id 
                       WHERE po.supplier_id = ? 
                       ORDER BY po.created_at DESC LIMIT 20");
$stmt->execute([$id]);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Avaliações
$stmt = $pdo->prepare("SELECT * FROM supplier_evaluations WHERE supplier_id = ? ORDER BY created_at DESC LIMIT 5");
$stmt->execute([$id]);
$evaluations = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Helper Nota
function getStars($score) {
    $stars = '';
    for ($i = 1; $i <= 5; $i++) {
        $color = ($i <= round($score)) ? 'text-warning' : 'text-muted';
        $icon = ($i <= round($score)) ? 'fas fa-star' : 'far fa-star';
        $stars .= "<i class='$icon $color'></i>";
    }
    return $stars;
}

// Cor do Status/Nota
$notaColor = 'secondary';
if ($media_nota >= 4) $notaColor = 'success';
elseif ($media_nota >= 3) $notaColor = 'warning';
elseif ($media_nota > 0) $notaColor = 'danger';

include 'includes/header.php';
?>

<!-- Sidebar -->
<?php include 'includes/sidebar.php'; ?>

<!-- Page Content -->
<div id="content">
    <?php include 'includes/navbar.php'; ?>

    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Dashboard do Fornecedor</h2>
            <div>
                <a href="supplier_edit.php?id=<?php echo $id; ?>" class="btn btn-warning"><i class="fas fa-edit"></i> Editar</a>
                <a href="suppliers.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Voltar</a>
            </div>
        </div>

        <!-- Alertas de Risco -->
        <?php if ($supplier['status'] == 'BLOQUEADO'): ?>
            <div class="alert alert-danger">
                <i class="fas fa-ban"></i> <strong>FORNECEDOR BLOQUEADO:</strong> Não é permitido gerar novas Ordens de Compra.
            </div>
        <?php endif; ?>

        <?php if ($supplier['limite_credito'] > 0 && $total_aberto > $supplier['limite_credito']): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <strong>LIMITE DE CRÉDITO EXCEDIDO:</strong> Total em aberto (<?php echo formatCurrency($total_aberto); ?>) supera o limite (<?php echo formatCurrency($supplier['limite_credito']); ?>).
            </div>
        <?php endif; ?>

        <!-- KPIs -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card text-white bg-primary mb-3">
                    <div class="card-header">Total Contratado</div>
                    <div class="card-body">
                        <h4 class="card-title"><?php echo formatCurrency($total_contratado); ?></h4>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card text-white bg-success mb-3">
                    <div class="card-header">Total Pago</div>
                    <div class="card-body">
                        <h4 class="card-title"><?php echo formatCurrency($total_pago); ?></h4>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card text-dark bg-light mb-3 border-<?php echo ($supplier['limite_credito'] > 0 && $total_aberto > $supplier['limite_credito']) ? 'danger' : 'secondary'; ?>">
                    <div class="card-header">Em Aberto (Risco)</div>
                    <div class="card-body">
                        <h4 class="card-title <?php echo ($supplier['limite_credito'] > 0 && $total_aberto > $supplier['limite_credito']) ? 'text-danger' : ''; ?>">
                            <?php echo formatCurrency($total_aberto); ?>
                        </h4>
                        <small>Limite: <?php echo formatCurrency($supplier['limite_credito']); ?></small>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card text-white bg-<?php echo $notaColor; ?> mb-3">
                    <div class="card-header">Nota Média</div>
                    <div class="card-body">
                        <h4 class="card-title"><?php echo number_format($media_nota, 1); ?> / 5.0</h4>
                        <div><?php echo getStars($media_nota); ?></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-4">
                <div class="card mb-4">
                    <div class="card-header bg-dark text-white">Dados Cadastrais</div>
                    <div class="card-body">
                        <h5><?php echo htmlspecialchars($supplier['razao_social']); ?></h5>
                        <p class="text-muted"><?php echo htmlspecialchars($supplier['nome_fantasia']); ?></p>
                        <hr>
                        <p><strong>CNPJ/CPF:</strong> <?php echo htmlspecialchars($supplier['cnpj_cpf']); ?></p>
                        <p><strong>Tipo:</strong> <?php echo $supplier['tipo']; ?></p>
                        <p><strong>Status:</strong> <span class="badge bg-<?php echo $supplier['status'] == 'ATIVO' ? 'success' : 'danger'; ?>"><?php echo $supplier['status']; ?></span></p>
                        <p><strong>Cidade/UF:</strong> <?php echo htmlspecialchars($supplier['cidade'] . '/' . $supplier['estado']); ?></p>
                        <p><strong>Email:</strong> <?php echo htmlspecialchars($supplier['email']); ?></p>
                        <p><strong>Telefone:</strong> <?php echo htmlspecialchars($supplier['telefone']); ?></p>
                        <hr>
                        <p><strong>Categorias:</strong></p>
                        <?php foreach ($categories as $cat): ?>
                            <span class="badge bg-info text-dark"><?php echo htmlspecialchars($cat); ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header">Últimas Avaliações</div>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($evaluations as $ev): ?>
                            <li class="list-group-item">
                                <div class="d-flex justify-content-between">
                                    <strong>Nota: <?php echo $ev['nota']; ?></strong>
                                    <small class="text-muted"><?php echo date('d/m/Y', strtotime($ev['created_at'])); ?></small>
                                </div>
                                <div class="small">
                                    Prazo: <?php echo $ev['prazo']; ?> | Qualidade: <?php echo $ev['qualidade']; ?>
                                </div>
                                <?php if ($ev['observacao']): ?>
                                    <p class="mb-0 small text-muted mt-1">"<?php echo htmlspecialchars($ev['observacao']); ?>"</p>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                        <?php if (empty($evaluations)): ?>
                            <li class="list-group-item text-muted">Nenhuma avaliação registrada.</li>
                        <?php endif; ?>
                    </ul>
                </div>
            </div>

            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">Histórico de Ordens de Compra</div>
                    <div class="card-body table-responsive">
                        <table class="table table-hover table-sm">
                            <thead>
                                <tr>
                                    <th>#ID</th>
                                    <th>Data</th>
                                    <th>Obra</th>
                                    <th>Valor Total</th>
                                    <th>Status</th>
                                    <th>Ação</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($orders as $o): ?>
                                    <tr>
                                        <td><?php echo $o['id']; ?></td>
                                        <td><?php echo date('d/m/Y', strtotime($o['data_emissao'])); ?></td>
                                        <td><?php echo htmlspecialchars($o['project_name']); ?></td>
                                        <td><?php echo formatCurrency($o['valor_total']); ?></td>
                                        <td>
                                            <?php 
                                                $statusClass = 'secondary';
                                                if ($o['status'] == 'ABERTA') $statusClass = 'primary';
                                                if ($o['status'] == 'PARCIAL') $statusClass = 'warning';
                                                if ($o['status'] == 'CONCLUIDA') $statusClass = 'success';
                                                if ($o['status'] == 'CANCELADA') $statusClass = 'danger';
                                            ?>
                                            <span class="badge bg-<?php echo $statusClass; ?>"><?php echo $o['status']; ?></span>
                                        </td>
                                        <td>
                                            <a href="purchase_receipts.php?order_id=<?php echo $o['id']; ?>" class="btn btn-sm btn-info text-white">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
