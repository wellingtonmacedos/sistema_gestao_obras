<?php
require_once 'config/config.php';
require_once 'includes/functions.php';

checkLogin();
// checkPermission(['admin', 'manager']); // Permite gerentes também

$action = $_GET['action'] ?? 'list';
$error = '';
$success = '';

// Processar POST
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    verify_csrf();

    if (defined('DEMO_MODE') && DEMO_MODE === true) {
        die("Criação de novas obras bloqueada na versão demonstrativa.");
    }

    if ($action == 'store') {
        $name = cleanString($_POST['name']);
        $project_code = cleanString($_POST['project_code']);
        $cost_center = cleanString($_POST['cost_center']);
        $manager_name = cleanString($_POST['manager_name']);
        $description = cleanString($_POST['description']);
        $start_date = $_POST['start_date'];
        $end_date = $_POST['end_date'];
        $expected_end_date = $_POST['expected_end_date'];
        $completion_percentage = (int)$_POST['completion_percentage'];
        
        // Format BRL to Decimal (e.g. 1.234,56 -> 1234.56)
        $budget = str_replace('.', '', $_POST['budget']);
        $budget = str_replace(',', '.', $budget);
        $budget = (float) $budget;

        $expected_profit_margin = str_replace('.', '', $_POST['expected_profit_margin']);
        $expected_profit_margin = str_replace(',', '.', $expected_profit_margin);
        $expected_profit_margin = (float) $expected_profit_margin;

        $status = $_POST['status'];

        $sql = "INSERT INTO projects (name, project_code, cost_center, manager_name, description, start_date, end_date, expected_end_date, budget, expected_profit_margin, completion_percentage, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);
        
        if ($stmt->execute([$name, $project_code, $cost_center, $manager_name, $description, $start_date, $end_date, $expected_end_date, $budget, $expected_profit_margin, $completion_percentage, $status])) {
            $project_id = $pdo->lastInsertId();
            
            // Log Action
            $logStmt = $pdo->prepare("INSERT INTO project_logs (project_id, user_id, action) VALUES (?, ?, ?)");
            $logStmt->execute([$project_id, $_SESSION['user_id'], "Projeto criado: $name"]);

            header("Location: projects.php?msg=created");
            exit;
        } else {
            $error = "Erro ao criar obra.";
        }
    } elseif ($action == 'update') {
        $id = $_POST['id'];
        $name = cleanString($_POST['name']);
        $project_code = cleanString($_POST['project_code']);
        $cost_center = cleanString($_POST['cost_center']);
        $manager_name = cleanString($_POST['manager_name']);
        $description = cleanString($_POST['description']);
        $start_date = $_POST['start_date'];
        $end_date = $_POST['end_date'];
        $expected_end_date = $_POST['expected_end_date'];
        $completion_percentage = (int)$_POST['completion_percentage'];

        $budget = str_replace('.', '', $_POST['budget']);
        $budget = str_replace(',', '.', $budget);
        $budget = (float) $budget;

        $expected_profit_margin = str_replace('.', '', $_POST['expected_profit_margin']);
        $expected_profit_margin = str_replace(',', '.', $expected_profit_margin);
        $expected_profit_margin = (float) $expected_profit_margin;

        $status = $_POST['status'];

        $sql = "UPDATE projects SET name=?, project_code=?, cost_center=?, manager_name=?, description=?, start_date=?, end_date=?, expected_end_date=?, budget=?, expected_profit_margin=?, completion_percentage=?, status=? WHERE id=?";
        $stmt = $pdo->prepare($sql);
        
        if ($stmt->execute([$name, $project_code, $cost_center, $manager_name, $description, $start_date, $end_date, $expected_end_date, $budget, $expected_profit_margin, $completion_percentage, $status, $id])) {
            
            // Log Action
            $logStmt = $pdo->prepare("INSERT INTO project_logs (project_id, user_id, action) VALUES (?, ?, ?)");
            $logStmt->execute([$id, $_SESSION['user_id'], "Projeto atualizado: $name"]);

            header("Location: projects.php?msg=updated");
            exit;
        } else {
            $error = "Erro ao atualizar obra.";
        }
    } elseif ($action == 'delete') {
        $id = $_POST['id'];
        
        // Log before delete (or just assume deletion is final)
        // Ideally we soft delete, but prompt implies standard delete.
        // We can't log to project_logs if project is deleted (cascade), unless logs are separate or project is soft deleted.
        // The schema has ON DELETE CASCADE for logs, so logs will be gone.
        // Maybe we should log to a global system log? For now, stick to requirements.
        
        $stmt = $pdo->prepare("DELETE FROM projects WHERE id=?");
        if ($stmt->execute([$id])) {
            header("Location: projects.php?msg=deleted");
            exit;
        } else {
            $error = "Erro ao excluir obra.";
        }
    }
}

include 'includes/header.php';
?>

<?php include 'includes/sidebar.php'; ?>

<div id="content">
    <?php include 'includes/navbar.php'; ?>

    <?php if ($action == 'list'): ?>
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Gerenciar Obras</h2>
            <a href="projects.php?action=create" class="btn btn-primary"><i class="fas fa-plus"></i> Nova Obra</a>
        </div>

        <?php if (isset($_GET['msg'])): ?>
            <?php if ($_GET['msg'] == 'created'): ?>
                <div class="alert alert-success">Obra criada com sucesso!</div>
            <?php elseif ($_GET['msg'] == 'updated'): ?>
                <div class="alert alert-success">Obra atualizada com sucesso!</div>
            <?php elseif ($_GET['msg'] == 'deleted'): ?>
                <div class="alert alert-success">Obra excluída com sucesso!</div>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>

        <!-- Filtros e Busca -->
        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" action="projects.php" class="row g-3">
                    <div class="col-md-3">
                        <input type="text" name="search" class="form-control" placeholder="Buscar por nome ou código..." value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>">
                    </div>
                    <div class="col-md-2">
                        <select name="status" class="form-select">
                            <option value="">Todos Status</option>
                            <option value="planning" <?php echo ($_GET['status'] ?? '') == 'planning' ? 'selected' : ''; ?>>Planejamento</option>
                            <option value="in_progress" <?php echo ($_GET['status'] ?? '') == 'in_progress' ? 'selected' : ''; ?>>Em Andamento</option>
                            <option value="completed" <?php echo ($_GET['status'] ?? '') == 'completed' ? 'selected' : ''; ?>>Concluída</option>
                            <option value="on_hold" <?php echo ($_GET['status'] ?? '') == 'on_hold' ? 'selected' : ''; ?>>Parada</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <input type="text" name="manager" class="form-control" placeholder="Gerente..." value="<?php echo htmlspecialchars($_GET['manager'] ?? ''); ?>">
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary w-100"><i class="fas fa-search"></i> Filtrar</button>
                    </div>
                    <div class="col-md-2">
                        <a href="projects.php" class="btn btn-secondary w-100">Limpar</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead>
                            <tr>
                                <th>Cód.</th>
                                <th>Nome</th>
                                <th>Gerente</th>
                                <th>Progresso</th>
                                <th>Orçamento</th>
                                <th>Status</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $where = [];
                            $params = [];
                            
                            if (!empty($_GET['search'])) {
                                $where[] = "(name LIKE ? OR project_code LIKE ?)";
                                $params[] = "%{$_GET['search']}%";
                                $params[] = "%{$_GET['search']}%";
                            }
                            if (!empty($_GET['status'])) {
                                $where[] = "status = ?";
                                $params[] = $_GET['status'];
                            }
                            if (!empty($_GET['manager'])) {
                                $where[] = "manager_name LIKE ?";
                                $params[] = "%{$_GET['manager']}%";
                            }
                            
                            $sql = "SELECT * FROM projects";
                            if (count($where) > 0) {
                                $sql .= " WHERE " . implode(" AND ", $where);
                            }
                            $sql .= " ORDER BY created_at DESC";
                            
                            $stmt = $pdo->prepare($sql);
                            $stmt->execute($params);
                            
                            while ($row = $stmt->fetch()):
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars($row['project_code'] ?? '-'); ?></td>
                                <td><?php echo htmlspecialchars($row['name']); ?></td>
                                <td><?php echo htmlspecialchars($row['manager_name'] ?? '-'); ?></td>
                                <td style="width: 15%;">
                                    <div class="progress" style="height: 20px;">
                                        <div class="progress-bar" role="progressbar" style="width: <?php echo $row['completion_percentage'] ?? 0; ?>%;" aria-valuenow="<?php echo $row['completion_percentage'] ?? 0; ?>" aria-valuemin="0" aria-valuemax="100">
                                            <?php echo $row['completion_percentage'] ?? 0; ?>%
                                        </div>
                                    </div>
                                </td>
                                <td><?php echo formatCurrency($row['budget']); ?></td>
                                <td>
                                    <?php echo getStatusBadge($row['status']); ?>
                                </td>
                                <td>
                                    <a href="projects_view.php?id=<?php echo $row['id']; ?>" class="btn btn-sm btn-info" title="Detalhes"><i class="fas fa-eye"></i></a>
                                    <a href="projects.php?action=edit&id=<?php echo $row['id']; ?>" class="btn btn-sm btn-warning" title="Editar"><i class="fas fa-edit"></i></a>
                                    <button type="button" class="btn btn-sm btn-danger" title="Excluir" onclick="confirmDelete(<?php echo $row['id']; ?>)">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                    <form id="delete-form-<?php echo $row['id']; ?>" method="POST" action="projects.php?action=delete" class="d-none">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo $row['id']; ?>">
                                    </form>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Modal de Confirmação de Exclusão -->
        <div class="modal fade" id="deleteModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Confirmar Exclusão</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p>Tem certeza que deseja excluir esta obra? Esta ação não pode ser desfeita.</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="button" class="btn btn-danger" id="confirmDeleteBtn">Excluir</button>
                    </div>
                </div>
            </div>
        </div>

    <?php elseif ($action == 'create' || $action == 'edit'): 
        $project = null;
        if ($action == 'edit' && isset($_GET['id'])) {
            $stmt = $pdo->prepare("SELECT * FROM projects WHERE id = ?");
            $stmt->execute([$_GET['id']]);
            $project = $stmt->fetch();
            if (!$project) {
                echo "<div class='alert alert-danger'>Obra não encontrada.</div>";
                exit; // Or redirect
            }
        }
    ?>
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><?php echo $action == 'create' ? 'Nova Obra' : 'Editar Obra'; ?></h2>
            <a href="projects.php" class="btn btn-secondary">Voltar</a>
        </div>

        <div class="card">
            <div class="card-body">
                <form method="POST" action="projects.php?action=<?php echo $action == 'create' ? 'store' : 'update'; ?>">
                    <?php echo csrf_field(); ?>
                    <?php if ($project): ?>
                        <input type="hidden" name="id" value="<?php echo $project['id']; ?>">
                    <?php endif; ?>

                    <div class="row">
                        <div class="col-md-8 mb-3">
                            <label>Nome da Obra <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" required value="<?php echo isset($project['name']) ? htmlspecialchars($project['name']) : ''; ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label>Código do Projeto</label>
                            <input type="text" name="project_code" class="form-control" value="<?php echo isset($project['project_code']) ? htmlspecialchars($project['project_code']) : ''; ?>">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label>Gerente Responsável</label>
                            <input type="text" name="manager_name" class="form-control" value="<?php echo isset($project['manager_name']) ? htmlspecialchars($project['manager_name']) : ''; ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>Centro de Custo</label>
                            <input type="text" name="cost_center" class="form-control" value="<?php echo isset($project['cost_center']) ? htmlspecialchars($project['cost_center']) : ''; ?>">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label>Descrição</label>
                        <textarea name="description" class="form-control" rows="3"><?php echo isset($project['description']) ? htmlspecialchars($project['description']) : ''; ?></textarea>
                    </div>

                    <div class="row">
                        <div class="col-md-3 mb-3">
                            <label>Data Início <span class="text-danger">*</span></label>
                            <input type="date" name="start_date" class="form-control" required value="<?php echo isset($project['start_date']) ? $project['start_date'] : ''; ?>">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label>Previsão Término <span class="text-danger">*</span></label>
                            <input type="date" name="expected_end_date" class="form-control" required value="<?php echo isset($project['expected_end_date']) ? $project['expected_end_date'] : ''; ?>">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label>Data Término (Real/Contrato)</label>
                            <input type="date" name="end_date" class="form-control" value="<?php echo isset($project['end_date']) ? $project['end_date'] : ''; ?>">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label>Percentual Conclusão (%)</label>
                            <input type="number" name="completion_percentage" class="form-control" min="0" max="100" value="<?php echo isset($project['completion_percentage']) ? $project['completion_percentage'] : '0'; ?>">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label>Orçamento (R$) <span class="text-danger">*</span></label>
                            <input type="text" name="budget" class="form-control money" required placeholder="Ex: 1.000,00" value="<?php echo isset($project['budget']) ? number_format($project['budget'], 2, ',', '.') : ''; ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label>Margem de Lucro Prevista (R$)</label>
                            <input type="text" name="expected_profit_margin" class="form-control money" placeholder="Ex: 500,00" value="<?php echo isset($project['expected_profit_margin']) ? number_format($project['expected_profit_margin'], 2, ',', '.') : ''; ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label>Status <span class="text-danger">*</span></label>
                            <select name="status" class="form-select" required>
                                <?php
                                $statuses = [
                                    'planning' => 'Planejamento',
                                    'in_progress' => 'Em Andamento',
                                    'completed' => 'Concluída',
                                    'on_hold' => 'Parada'
                                ];
                                foreach ($statuses as $key => $label) {
                                    $selected = (isset($project['status']) && $project['status'] == $key) ? 'selected' : '';
                                    echo "<option value='$key' $selected>$label</option>";
                                }
                                ?>
                            </select>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-success"><i class="fas fa-save"></i> Salvar</button>
                </form>
            </div>
        </div>

    <?php endif; ?>

</div>

<?php include 'includes/footer.php'; ?>
<script src="assets/js/projects.js"></script>
