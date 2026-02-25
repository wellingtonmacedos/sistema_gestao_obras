<?php
require_once 'config/config.php';
require_once 'includes/functions.php';
checkLogin();

// Filtros
$status_filter = $_GET['status'] ?? '';
$project_filter = $_GET['project_id'] ?? '';

// Montar query
$sql = "SELECT c.*, p.name as project_name, 
        COALESCE(SUM(m.valor_medido),0) AS total_medido 
        FROM contracts c 
        JOIN projects p ON c.project_id = p.id
        LEFT JOIN contract_measurements m ON m.contract_id = c.id AND m.status = 'APROVADA'
        WHERE 1=1";

$params = [];

if ($status_filter) {
    $sql .= " AND c.status = ?";
    $params[] = $status_filter;
}

if ($project_filter) {
    $sql .= " AND c.project_id = ?";
    $params[] = $project_filter;
}

$sql .= " GROUP BY c.id ORDER BY c.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$contracts = $stmt->fetchAll(PDO::FETCH_ASSOC);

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
            <h2>Gestão de Contratos</h2>
            <a href="contract_create.php" class="btn btn-primary"><i class="fas fa-plus"></i> Novo Contrato</a>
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
                            <option value="ATIVO" <?php echo $status_filter == 'ATIVO' ? 'selected' : ''; ?>>Ativo</option>
                            <option value="CONCLUIDO" <?php echo $status_filter == 'CONCLUIDO' ? 'selected' : ''; ?>>Concluído</option>
                            <option value="SUSPENSO" <?php echo $status_filter == 'SUSPENSO' ? 'selected' : ''; ?>>Suspenso</option>
                            <option value="CANCELADO" <?php echo $status_filter == 'CANCELADO' ? 'selected' : ''; ?>>Cancelado</option>
                        </select>
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <button type="submit" class="btn btn-secondary w-100">Filtrar</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Tabela de Contratos -->
        <div class="card">
            <div class="card-body table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>#ID</th>
                            <th>Obra</th>
                            <th>Cliente</th>
                            <th>Valor Total</th>
                            <th>Medido</th>
                            <th>Saldo a Medir</th>
                            <th>Status</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($contracts as $c): ?>
                            <?php 
                                $saldo = $c['valor_total'] - $c['total_medido'];
                                $percentual = ($c['valor_total'] > 0) ? ($c['total_medido'] / $c['valor_total']) * 100 : 0;
                            ?>
                            <tr>
                                <td><?php echo $c['id']; ?></td>
                                <td><?php echo htmlspecialchars($c['project_name']); ?></td>
                                <td><?php echo htmlspecialchars($c['cliente_nome']); ?></td>
                                <td><?php echo formatCurrency($c['valor_total']); ?></td>
                                <td class="text-success"><?php echo formatCurrency($c['total_medido']); ?></td>
                                <td class="text-primary"><?php echo formatCurrency($saldo); ?></td>
                                <td>
                                    <span class="badge bg-<?php echo $c['status'] == 'ATIVO' ? 'success' : 'secondary'; ?>">
                                        <?php echo $c['status']; ?>
                                    </span>
                                </td>
                                <td>
                                    <a href="contract_view.php?id=<?php echo $c['id']; ?>" class="btn btn-sm btn-info text-white" title="Gerenciar">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($contracts)): ?>
                            <tr>
                                <td colspan="8" class="text-center text-muted py-4">Nenhum contrato encontrado.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
