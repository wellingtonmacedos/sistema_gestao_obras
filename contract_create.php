<?php
require_once 'config/config.php';
require_once 'includes/functions.php';
checkLogin();

// Processar formulário
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['create_contract'])) {
    if (defined('DEMO_MODE') && DEMO_MODE === true) {
        die("Ação bloqueada na versão demonstrativa.");
    }
    verify_csrf();

    $project_id = $_POST['project_id'];
    $cliente_nome = cleanString($_POST['cliente_nome']);
    $objeto = cleanString($_POST['objeto']);
    $valor_total = (float) str_replace(['.', ','], ['', '.'], $_POST['valor_total']);
    $data_inicio = $_POST['data_inicio'];
    $data_fim = $_POST['data_fim'];

    try {
        $stmt = $pdo->prepare("INSERT INTO contracts (project_id, cliente_nome, objeto, valor_total, data_inicio, data_fim) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$project_id, $cliente_nome, $objeto, $valor_total, $data_inicio, $data_fim]);
        
        $contract_id = $pdo->lastInsertId();
        
        // Redirecionar para cadastro de etapas
        header("Location: contract_view.php?id=$contract_id&tab=stages&msg=created");
        exit;
    } catch (PDOException $e) {
        $error = "Erro ao criar contrato: " . $e->getMessage();
    }
}

// Buscar projetos para o select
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
            <h2>Novo Contrato</h2>
            <a href="contracts.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Voltar</a>
        </div>

        <?php if (isset($error)): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>

        <div class="card">
            <div class="card-body">
                <form method="POST">
                    <?php echo csrf_field(); ?>
                    
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Obra Vinculada *</label>
                            <select name="project_id" class="form-select" required>
                                <option value="">Selecione a Obra...</option>
                                <?php foreach ($projects as $p): ?>
                                    <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Nome do Cliente *</label>
                            <input type="text" name="cliente_nome" class="form-control" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Objeto do Contrato</label>
                        <textarea name="objeto" class="form-control" rows="3"></textarea>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-4">
                            <label class="form-label">Valor Total (R$) *</label>
                            <input type="text" name="valor_total" class="form-control money" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Data Início</label>
                            <input type="date" name="data_inicio" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Data Fim</label>
                            <input type="date" name="data_fim" class="form-control">
                        </div>
                    </div>

                    <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                        <button type="submit" name="create_contract" class="btn btn-primary btn-lg">
                            <i class="fas fa-save"></i> Salvar e Definir Etapas
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>

<script>
    $(document).ready(function(){
        $('.money').mask('#.##0,00', {reverse: true});
    });
</script>
