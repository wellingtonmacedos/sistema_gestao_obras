<?php
require_once 'config/config.php';
require_once 'includes/functions.php';
checkLogin();

$msg = '';
$error = '';

// Processar Consumo de Estoque
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['register_consumption'])) {
    if (defined('DEMO_MODE') && DEMO_MODE === true) {
        die("Ação bloqueada na versão demonstrativa.");
    }
    verify_csrf();
    
    $project_id = $_POST['project_id'];
    $item_id = $_POST['item_id'];
    $quantidade = (float) str_replace(['.', ','], ['', '.'], $_POST['quantidade']);
    $valor_total = (float) str_replace(['.', ','], ['', '.'], $_POST['valor_total']);
    
    if ($quantidade <= 0) {
        $error = "Quantidade deve ser maior que zero.";
    } elseif ($valor_total <= 0) {
        $error = "Valor total deve ser maior que zero.";
    } else {
        try {
            $pdo->beginTransaction();
            
            // 1. Verificar Saldo Atual
            $stmt = $pdo->prepare("
                SELECT 
                    SUM(CASE WHEN tipo='ENTRADA' THEN quantidade ELSE -quantidade END) as saldo 
                FROM stock_movements 
                WHERE project_id = ? AND item_id = ?
            ");
            $stmt->execute([$project_id, $item_id]);
            $saldo = (float)$stmt->fetchColumn();
            
            if ($saldo < $quantidade) {
                throw new Exception("Saldo insuficiente no estoque para esta obra. Saldo atual: " . number_format($saldo, 2));
            }
            
            // 2. Inserir Movimento de SAÍDA
            $stmt_mov = $pdo->prepare("INSERT INTO stock_movements (project_id, item_id, quantidade, tipo, origem, valor_unitario) VALUES (?, ?, ?, 'SAIDA', 'Consumo em Obra', ?)");
            // Valor unitário na saída é calculado
            $valor_unitario = $valor_total / $quantidade;
            $stmt_mov->execute([$project_id, $item_id, $quantidade, $valor_unitario]);
            
            // 3. Gerar Lançamento Financeiro (Custo)
            // Buscar nome do item para descrição
            $stmt_item = $pdo->prepare("SELECT nome FROM stock_items WHERE id = ?");
            $stmt_item->execute([$item_id]);
            $item_name = $stmt_item->fetchColumn();
            
            $stmt_trans = $pdo->prepare("
                INSERT INTO project_transactions (
                    project_id, 
                    description, 
                    amount, 
                    classificacao, 
                    categoria, 
                    transaction_date,
                    type,
                    status
                ) 
                VALUES (
                    ?, 
                    ?, 
                    ?, 
                    'CUSTO_DIRETO', 
                    'MATERIAL', 
                    NOW(),
                    'EXPENSE',
                    'PAID'
                )
            ");
            $desc = "Consumo de Estoque - " . $item_name;
            $stmt_trans->execute([$project_id, $desc, $valor_total]);
            
            $pdo->commit();
            $msg = "Consumo registrado com sucesso! Custo alocado na obra.";
            
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Erro ao registrar consumo: " . $e->getMessage();
        }
    }
}

// Buscar Obras
$stmt_projects = $pdo->query("SELECT id, name FROM projects ORDER BY name");
$projects = $stmt_projects->fetchAll();

// Buscar Itens de Estoque (com saldo geral > 0 para simplificar lista, ou filtrar por obra via AJAX depois)
// Por enquanto, listar todos os itens que já tiveram movimentação na obra selecionada?
// Vamos fazer um filtro simples: Carrega todos os itens, mas idealmente deveria filtrar via AJAX.
// Para simplificar (MVP), carrega todos.
$stmt_items = $pdo->query("SELECT * FROM stock_items ORDER BY nome");
$items = $stmt_items->fetchAll();

include 'includes/header.php';
?>

<!-- Sidebar -->
<?php include 'includes/sidebar.php'; ?>

<!-- Page Content -->
<div id="content">
    <?php include 'includes/navbar.php'; ?>

    <div class="container-fluid">
        <h2>Controle de Estoque</h2>
        <p class="text-muted">Registre a saída de materiais do estoque para alocação de custo na obra.</p>

        <?php if ($msg): ?>
            <div class="alert alert-success"><?php echo $msg; ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>

        <div class="card mb-4">
            <div class="card-header bg-primary text-white">Registrar Consumo</div>
            <div class="card-body">
                <form method="POST">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="register_consumption" value="1">
                    
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label>Obra</label>
                            <select name="project_id" id="project_id" class="form-select" required onchange="updateStockBalance()">
                                <option value="">Selecione...</option>
                                <?php foreach ($projects as $p): ?>
                                    <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-4 mb-3">
                            <label>Item</label>
                            <select name="item_id" id="item_id" class="form-select" required onchange="updateStockBalance()">
                                <option value="">Selecione...</option>
                                <?php foreach ($items as $i): ?>
                                    <option value="<?php echo $i['id']; ?>" data-price="<?php echo $i['custo_medio']; ?>">
                                        <?php echo htmlspecialchars($i['nome']); ?> (<?php echo $i['unidade']; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="col-md-4 mb-3">
                            <label>Saldo Disponível na Obra</label>
                            <input type="text" id="stock_balance" class="form-control" readonly value="-">
                            <small class="text-muted">Selecione Obra e Item para ver o saldo.</small>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label>Quantidade a Consumir</label>
                            <input type="text" name="quantidade" id="quantidade" class="form-control money" required placeholder="0,00" oninput="calculateTotal()">
                        </div>
                        
                        <div class="col-md-4 mb-3">
                            <label>Valor Total do Consumo (R$)</label>
                            <input type="text" name="valor_total" id="valor_total" class="form-control money" required placeholder="0,00">
                            <small class="text-muted">Sugerido: Qty * Custo Médio (ajustável)</small>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">Registrar Saída</button>
                </form>
            </div>
        </div>
        
        <!-- Script para Saldo via AJAX (Simulado via PHP reload ou JS simples se possível) -->
        <!-- Como não temos endpoint AJAX pronto, vamos fazer um hack: 
             Carregar saldos de todos os itens/obras em um JSON no footer e filtrar via JS. 
             Isso é pesado se tiver muitos dados, mas para MVP funciona.
        -->
        <?php
        // Pre-fetch balances
        $stmt_bal = $pdo->query("
            SELECT project_id, item_id, 
            SUM(CASE WHEN tipo='ENTRADA' THEN quantidade ELSE -quantidade END) as saldo 
            FROM stock_movements 
            GROUP BY project_id, item_id
        ");
        $balances = $stmt_bal->fetchAll(PDO::FETCH_ASSOC);
        $balances_json = json_encode($balances);
        ?>
        
        <script>
            const stockBalances = <?php echo $balances_json; ?>;
            
            function updateStockBalance() {
                const projectId = document.getElementById('project_id').value;
                const itemId = document.getElementById('item_id').value;
                const balanceInput = document.getElementById('stock_balance');
                
                if (projectId && itemId) {
                    const record = stockBalances.find(b => b.project_id == projectId && b.item_id == itemId);
                    if (record) {
                        balanceInput.value = parseFloat(record.saldo).toLocaleString('pt-BR', {minimumFractionDigits: 2});
                    } else {
                        balanceInput.value = '0,00';
                    }
                } else {
                    balanceInput.value = '-';
                }
            }
            
            function calculateTotal() {
                // Simplificação: não temos o custo médio exato aqui no JS facilmente sem passar no data-attribute
                // O select de item tem data-price com custo_medio (da tabela stock_items, global)
                // Mas o custo real pode variar por obra.
                // Vamos usar o custo médio global como sugestão
                const itemSelect = document.getElementById('item_id');
                const selectedOption = itemSelect.options[itemSelect.selectedIndex];
                const avgCost = parseFloat(selectedOption.getAttribute('data-price')) || 0;
                
                const qtyStr = document.getElementById('quantidade').value;
                const qty = parseFloat(qtyStr.replace(/\./g, '').replace(',', '.')) || 0;
                
                if (avgCost > 0) {
                    const total = qty * avgCost;
                    document.getElementById('valor_total').value = total.toLocaleString('pt-BR', {minimumFractionDigits: 2});
                }
            }
        </script>


    </div>
</div>

<?php include 'includes/footer.php'; ?>
