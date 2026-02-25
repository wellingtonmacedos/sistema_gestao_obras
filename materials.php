<?php
require_once 'config/config.php';
require_once 'includes/functions.php';

checkLogin();
checkPermission(['admin', 'manager', 'engineer']);

$action = $_GET['action'] ?? 'list';
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if ($action == 'store') {
        $name = cleanString($_POST['name']);
        $category = cleanString($_POST['category']);
        $quantity = (int)$_POST['quantity'];
        $min_quantity = (int)$_POST['min_quantity'];
        $unit = cleanString($_POST['unit']);
        
        // QR Code Data (Simplesmente o ID ou um identificador único)
        // Em um cenário real, geraria um UUID
        $qr_code_data = uniqid('MAT-');

        $stmt = $pdo->prepare("INSERT INTO materials (name, category, quantity, min_quantity, unit, qr_code_data) VALUES (?, ?, ?, ?, ?, ?)");
        if ($stmt->execute([$name, $category, $quantity, $min_quantity, $unit, $qr_code_data])) {
            header("Location: materials.php?msg=created");
            exit;
        }
    } elseif ($action == 'update') {
        $id = $_POST['id'];
        $name = cleanString($_POST['name']);
        $category = cleanString($_POST['category']);
        $quantity = (int)$_POST['quantity'];
        $min_quantity = (int)$_POST['min_quantity'];
        $unit = cleanString($_POST['unit']);

        $stmt = $pdo->prepare("UPDATE materials SET name=?, category=?, quantity=?, min_quantity=?, unit=? WHERE id=?");
        if ($stmt->execute([$name, $category, $quantity, $min_quantity, $unit, $id])) {
            header("Location: materials.php?msg=updated");
            exit;
        }
    } elseif ($action == 'delete') {
        $id = $_POST['id'];
        $stmt = $pdo->prepare("DELETE FROM materials WHERE id=?");
        $stmt->execute([$id]);
        header("Location: materials.php?msg=deleted");
        exit;
    }
}

include 'includes/header.php';
?>

<?php include 'includes/sidebar.php'; ?>

<div id="content">
    <?php include 'includes/navbar.php'; ?>

    <?php if ($action == 'list'): ?>
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>Controle de Estoque</h2>
            <a href="materials.php?action=create" class="btn btn-primary"><i class="fas fa-plus"></i> Novo Material</a>
        </div>

        <?php if (isset($_GET['msg'])): ?>
            <div class="alert alert-success">Operação realizada com sucesso!</div>
        <?php endif; ?>

        <div class="card">
            <div class="card-body">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Nome</th>
                            <th>Categoria</th>
                            <th>Qtd. Atual</th>
                            <th>Mínimo</th>
                            <th>Unidade</th>
                            <th>QR Code</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $stmt = $pdo->query("SELECT * FROM materials ORDER BY name ASC");
                        while ($row = $stmt->fetch()):
                            $low_stock = $row['quantity'] <= $row['min_quantity'];
                            $row_class = $low_stock ? 'table-danger' : '';
                        ?>
                        <tr class="<?php echo $row_class; ?>">
                            <td><?php echo htmlspecialchars($row['name']); ?></td>
                            <td><?php echo htmlspecialchars($row['category']); ?></td>
                            <td>
                                <strong><?php echo $row['quantity']; ?></strong>
                                <?php if($low_stock) echo ' <span class="badge bg-danger">Baixo Estoque</span>'; ?>
                            </td>
                            <td><?php echo $row['min_quantity']; ?></td>
                            <td><?php echo $row['unit']; ?></td>
                            <td>
                                <button type="button" class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#qrModal<?php echo $row['id']; ?>">
                                    <i class="fas fa-qrcode"></i> Ver
                                </button>
                                
                                <!-- Modal QR -->
                                <div class="modal fade" id="qrModal<?php echo $row['id']; ?>" tabindex="-1">
                                    <div class="modal-dialog">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title">QR Code: <?php echo $row['name']; ?></h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                            </div>
                                            <div class="modal-body text-center">
                                                <img src="https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=<?php echo $row['qr_code_data']; ?>" alt="QR Code">
                                                <p class="mt-2 text-muted"><?php echo $row['qr_code_data']; ?></p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <a href="materials.php?action=edit&id=<?php echo $row['id']; ?>" class="btn btn-sm btn-warning"><i class="fas fa-edit"></i></a>
                                <form method="POST" action="materials.php?action=delete" class="d-inline" onsubmit="return confirm('Confirmar exclusão?');">
                                    <input type="hidden" name="id" value="<?php echo $row['id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-danger"><i class="fas fa-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <?php elseif ($action == 'create' || $action == 'edit'): 
        $material = null;
        if ($action == 'edit' && isset($_GET['id'])) {
            $stmt = $pdo->prepare("SELECT * FROM materials WHERE id = ?");
            $stmt->execute([$_GET['id']]);
            $material = $stmt->fetch();
        }
    ?>
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><?php echo $action == 'create' ? 'Novo Material' : 'Editar Material'; ?></h2>
            <a href="materials.php" class="btn btn-secondary">Voltar</a>
        </div>

        <div class="card">
            <div class="card-body">
                <form method="POST" action="materials.php?action=<?php echo $action == 'create' ? 'store' : 'update'; ?>">
                    <?php if ($material): ?>
                        <input type="hidden" name="id" value="<?php echo $material['id']; ?>">
                    <?php endif; ?>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label>Nome do Material</label>
                            <input type="text" name="name" class="form-control" required value="<?php echo $material['name'] ?? ''; ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>Categoria</label>
                            <input type="text" name="category" class="form-control" value="<?php echo $material['category'] ?? ''; ?>">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label>Quantidade Atual</label>
                            <input type="number" name="quantity" class="form-control" required value="<?php echo $material['quantity'] ?? '0'; ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label>Estoque Mínimo</label>
                            <input type="number" name="min_quantity" class="form-control" required value="<?php echo $material['min_quantity'] ?? '10'; ?>">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label>Unidade (kg, m, un)</label>
                            <input type="text" name="unit" class="form-control" required value="<?php echo $material['unit'] ?? 'un'; ?>">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-success">Salvar</button>
                </form>
            </div>
        </div>

    <?php endif; ?>

</div>

<?php include 'includes/footer.php'; ?>
