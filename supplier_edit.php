<?php
require_once 'config/config.php';
require_once 'includes/functions.php';
checkLogin();

$id = $_GET['id'] ?? 0;
$stmt = $pdo->prepare("SELECT * FROM suppliers WHERE id = ?");
$stmt->execute([$id]);
$supplier = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$supplier) {
    header("Location: suppliers.php");
    exit;
}

// Buscar categorias do fornecedor
$stmt_cats = $pdo->prepare("SELECT category_id FROM supplier_category_link WHERE supplier_id = ?");
$stmt_cats->execute([$id]);
$my_categories = $stmt_cats->fetchAll(PDO::FETCH_COLUMN);

// Buscar todas as categorias
$all_categories = $pdo->query("SELECT * FROM supplier_categories ORDER BY nome")->fetchAll(PDO::FETCH_ASSOC);

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (defined('DEMO_MODE') && DEMO_MODE === true) {
        die("Edição bloqueada na versão demonstrativa.");
    }
    verify_csrf();

    $tipo = $_POST['tipo'];
    $razao_social = cleanString($_POST['razao_social']);
    $nome_fantasia = cleanString($_POST['nome_fantasia']);
    $cnpj_cpf = preg_replace('/[^0-9]/', '', $_POST['cnpj_cpf']);
    $inscricao_estadual = cleanString($_POST['inscricao_estadual']);
    $telefone = cleanString($_POST['telefone']);
    $email = filter_var($_POST['email'], FILTER_VALIDATE_EMAIL);
    $endereco = cleanString($_POST['endereco']);
    $cidade = cleanString($_POST['cidade']);
    $estado = cleanString($_POST['estado']);
    $observacoes = cleanString($_POST['observacoes']);
    $status = $_POST['status'];
    $limite_credito = (float) str_replace(['.', ','], ['', '.'], $_POST['limite_credito']);
    $selected_categories = $_POST['categories'] ?? [];

    if (!$email) {
        $error = "E-mail inválido.";
    } elseif (strlen($cnpj_cpf) < 11) {
        $error = "CNPJ/CPF inválido.";
    } else {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("UPDATE suppliers SET tipo=?, razao_social=?, nome_fantasia=?, cnpj_cpf=?, inscricao_estadual=?, telefone=?, email=?, endereco=?, cidade=?, estado=?, observacoes=?, status=?, limite_credito=? WHERE id=?");
            $stmt->execute([$tipo, $razao_social, $nome_fantasia, $cnpj_cpf, $inscricao_estadual, $telefone, $email, $endereco, $cidade, $estado, $observacoes, $status, $limite_credito, $id]);

            // Atualizar categorias (Delete + Insert)
            $pdo->prepare("DELETE FROM supplier_category_link WHERE supplier_id = ?")->execute([$id]);
            if (!empty($selected_categories)) {
                $stmt_cat = $pdo->prepare("INSERT INTO supplier_category_link (supplier_id, category_id) VALUES (?, ?)");
                foreach ($selected_categories as $cat_id) {
                    $stmt_cat->execute([$id, $cat_id]);
                }
            }

            $pdo->commit();
            header("Location: suppliers.php?msg=updated");
            exit;

        } catch (PDOException $e) {
            $pdo->rollBack();
            $error = "Erro ao atualizar: " . $e->getMessage();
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
            <h2>Editar Fornecedor #<?php echo $id; ?></h2>
            <a href="suppliers.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Voltar</a>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>

        <form method="POST">
            <?php echo csrf_field(); ?>
            
            <div class="card mb-4">
                <div class="card-header bg-warning text-dark">Dados Cadastrais</div>
                <div class="card-body">
                    <div class="row mb-3">
                        <div class="col-md-2">
                            <label class="form-label">Tipo *</label>
                            <select name="tipo" class="form-select" required>
                                <option value="PJ" <?php echo $supplier['tipo'] == 'PJ' ? 'selected' : ''; ?>>Pessoa Jurídica</option>
                                <option value="PF" <?php echo $supplier['tipo'] == 'PF' ? 'selected' : ''; ?>>Pessoa Física</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">CNPJ / CPF *</label>
                            <input type="text" name="cnpj_cpf" class="form-control" required value="<?php echo htmlspecialchars($supplier['cnpj_cpf']); ?>">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">Razão Social / Nome Completo *</label>
                            <input type="text" name="razao_social" class="form-control" required value="<?php echo htmlspecialchars($supplier['razao_social']); ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="ATIVO" <?php echo $supplier['status'] == 'ATIVO' ? 'selected' : ''; ?>>Ativo</option>
                                <option value="INATIVO" <?php echo $supplier['status'] == 'INATIVO' ? 'selected' : ''; ?>>Inativo</option>
                                <option value="BLOQUEADO" <?php echo $supplier['status'] == 'BLOQUEADO' ? 'selected' : ''; ?>>Bloqueado</option>
                            </select>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Nome Fantasia</label>
                            <input type="text" name="nome_fantasia" class="form-control" value="<?php echo htmlspecialchars($supplier['nome_fantasia']); ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Inscrição Estadual</label>
                            <input type="text" name="inscricao_estadual" class="form-control" value="<?php echo htmlspecialchars($supplier['inscricao_estadual']); ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Limite de Crédito (R$)</label>
                            <input type="text" name="limite_credito" class="form-control money" value="<?php echo number_format($supplier['limite_credito'], 2, ',', '.'); ?>">
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">E-mail *</label>
                            <input type="email" name="email" class="form-control" required value="<?php echo htmlspecialchars($supplier['email']); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Telefone / WhatsApp</label>
                            <input type="text" name="telefone" class="form-control" value="<?php echo htmlspecialchars($supplier['telefone']); ?>">
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Endereço</label>
                            <input type="text" name="endereco" class="form-control" value="<?php echo htmlspecialchars($supplier['endereco']); ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Cidade</label>
                            <input type="text" name="cidade" class="form-control" value="<?php echo htmlspecialchars($supplier['cidade']); ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">UF</label>
                            <input type="text" name="estado" class="form-control" maxlength="2" style="text-transform: uppercase;" value="<?php echo htmlspecialchars($supplier['estado']); ?>">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Categorias</label>
                        <select name="categories[]" class="form-select" multiple size="4">
                            <?php foreach ($all_categories as $cat): ?>
                                <option value="<?php echo $cat['id']; ?>" <?php echo in_array($cat['id'], $my_categories) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($cat['nome']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Segure Ctrl (Windows) ou Command (Mac) para selecionar múltiplas opções.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Observações</label>
                        <textarea name="observacoes" class="form-control" rows="3"><?php echo htmlspecialchars($supplier['observacoes']); ?></textarea>
                    </div>
                </div>
            </div>

            <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                <button type="submit" class="btn btn-primary btn-lg">
                    <i class="fas fa-save"></i> Atualizar Fornecedor
                </button>
            </div>
        </form>
    </div>
</div>

<?php include 'includes/footer.php'; ?>

<script>
    $(document).ready(function(){
        $('.money').mask('#.##0,00', {reverse: true});
    });
</script>
