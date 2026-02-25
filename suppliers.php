<?php
require_once 'config/config.php';
require_once 'includes/functions.php';
checkLogin();

// Filtros
$status_filter = $_GET['status'] ?? '';
$search = $_GET['search'] ?? '';

// Montar query
$sql = "SELECT 
            s.*, 
            (SELECT COALESCE(SUM(valor_total),0) FROM purchase_orders WHERE supplier_id = s.id AND status != 'CANCELADA') as total_contratado,
            (SELECT COALESCE(AVG(nota),0) FROM supplier_evaluations WHERE supplier_id = s.id) as nota_media
        FROM suppliers s 
        WHERE 1=1";

$params = [];

if ($status_filter) {
    $sql .= " AND s.status = ?";
    $params[] = $status_filter;
}

if ($search) {
    $sql .= " AND (s.razao_social LIKE ? OR s.nome_fantasia LIKE ? OR s.cnpj_cpf LIKE ?)";
    $term = "%$search%";
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
}

$sql .= " ORDER BY s.razao_social ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$suppliers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Helper para Nota (Estrelas)
function getRatingStars($score) {
    $stars = '';
    for ($i = 1; $i <= 5; $i++) {
        if ($i <= round($score)) {
            $stars .= '<i class="fas fa-star text-warning"></i>';
        } else {
            $stars .= '<i class="far fa-star text-muted"></i>';
        }
    }
    return $stars . ' <small class="text-muted">(' . number_format($score, 1) . ')</small>';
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
            <h2>Gestão de Fornecedores</h2>
            <a href="supplier_create.php" class="btn btn-primary"><i class="fas fa-plus"></i> Novo Fornecedor</a>
        </div>

        <!-- Filtros -->
        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Buscar (Nome, CNPJ)</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-search"></i></span>
                            <input type="text" name="search" class="form-control" placeholder="Razão Social, Fantasia ou CNPJ..." value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="">Todos</option>
                            <option value="ATIVO" <?php echo $status_filter == 'ATIVO' ? 'selected' : ''; ?>>Ativo</option>
                            <option value="INATIVO" <?php echo $status_filter == 'INATIVO' ? 'selected' : ''; ?>>Inativo</option>
                            <option value="BLOQUEADO" <?php echo $status_filter == 'BLOQUEADO' ? 'selected' : ''; ?>>Bloqueado</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-secondary w-100">Filtrar</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Tabela -->
        <div class="card">
            <div class="card-body table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Razão Social / Fantasia</th>
                            <th>CNPJ / CPF</th>
                            <th>Cidade/UF</th>
                            <th>Total Contratado</th>
                            <th>Avaliação</th>
                            <th>Status</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($suppliers as $s): ?>
                            <tr>
                                <td>
                                    <div class="fw-bold"><?php echo htmlspecialchars($s['razao_social']); ?></div>
                                    <small class="text-muted"><?php echo htmlspecialchars($s['nome_fantasia']); ?></small>
                                </td>
                                <td><?php echo htmlspecialchars($s['cnpj_cpf']); ?></td>
                                <td><?php echo htmlspecialchars($s['cidade'] . '/' . $s['estado']); ?></td>
                                <td><?php echo formatCurrency($s['total_contratado']); ?></td>
                                <td><?php echo getRatingStars($s['nota_media']); ?></td>
                                <td>
                                    <?php 
                                        $statusClass = 'success';
                                        if ($s['status'] == 'INATIVO') $statusClass = 'secondary';
                                        if ($s['status'] == 'BLOQUEADO') $statusClass = 'danger';
                                    ?>
                                    <span class="badge bg-<?php echo $statusClass; ?>"><?php echo $s['status']; ?></span>
                                </td>
                                <td>
                                    <a href="supplier_view.php?id=<?php echo $s['id']; ?>" class="btn btn-sm btn-info text-white" title="Detalhes">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="supplier_edit.php?id=<?php echo $s['id']; ?>" class="btn btn-sm btn-warning text-white" title="Editar">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($suppliers)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">Nenhum fornecedor encontrado.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
