<?php
require_once 'config/config.php';
require_once 'includes/functions.php';

checkLogin();
checkPermission(['admin']); // Apenas admin pode gerenciar usuários

$action = $_GET['action'] ?? 'list';
$error = '';
$success = '';

// Processar ações de POST (Create/Update/Delete)
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    verify_csrf(); // Proteção CSRF

    if ($action == 'store') {
        $name = cleanString($_POST['name']);
        $email = cleanString($_POST['email']);
        $password = $_POST['password'];
        $role = $_POST['role'];
        $cpf = preg_replace('/[^0-9]/', '', $_POST['cpf']);

        if (!validateCPF($cpf)) {
            $error = "CPF inválido.";
        } else {
            // Verificar email duplicado
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $error = "E-mail já cadastrado.";
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role, cpf) VALUES (?, ?, ?, ?, ?)");
                if ($stmt->execute([$name, $email, $hash, $role, $cpf])) {
                    header("Location: users.php?msg=created");
                    exit;
                } else {
                    $error = "Erro ao cadastrar usuário.";
                }
            }
        }
    } elseif ($action == 'update') {
        $id = $_POST['id'];
        $name = cleanString($_POST['name']);
        $email = cleanString($_POST['email']);
        $role = $_POST['role'];
        $cpf = preg_replace('/[^0-9]/', '', $_POST['cpf']);
        
        // Se senha estiver vazia, não altera
        $password = $_POST['password'];

        if (!validateCPF($cpf)) {
            $error = "CPF inválido.";
        } else {
            $sql = "UPDATE users SET name = ?, email = ?, role = ?, cpf = ?";
            $params = [$name, $email, $role, $cpf];
            
            if (!empty($password)) {
                $sql .= ", password = ?";
                $params[] = password_hash($password, PASSWORD_DEFAULT);
            }
            
            $sql .= " WHERE id = ?";
            $params[] = $id;

            $stmt = $pdo->prepare($sql);
            if ($stmt->execute($params)) {
                header("Location: users.php?msg=updated");
                exit;
            } else {
                $error = "Erro ao atualizar usuário.";
            }
        }
    } elseif ($action == 'delete') {
        $id = $_POST['id'];
        // Impedir exclusão do próprio usuário logado
        if ($id == $_SESSION['user_id']) {
             $error = "Você não pode excluir sua própria conta.";
        } else {
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
            if ($stmt->execute([$id])) {
                header("Location: users.php?msg=deleted");
                exit;
            } else {
                $error = "Erro ao excluir usuário.";
            }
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
            <h2>Gerenciar Usuários</h2>
            <a href="users.php?action=create" class="btn btn-primary"><i class="fas fa-plus"></i> Novo Usuário</a>
        </div>

        <?php if (isset($_GET['msg'])): ?>
            <div class="alert alert-success">Operação realizada com sucesso!</div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>

        <div class="card">
            <div class="card-body">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>Nome</th>
                            <th>Email</th>
                            <th>CPF</th>
                            <th>Função</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $stmt = $pdo->query("SELECT * FROM users ORDER BY created_at DESC");
                        while ($user = $stmt->fetch()):
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars($user['name']); ?></td>
                            <td><?php echo htmlspecialchars($user['email']); ?></td>
                            <td><?php echo formatCPF($user['cpf']); ?></td>
                            <td><span class="badge bg-secondary"><?php echo ucfirst($user['role']); ?></span></td>
                            <td>
                                <a href="users.php?action=edit&id=<?php echo $user['id']; ?>" class="btn btn-sm btn-warning"><i class="fas fa-edit"></i></a>
                                <?php if ($user['id'] != $_SESSION['user_id']): ?>
                                <form method="POST" action="users.php?action=delete" class="d-inline" onsubmit="return confirm('Tem certeza?');">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="id" value="<?php echo $user['id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-danger"><i class="fas fa-trash"></i></button>
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <?php elseif ($action == 'create' || $action == 'edit'): 
        $user = null;
        if ($action == 'edit' && isset($_GET['id'])) {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
            $stmt->execute([$_GET['id']]);
            $user = $stmt->fetch();
        }
    ?>
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><?php echo $action == 'create' ? 'Novo Usuário' : 'Editar Usuário'; ?></h2>
            <a href="users.php" class="btn btn-secondary">Voltar</a>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>

        <div class="card">
            <div class="card-body">
                <form method="POST" action="users.php?action=<?php echo $action == 'create' ? 'store' : 'update'; ?>">
                    <?php echo csrf_field(); ?>
                    <?php if ($user): ?>
                        <input type="hidden" name="id" value="<?php echo $user['id']; ?>">
                    <?php endif; ?>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label>Nome Completo</label>
                            <input type="text" name="name" class="form-control" required value="<?php echo $user['name'] ?? ''; ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>CPF</label>
                            <input type="text" name="cpf" class="form-control" required value="<?php echo $user['cpf'] ?? ''; ?>" placeholder="000.000.000-00">
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label>E-mail</label>
                            <input type="email" name="email" class="form-control" required value="<?php echo $user['email'] ?? ''; ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>Função</label>
                            <select name="role" class="form-select" required>
                                <option value="admin" <?php echo ($user && $user['role'] == 'admin') ? 'selected' : ''; ?>>Administrador</option>
                                <option value="manager" <?php echo ($user && $user['role'] == 'manager') ? 'selected' : ''; ?>>Gerente</option>
                                <option value="engineer" <?php echo ($user && $user['role'] == 'engineer') ? 'selected' : ''; ?>>Engenheiro</option>
                                <option value="assistant" <?php echo ($user && $user['role'] == 'assistant') ? 'selected' : ''; ?>>Assistente</option>
                                <option value="client" <?php echo ($user && $user['role'] == 'client') ? 'selected' : ''; ?>>Cliente</option>
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label>Senha <?php echo $action == 'edit' ? '(Deixe em branco para manter a atual)' : ''; ?></label>
                        <input type="password" name="password" class="form-control" <?php echo $action == 'create' ? 'required' : ''; ?>>
                    </div>

                    <button type="submit" class="btn btn-success">Salvar</button>
                </form>
            </div>
        </div>

    <?php endif; ?>

</div>

<?php include 'includes/footer.php'; ?>
