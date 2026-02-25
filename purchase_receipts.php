<?php
require_once 'config/config.php';
require_once 'includes/functions.php';
checkLogin();

$order_id = $_GET['order_id'] ?? 0;
$msg = '';
$error = '';

// Buscar Ordem de Compra
$stmt = $pdo->prepare("SELECT o.*, p.name as project_name 
                       FROM purchase_orders o 
                       JOIN projects p ON o.project_id = p.id 
                       WHERE o.id = ?");
$stmt->execute([$order_id]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    header('Location: purchase_orders.php');
    exit;
}

// Buscar Recebimentos Anteriores
$stmt_receipts = $pdo->prepare("SELECT * FROM purchase_receipts WHERE order_id = ? ORDER BY created_at DESC");
$stmt_receipts->execute([$order_id]);
$receipts = $stmt_receipts->fetchAll(PDO::FETCH_ASSOC);

// Buscar Itens da OC
$stmt_items = $pdo->prepare("SELECT * FROM purchase_order_items WHERE order_id = ?");
$stmt_items->execute([$order_id]);
$order_items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);

$total_recebido = 0;
foreach ($receipts as $r) {
    if ($r['status'] == 'FINALIZADO') {
        $total_recebido += $r['valor_recebido'];
    }
}
$saldo_restante = $order['valor_total'] - $total_recebido;

// Processar Novo Recebimento
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['new_receipt'])) {
    verify_csrf();
    
    $valor_recebimento = (float) str_replace(['.', ','], ['', '.'], $_POST['valor_recebido']);
    $data_recebimento = $_POST['data_recebimento'];

    if ($valor_recebimento > $saldo_restante) {
        $error = "Valor do recebimento não pode ser maior que o saldo restante da OC.";
    } else {
        try {
            $pdo->beginTransaction();

            // Criar registro de recebimento
            $stmt = $pdo->prepare("INSERT INTO purchase_receipts (order_id, valor_recebido, data_recebimento, status) VALUES (?, ?, ?, 'PENDENTE')");
            $stmt->execute([$order_id, $valor_recebimento, $data_recebimento]);
            $receipt_id = $pdo->lastInsertId();

            $pdo->commit();
            $msg = "Recebimento registrado com sucesso! Confirme para integrar ao financeiro.";
            
            // Refresh list
            header("Location: purchase_receipts.php?order_id=$order_id&msg=registered");
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Erro ao registrar recebimento: " . $e->getMessage();
        }
    }
}

// Finalizar Recebimento (Integração Financeira)
if (isset($_POST['finalize_receipt'])) {
    verify_csrf();
    $receipt_id = $_POST['receipt_id'];

    try {
        $pdo->beginTransaction();

        // Buscar dados do recebimento
        $stmt_r = $pdo->prepare("SELECT * FROM purchase_receipts WHERE id = ?");
        $stmt_r->execute([$receipt_id]);
        $receipt = $stmt_r->fetch(PDO::FETCH_ASSOC);

        if ($receipt && $receipt['status'] == 'PENDENTE') {
            // 1. Atualizar Status do Recebimento
            $pdo->prepare("UPDATE purchase_receipts SET status = 'FINALIZADO' WHERE id = ?")->execute([$receipt_id]);

            // 2. Lançar no Financeiro (Transação) - CUSTO DIRETO
            $stmt_trans = $pdo->prepare("INSERT INTO project_transactions (project_id, type, category, amount, description, date, status) VALUES (?, 'EXPENSE', 'CUSTO_DIRETO', ?, ?, ?, 'PAID')");
            $desc = "Recebimento OC #$order_id - Fornecedor: " . $order['fornecedor'];
            $stmt_trans->execute([$order['project_id'], $receipt['valor_recebido'], $desc, $receipt['data_recebimento']]);

            // 3. Atualizar Fluxo de Caixa (SAIDA REALIZADO)
            $stmt_cash = $pdo->prepare("INSERT INTO cashflow_forecast (project_id, type, category, amount, description, due_date, status) VALUES (?, 'OUTFLOW', 'REALIZADO', ?, ?, ?, 'PAID')");
            $stmt_cash->execute([$order['project_id'], $receipt['valor_recebido'], $desc, $receipt['data_recebimento']]);

            // 4. Integração com Estoque (v5.2 ERP)
            // Se o recebimento cobre o saldo restante, assumimos que TODOS os itens pendentes chegaram.
            // Para simplificar na v5.2, vamos registrar a entrada PROPORCIONAL ou TOTAL dos itens.
            // A lógica "Operacional" pede entrada de itens.
            // Vamos iterar sobre os itens da OC e dar entrada no estoque.
            // CUIDADO: Se for recebimento parcial de VALOR, não sabemos quais itens chegaram.
            // Assunção v5.2: Se status vira CONCLUIDA, entrar com tudo que falta.
            // Se for parcial, vamos entrar com itens proporcionalmente? Não, muito complexo sem interface de check de itens.
            // DECISÃO: Entrar com itens no estoque APENAS quando a OC for CONCLUÍDA (Recebimento Total).
            
            $new_total_recebido = $total_recebido + $receipt['valor_recebido'];
            $is_completed = ($new_total_recebido >= $order['valor_total']);

            if ($is_completed) {
                $pdo->prepare("UPDATE purchase_orders SET status = 'CONCLUIDA' WHERE id = ?")->execute([$order_id]);

                // Registrar entrada de estoque para CADA item da OC
                $stmt_items = $pdo->prepare("SELECT * FROM purchase_order_items WHERE order_id = ?");
                $stmt_items->execute([$order_id]);
                $items = $stmt_items->fetchAll(PDO::FETCH_ASSOC);

                foreach ($items as $item) {
                    // 1. Verificar/Criar Item de Estoque
                    // Tenta achar pelo nome exato
                    $stmt_stock = $pdo->prepare("SELECT id FROM stock_items WHERE nome = ? LIMIT 1");
                    $stmt_stock->execute([$item['descricao']]);
                    $stock_item_id = $stmt_stock->fetchColumn();

                    if (!$stock_item_id) {
                        $stmt_create = $pdo->prepare("INSERT INTO stock_items (nome, unidade, custo_medio) VALUES (?, 'UN', ?)");
                        $stmt_create->execute([$item['descricao'], $item['valor_unitario']]);
                        $stock_item_id = $pdo->lastInsertId();
                    }

                    // 2. Registrar Movimento de Entrada
                    $stmt_mov = $pdo->prepare("INSERT INTO stock_movements (project_id, item_id, quantidade, tipo, origem, valor_unitario) VALUES (?, ?, ?, 'ENTRADA', ?, ?)");
                    $origem = "OC #$order_id";
                    $stmt_mov->execute([$order['project_id'], $stock_item_id, $item['quantidade'], $origem, $item['valor_unitario']]);
                }

            } else {
                $pdo->prepare("UPDATE purchase_orders SET status = 'PARCIAL' WHERE id = ?")->execute([$order_id]);
            }

            $pdo->commit();
            $msg = "Recebimento finalizado e integrado ao financeiro!";
            header("Location: purchase_receipts.php?order_id=$order_id&msg=integrated");
            exit;
        }
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "Erro na integração financeira: " . $e->getMessage();
    }
}

// Avaliação do Fornecedor
$evaluation = null;
if (!empty($order['supplier_id'])) {
    $stmt_eval = $pdo->prepare("SELECT * FROM supplier_evaluations WHERE order_id = ?");
    $stmt_eval->execute([$order_id]);
    $evaluation = $stmt_eval->fetch(PDO::FETCH_ASSOC);

    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_evaluation'])) {
        verify_csrf();
        try {
            $nota = (int) $_POST['nota'];
            $prazo = (int) $_POST['prazo'];
            $qualidade = (int) $_POST['qualidade'];
            $observacao = cleanString($_POST['observacao']);

            $stmt = $pdo->prepare("INSERT INTO supplier_evaluations (supplier_id, order_id, nota, prazo, qualidade, observacao) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$order['supplier_id'], $order_id, $nota, $prazo, $qualidade, $observacao]);
            
            header("Location: purchase_receipts.php?order_id=$order_id&msg=evaluated");
            exit;
        } catch (Exception $e) {
            $error = "Erro ao salvar avaliação: " . $e->getMessage();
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
            <h2>Recebimento de Compras - OC #<?php echo $order_id; ?></h2>
            <a href="purchase_orders.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Voltar</a>
        </div>

        <?php if (isset($_GET['msg'])): ?>
            <?php if ($_GET['msg'] == 'registered'): ?>
                <div class="alert alert-success">Recebimento registrado! Confirme abaixo para integrar.</div>
            <?php elseif ($_GET['msg'] == 'integrated'): ?>
                <div class="alert alert-success">Recebimento integrado ao financeiro com sucesso!</div>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>

        <div class="row">
            <div class="col-md-4">
                <div class="card mb-4">
                    <div class="card-header bg-primary text-white">Resumo da OC</div>
                    <div class="card-body">
                        <p><strong>Obra:</strong> <?php echo htmlspecialchars($order['project_name']); ?></p>
                        <p><strong>Fornecedor:</strong> <?php echo htmlspecialchars($order['fornecedor']); ?></p>
                        <p><strong>Valor Total:</strong> <?php echo formatCurrency($order['valor_total']); ?></p>
                        <p><strong>Total Recebido:</strong> <?php echo formatCurrency($total_recebido); ?></p>
                        <hr>
                        <h4 class="text-end text-primary">Saldo: <?php echo formatCurrency($saldo_restante); ?></h4>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header bg-secondary text-white">Itens da Compra</div>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($order_items as $item): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <small><?php echo htmlspecialchars($item['descricao']); ?></small><br>
                                    <span class="text-muted" style="font-size: 0.8em;"><?php echo $item['quantidade']; ?> x <?php echo formatCurrency($item['valor_unitario']); ?></span>
                                </div>
                                <span><?php echo formatCurrency($item['total']); ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <?php if ($order['status'] != 'CONCLUIDA' && $order['status'] != 'CANCELADA'): ?>
                <div class="card">
                    <div class="card-header bg-success text-white">Novo Recebimento</div>
                    <div class="card-body">
                        <form method="POST">
                            <?php echo csrf_field(); ?>
                            <div class="mb-3">
                                <label class="form-label">Data do Recebimento</label>
                                <input type="date" name="data_recebimento" class="form-control" required value="<?php echo date('Y-m-d'); ?>">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Valor (R$)</label>
                                <input type="text" name="valor_recebido" class="form-control money" required>
                            </div>
                            <button type="submit" name="new_receipt" class="btn btn-success w-100">Registrar Recebimento</button>
                        </form>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">Histórico de Recebimentos</div>
                    <div class="card-body table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Data</th>
                                    <th>Valor</th>
                                    <th>Status</th>
                                    <th>Ação</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($receipts as $r): ?>
                                    <tr>
                                        <td><?php echo $r['id']; ?></td>
                                        <td><?php echo date('d/m/Y', strtotime($r['data_recebimento'])); ?></td>
                                        <td><?php echo formatCurrency($r['valor_recebido']); ?></td>
                                        <td>
                                            <?php if ($r['status'] == 'PENDENTE'): ?>
                                                <span class="badge bg-warning text-dark">Pendente Integração</span>
                                            <?php else: ?>
                                                <span class="badge bg-success">Finalizado</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($r['status'] == 'PENDENTE'): ?>
                                                <form method="POST" onsubmit="return confirm('Confirmar integração financeira? Isso lançará um custo no projeto.');">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="receipt_id" value="<?php echo $r['id']; ?>">
                                                    <button type="submit" name="finalize_receipt" class="btn btn-sm btn-primary">
                                                        <i class="fas fa-check-double"></i> Integrar
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <button class="btn btn-sm btn-secondary" disabled><i class="fas fa-check"></i> OK</button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <?php if ($order['status'] == 'CONCLUIDA' && !empty($order['supplier_id'])): ?>
                <div class="card mt-4">
                    <div class="card-header bg-warning text-dark">
                        <i class="fas fa-star"></i> Avaliação do Fornecedor
                    </div>
                    <div class="card-body">
                        <?php if ($evaluation): ?>
                            <div class="alert alert-success"><i class="fas fa-check-circle"></i> Fornecedor Avaliado!</div>
                            <div class="row text-center">
                                <div class="col-md-4">
                                    <h1><?php echo $evaluation['nota']; ?>/5</h1>
                                    <small class="text-muted">Nota Geral</small>
                                </div>
                                <div class="col-md-4">
                                    <h4><?php echo $evaluation['prazo']; ?>/5</h4>
                                    <small class="text-muted">Prazo</small>
                                </div>
                                <div class="col-md-4">
                                    <h4><?php echo $evaluation['qualidade']; ?>/5</h4>
                                    <small class="text-muted">Qualidade</small>
                                </div>
                            </div>
                            <?php if ($evaluation['observacao']): ?>
                                <hr>
                                <p class="mb-0"><strong>Observação:</strong> <?php echo nl2br(htmlspecialchars($evaluation['observacao'])); ?></p>
                            <?php endif; ?>
                        <?php else: ?>
                            <form method="POST">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="submit_evaluation" value="1">
                                <div class="row mb-3">
                                    <div class="col-md-4">
                                        <label class="form-label">Nota Geral (1-5)</label>
                                        <select name="nota" class="form-select" required>
                                            <option value="5">5 - Excelente</option>
                                            <option value="4">4 - Muito Bom</option>
                                            <option value="3">3 - Bom</option>
                                            <option value="2">2 - Regular</option>
                                            <option value="1">1 - Ruim</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Prazo</label>
                                        <select name="prazo" class="form-select" required>
                                            <option value="5">5 - No Prazo/Antecipado</option>
                                            <option value="4">4 - Atraso Leve</option>
                                            <option value="3">3 - Atraso Aceitável</option>
                                            <option value="2">2 - Atraso Grave</option>
                                            <option value="1">1 - Não Entregue</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Qualidade</label>
                                        <select name="qualidade" class="form-select" required>
                                            <option value="5">5 - Perfeita</option>
                                            <option value="4">4 - Boa</option>
                                            <option value="3">3 - Aceitável</option>
                                            <option value="2">2 - Com Defeitos</option>
                                            <option value="1">1 - Ruim</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Observações</label>
                                    <textarea name="observacao" class="form-control" rows="2"></textarea>
                                </div>
                                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Salvar Avaliação</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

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
