<?php
require_once 'config/config.php';
require_once 'includes/functions.php';
checkLogin();

// Filtros
$status_filter = $_GET['status'] ?? '';
$project_filter = $_GET['project_id'] ?? '';

// Montar query
$sql = "SELECT r.*, p.name as project_name 
        FROM purchase_requests r 
        JOIN projects p ON r.project_id = p.id
        WHERE 1=1";

$params = [];

if ($status_filter) {
    $sql .= " AND r.status = ?";
    $params[] = $status_filter;
}

if ($project_filter) {
    $sql .= " AND r.project_id = ?";
    $params[] = $project_filter;
}

$sql .= " ORDER BY r.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Buscar projetos para filtro
$projects = $pdo->query("SELECT id, name FROM projects ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

// Helper para Prioridade
function getPriorityBadge($priority) {
    switch ($priority) {
        case 'BAIXA': return '<span class="badge bg-secondary">Baixa</span>';
        case 'MEDIA': return '<span class="badge bg-info text-dark">Média</span>';
        case 'ALTA': return '<span class="badge bg-warning text-dark">Alta</span>';
        case 'URGENTE': return '<span class="badge bg-danger">URGENTE</span>';
        default: return '<span class="badge bg-secondary">' . $priority . '</span>';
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
            <h2>Solicitações de Compra</h2>
            <a href="purchase_request_create.php" class="btn btn-primary"><i class="fas fa-plus"></i> Nova Solicitação</a>
        </div>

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
                            <option value="PENDENTE" <?php echo $status_filter == 'PENDENTE' ? 'selected' : ''; ?>>Pendente</option>
                            <option value="APROVADA" <?php echo $status_filter == 'APROVADA' ? 'selected' : ''; ?>>Aprovada</option>
                            <option value="REJEITADA" <?php echo $status_filter == 'REJEITADA' ? 'selected' : ''; ?>>Rejeitada</option>
                            <option value="GERADA_OC" <?php echo $status_filter == 'GERADA_OC' ? 'selected' : ''; ?>>OC Gerada</option>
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
                            <th>Data</th>
                            <th>Obra</th>
                            <th>Descrição</th>
                            <th>Solicitante</th>
                            <th>Prioridade</th>
                            <th>Valor Est.</th>
                            <th>Status</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($requests as $r): ?>
                            <tr>
                                <td><?php echo $r['id']; ?></td>
                                <td><?php echo date('d/m/Y', strtotime($r['created_at'])); ?></td>
                                <td><?php echo htmlspecialchars($r['project_name']); ?></td>
                                <td><?php echo htmlspecialchars(substr($r['descricao'], 0, 50)) . '...'; ?></td>
                                <td><?php echo htmlspecialchars($r['solicitante']); ?></td>
                                <td><?php echo getPriorityBadge($r['prioridade']); ?></td>
                                <td><?php echo formatCurrency($r['valor_estimado']); ?></td>
                                <td>
                                    <?php 
                                        $statusClass = 'secondary';
                                        if ($r['status'] == 'PENDENTE') $statusClass = 'warning';
                                        if ($r['status'] == 'APROVADA') $statusClass = 'success';
                                        if ($r['status'] == 'REJEITADA') $statusClass = 'danger';
                                        if ($r['status'] == 'GERADA_OC') $statusClass = 'primary';
                                    ?>
                                    <span class="badge bg-<?php echo $statusClass; ?>"><?php echo $r['status']; ?></span>
                                </td>
                                <td>
                                    <a href="purchase_request_view.php?id=<?php echo $r['id']; ?>" class="btn btn-sm btn-info text-white" title="Detalhes">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($requests)): ?>
                            <tr>
                                <td colspan="9" class="text-center text-muted py-4">Nenhuma solicitação encontrada.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
