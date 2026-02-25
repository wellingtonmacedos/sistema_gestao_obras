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
        $role = cleanString($_POST['role']);
        $email = cleanString($_POST['email']);
        $phone = cleanString($_POST['phone']);
        $productivity_score = $_POST['productivity_score'];

        $stmt = $pdo->prepare("INSERT INTO team_members (name, role, email, phone, productivity_score) VALUES (?, ?, ?, ?, ?)");
        if ($stmt->execute([$name, $role, $email, $phone, $productivity_score])) {
            header("Location: team.php?msg=created");
            exit;
        }
    } elseif ($action == 'update') {
        $id = $_POST['id'];
        $name = cleanString($_POST['name']);
        $role = cleanString($_POST['role']);
        $email = cleanString($_POST['email']);
        $phone = cleanString($_POST['phone']);
        $productivity_score = $_POST['productivity_score'];

        $stmt = $pdo->prepare("UPDATE team_members SET name=?, role=?, email=?, phone=?, productivity_score=? WHERE id=?");
        if ($stmt->execute([$name, $role, $email, $phone, $productivity_score, $id])) {
            header("Location: team.php?msg=updated");
            exit;
        }
    } elseif ($action == 'delete') {
        $id = $_POST['id'];
        $stmt = $pdo->prepare("DELETE FROM team_members WHERE id=?");
        $stmt->execute([$id]);
        header("Location: team.php?msg=deleted");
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
            <h2>Equipe de Obra</h2>
            <a href="team.php?action=create" class="btn btn-primary"><i class="fas fa-plus"></i> Novo Membro</a>
        </div>

        <?php if (isset($_GET['msg'])): ?>
            <div class="alert alert-success">Operação realizada com sucesso!</div>
        <?php endif; ?>

        <div class="card">
            <div class="card-body">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>Nome</th>
                            <th>Cargo</th>
                            <th>Contato</th>
                            <th>Produtividade</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $stmt = $pdo->query("SELECT * FROM team_members ORDER BY name ASC");
                        while ($row = $stmt->fetch()):
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['name']); ?></td>
                            <td><?php echo htmlspecialchars($row['role']); ?></td>
                            <td>
                                <?php echo htmlspecialchars($row['email']); ?><br>
                                <small><?php echo htmlspecialchars($row['phone']); ?></small>
                            </td>
                            <td>
                                <div class="progress" style="height: 20px;">
                                    <div class="progress-bar bg-info" role="progressbar" style="width: <?php echo $row['productivity_score']; ?>%;" aria-valuenow="<?php echo $row['productivity_score']; ?>" aria-valuemin="0" aria-valuemax="100"><?php echo $row['productivity_score']; ?>%</div>
                                </div>
                            </td>
                            <td>
                                <a href="team.php?action=edit&id=<?php echo $row['id']; ?>" class="btn btn-sm btn-warning"><i class="fas fa-edit"></i></a>
                                <form method="POST" action="team.php?action=delete" class="d-inline" onsubmit="return confirm('Confirmar exclusão?');">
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
        $member = null;
        if ($action == 'edit' && isset($_GET['id'])) {
            $stmt = $pdo->prepare("SELECT * FROM team_members WHERE id = ?");
            $stmt->execute([$_GET['id']]);
            $member = $stmt->fetch();
        }
    ?>
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><?php echo $action == 'create' ? 'Novo Membro' : 'Editar Membro'; ?></h2>
            <a href="team.php" class="btn btn-secondary">Voltar</a>
        </div>

        <div class="card">
            <div class="card-body">
                <form method="POST" action="team.php?action=<?php echo $action == 'create' ? 'store' : 'update'; ?>">
                    <?php if ($member): ?>
                        <input type="hidden" name="id" value="<?php echo $member['id']; ?>">
                    <?php endif; ?>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label>Nome Completo</label>
                            <input type="text" name="name" class="form-control" required value="<?php echo $member['name'] ?? ''; ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>Cargo (Ex: Mestre de Obras, Pedreiro)</label>
                            <input type="text" name="role" class="form-control" required value="<?php echo $member['role'] ?? ''; ?>">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label>Email</label>
                            <input type="email" name="email" class="form-control" value="<?php echo $member['email'] ?? ''; ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>Telefone</label>
                            <input type="text" name="phone" class="form-control" value="<?php echo $member['phone'] ?? ''; ?>">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label>Índice de Produtividade (0-100)</label>
                        <input type="range" class="form-range" min="0" max="100" name="productivity_score" id="productivity" value="<?php echo $member['productivity_score'] ?? '80'; ?>" oninput="this.nextElementSibling.value = this.value">
                        <output><?php echo $member['productivity_score'] ?? '80'; ?></output>%
                    </div>

                    <button type="submit" class="btn btn-success">Salvar</button>
                </form>
            </div>
        </div>

    <?php endif; ?>

</div>

<?php include 'includes/footer.php'; ?>
