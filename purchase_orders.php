<?php
require_once 'config/config.php';
require_once 'includes/functions.php';
checkLogin();

// Filtros
$status_filter = $_GET['status'] ?? '';
$project_filter = $_GET['project_id'] ?? '';

// Montar query
$sql = "SELECT o.*, p.name as project_name, s.razao_social 
        FROM purchase_orders o 
        JOIN projects p ON o.project_id = p.id
        LEFT JOIN suppliers s ON o.supplier_id = s.id
        WHERE 1=1";

$params = [];

if ($status_filter) {
    $sql .= " AND o.status = ?";
    $params[] = $status_filter;
}

if ($project_filter) {
    $sql .= " AND o.project_id = ?";
    $params[] = $project_filter;
}

$sql .= " ORDER BY o.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Buscar projetos para filtro
$projects = $pdo->query("SELECT id, name FROM projects ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

include 'includes/header.php';
?>

<!-- Sidebar -->
<?php include 'includes/sidebar.php'; ?>

<!-- Page Content -->
<div id="content">
    <?php include 'includes/navbar.php'; ?>

    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Ordens de Compra (OC)</h2>
            <a href="purchase_requests.php" class="btn btn-secondary"><i class="fas fa-plus"></i> Nova via Solicitação</a>
        </div>

        <?php if (isset($_GET['msg']) && $_GET['msg'] == 'generated'): ?>
            <div class="alert alert-success">Ordem de Compra gerada com sucesso!</div>
        <?php endif; ?>

        <!-- Filtros -->
        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Filtrar por Obra</label>
                        <select name="project_id" class="form-select">
                            <option value="">Todas as Obras</option>
                            <?php foreach ($projects as $p): ?>
                                <option value="<?php echo $p['id']; ?>" <?php echo $project_filter == $p['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($p['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="">Todos</option>
                            <option value="ABERTA" <?php echo $status_filter == 'ABERTA' ? 'selected' : ''; ?>>Aberta</option>
                            <option value="PARCIAL" <?php echo $status_filter == 'PARCIAL' ? 'selected' : ''; ?>>Parcial</option>
                            <option value="CONCLUIDA" <?php echo $status_filter == 'CONCLUIDA' ? 'selected' : ''; ?>>Concluída</option>
                            <option value="CANCELADA" <?php echo $status_filter == 'CANCELADA' ? 'selected' : ''; ?>>Cancelada</option>
                        </select>
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <button type="submit" class="btn btn-secondary w-100">Filtrar</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Tabela -->
        <div class="card">
            <div class="card-body table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>#ID</th>
                            <th>Data Emissão</th>
                            <th>Obra</th>
                            <th>Fornecedor</th>
                            <th>Valor Total</th>
                            <th>Status</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $o): ?>
                            <tr>
                                <td><?php echo $o['id']; ?></td>
                                <td><?php echo date('d/m/Y', strtotime($o['data_emissao'])); ?></td>
                                <td><?php echo htmlspecialchars($o['project_name']); ?></td>
                                <td><?php echo htmlspecialchars($o['razao_social'] ?? $o['fornecedor']); ?></td>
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
                                    <a href="purchase_receipts.php?order_id=<?php echo $o['id']; ?>" class="btn btn-sm btn-info text-white" title="Recebimento">
                                        <i class="fas fa-truck-loading"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($orders)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">Nenhuma Ordem de Compra encontrada.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
