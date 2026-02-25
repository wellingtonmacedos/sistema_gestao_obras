<?php
require_once 'config/config.php';
require_once 'includes/functions.php';
checkLogin();

// Processar formulário
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['create_request'])) {
    if (defined('DEMO_MODE') && DEMO_MODE === true) {
        die("Ação bloqueada na versão demonstrativa.");
    }
    verify_csrf();

    $project_id = $_POST['project_id'];
    $solicitante = cleanString($_POST['solicitante']);
    $descricao = cleanString($_POST['descricao']);
    $prioridade = $_POST['prioridade'];
    $valor_estimado = (float) str_replace(['.', ','], ['', '.'], $_POST['valor_estimado']);

    // Itens
    $items_desc = $_POST['item_descricao'];
    $items_qtd = $_POST['item_quantidade'];
    $items_valor = $_POST['item_valor'];

    try {
        $pdo->beginTransaction();

        // Criar Solicitação
        $stmt = $pdo->prepare("INSERT INTO purchase_requests (project_id, solicitante, descricao, valor_estimado, prioridade, status) VALUES (?, ?, ?, ?, ?, 'PENDENTE')");
        $stmt->execute([$project_id, $solicitante, $descricao, $valor_estimado, $prioridade]);
        $request_id = $pdo->lastInsertId();

        // Criar Itens
        $stmt_item = $pdo->prepare("INSERT INTO purchase_request_items (request_id, descricao, quantidade, valor_unitario, total) VALUES (?, ?, ?, ?, ?)");
        
        for ($i = 0; $i < count($items_desc); $i++) {
            if (!empty($items_desc[$i])) {
                $qtd = (float) str_replace(',', '.', $items_qtd[$i]);
                $val = (float) str_replace(['.', ','], ['', '.'], $items_valor[$i]);
                $total = $qtd * $val;
                
                $stmt_item->execute([$request_id, $items_desc[$i], $qtd, $val, $total]);
            }
        }

        $pdo->commit();
        
        header("Location: purchase_requests.php?msg=created");
        exit;
    } catch (PDOException $e) {
        $pdo->rollBack();
        $error = "Erro ao criar solicitação: " . $e->getMessage();
    }
}

// Buscar projetos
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
            <h2>Nova Solicitação de Compra</h2>
            <a href="purchase_requests.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Voltar</a>
        </div>

        <?php if (isset($error)): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>

        <form method="POST" id="purchaseForm">
            <?php echo csrf_field(); ?>
            
            <div class="card mb-4">
                <div class="card-header bg-primary text-white">Dados Gerais</div>
                <div class="card-body">
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Obra *</label>
                            <select name="project_id" class="form-select" required>
                                <option value="">Selecione a Obra...</option>
                                <?php foreach ($projects as $p): ?>
                                    <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Solicitante *</label>
                            <input type="text" name="solicitante" class="form-control" required value="<?php echo $_SESSION['user_name'] ?? ''; ?>">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Descrição Geral / Justificativa *</label>
                        <textarea name="descricao" class="form-control" rows="2" required></textarea>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-4">
                            <label class="form-label">Prioridade</label>
                            <select name="prioridade" class="form-select">
                                <option value="BAIXA">Baixa</option>
                                <option value="MEDIA" selected>Média</option>
                                <option value="ALTA">Alta</option>
                                <option value="URGENTE">URGENTE</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Valor Estimado Total (R$)</label>
                            <input type="text" name="valor_estimado" id="total_estimado" class="form-control money" readonly>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-4">
                <div class="card-header bg-secondary text-white d-flex justify-content-between align-items-center">
                    <span>Itens da Solicitação</span>
                    <button type="button" class="btn btn-sm btn-light" id="add-item"><i class="fas fa-plus"></i> Adicionar Item</button>
                </div>
                <div class="card-body">
                    <table class="table table-bordered" id="items-table">
                        <thead>
                            <tr>
                                <th>Descrição do Item</th>
                                <th width="15%">Qtd.</th>
                                <th width="20%">Valor Unit. (R$)</th>
                                <th width="20%">Total (R$)</th>
                                <th width="5%"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><input type="text" name="item_descricao[]" class="form-control" required></td>
                                <td><input type="number" name="item_quantidade[]" class="form-control qtd" step="0.01" min="0.01" required></td>
                                <td><input type="text" name="item_valor[]" class="form-control money val" required></td>
                                <td><input type="text" class="form-control total-item" readonly></td>
                                <td><button type="button" class="btn btn-danger btn-sm remove-item"><i class="fas fa-trash"></i></button></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                <button type="submit" name="create_request" class="btn btn-success btn-lg">
                    <i class="fas fa-paper-plane"></i> Enviar Solicitação
                </button>
            </div>
        </form>
    </div>
</div>

<?php include 'includes/footer.php'; ?>

<script>
    $(document).ready(function(){
        function updateMasks() {
            $('.money').mask('#.##0,00', {reverse: true});
        }
        updateMasks();

        function calculateTotal() {
            let grandTotal = 0;
            $('#items-table tbody tr').each(function() {
                let qtd = parseFloat($(this).find('.qtd').val()) || 0;
                let valStr = $(this).find('.val').val() || '0';
                let val = parseFloat(valStr.replace(/\./g, '').replace(',', '.'));
                
                let total = qtd * val;
                $(this).find('.total-item').val(total.toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2}));
                grandTotal += total;
            });
            $('#total_estimado').val(grandTotal.toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2}));
        }

        $(document).on('input', '.qtd, .val', function() {
            calculateTotal();
        });

        $('#add-item').click(function() {
            let row = `<tr>
                <td><input type="text" name="item_descricao[]" class="form-control" required></td>
                <td><input type="number" name="item_quantidade[]" class="form-control qtd" step="0.01" min="0.01" required></td>
                <td><input type="text" name="item_valor[]" class="form-control money val" required></td>
                <td><input type="text" class="form-control total-item" readonly></td>
                <td><button type="button" class="btn btn-danger btn-sm remove-item"><i class="fas fa-trash"></i></button></td>
            </tr>`;
            $('#items-table tbody').append(row);
            updateMasks();
        });

        $(document).on('click', '.remove-item', function() {
            if ($('#items-table tbody tr').length > 1) {
                $(this).closest('tr').remove();
                calculateTotal();
            }
        });
    });
</script>
