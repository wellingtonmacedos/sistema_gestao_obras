<?php
require_once 'config/config.php';
require_once 'includes/functions.php';
checkLogin();

$error = '';
$msg = '';

// Buscar categorias
$categories = $pdo->query("SELECT * FROM supplier_categories ORDER BY nome")->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (defined('DEMO_MODE') && DEMO_MODE === true) {
        die("Ação bloqueada na versão demonstrativa.");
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
    $limite_credito = (float) str_replace(['.', ','], ['', '.'], $_POST['limite_credito']);
    $selected_categories = $_POST['categories'] ?? [];

    if (!$email) {
        $error = "E-mail inválido.";
    } elseif (strlen($cnpj_cpf) < 11) {
        $error = "CNPJ/CPF inválido.";
    } else {
        // Verificar duplicidade
        $stmt = $pdo->prepare("SELECT id FROM suppliers WHERE cnpj_cpf = ?");
        $stmt->execute([$cnpj_cpf]);
        if ($stmt->fetch()) {
            $error = "Já existe um fornecedor cadastrado com este CNPJ/CPF.";
        } else {
            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare("INSERT INTO suppliers (tipo, razao_social, nome_fantasia, cnpj_cpf, inscricao_estadual, telefone, email, endereco, cidade, estado, observacoes, limite_credito) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$tipo, $razao_social, $nome_fantasia, $cnpj_cpf, $inscricao_estadual, $telefone, $email, $endereco, $cidade, $estado, $observacoes, $limite_credito]);
                $supplier_id = $pdo->lastInsertId();

                // Salvar categorias
                if (!empty($selected_categories)) {
                    $stmt_cat = $pdo->prepare("INSERT INTO supplier_category_link (supplier_id, category_id) VALUES (?, ?)");
                    foreach ($selected_categories as $cat_id) {
                        $stmt_cat->execute([$supplier_id, $cat_id]);
                    }
                }

                $pdo->commit();
                header("Location: suppliers.php?msg=created");
                exit;

            } catch (PDOException $e) {
                $pdo->rollBack();
                $error = "Erro ao cadastrar: " . $e->getMessage();
            }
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
            <h2>Novo Fornecedor</h2>
            <a href="suppliers.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Voltar</a>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>

        <form method="POST" class="needs-validation" novalidate>
            <?php echo csrf_field(); ?>
            
            <div class="card mb-4">
                <div class="card-header bg-primary text-white">Dados Cadastrais</div>
                <div class="card-body">
                    <div class="row mb-3">
                        <div class="col-md-2">
                            <label class="form-label">Tipo *</label>
                            <select name="tipo" class="form-select" required>
                                <option value="PJ">Pessoa Jurídica</option>
                                <option value="PF">Pessoa Física</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">CNPJ / CPF *</label>
                            <input type="text" name="cnpj_cpf" class="form-control" required placeholder="Apenas números">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Razão Social / Nome Completo *</label>
                            <input type="text" name="razao_social" class="form-control" required>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Nome Fantasia</label>
                            <input type="text" name="nome_fantasia" class="form-control">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Inscrição Estadual</label>
                            <input type="text" name="inscricao_estadual" class="form-control">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Limite de Crédito (R$)</label>
                            <input type="text" name="limite_credito" class="form-control money">
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">E-mail *</label>
                            <input type="email" name="email" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Telefone / WhatsApp</label>
                            <input type="text" name="telefone" class="form-control">
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Endereço</label>
                            <input type="text" name="endereco" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Cidade</label>
                            <input type="text" name="cidade" class="form-control">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">UF</label>
                            <input type="text" name="estado" class="form-control" maxlength="2" style="text-transform: uppercase;">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Categorias</label>
                        <select name="categories[]" class="form-select" multiple size="4">
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?php echo $cat['id']; ?>"><?php echo htmlspecialchars($cat['nome']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Segure Ctrl (Windows) ou Command (Mac) para selecionar múltiplas opções.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Observações</label>
                        <textarea name="observacoes" class="form-control" rows="3"></textarea>
                    </div>
                </div>
            </div>

            <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                <button type="submit" class="btn btn-success btn-lg">
                    <i class="fas fa-save"></i> Salvar Fornecedor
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
