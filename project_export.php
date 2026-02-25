<?php
require_once 'config/config.php';
require_once 'includes/functions.php';

checkLogin();

$id = $_GET['id'] ?? 0;
$stmt = $pdo->prepare("SELECT * FROM projects WHERE id = ?");
$stmt->execute([$id]);
$project = $stmt->fetch();

if (!$project) {
    die("Obra não encontrada.");
}

// Buscar transações
$stmt = $pdo->prepare("SELECT * FROM project_transactions WHERE project_id = ? ORDER BY transaction_date ASC");
$stmt->execute([$id]);
$transactions = $stmt->fetchAll();

// Calcular Totais
$total_income = 0;
$total_expenses = 0;
foreach ($transactions as $t) {
    if ($t['type'] == 'income') $total_income += $t['amount'];
    else $total_expenses += $t['amount'];
}
$balance = $total_income - $total_expenses;
$budget_balance = $project['budget'] - $total_expenses;

// Dados ERP (v3.0)
$dre = calculateDRE($id);
$cashflow = calculateCashflow(30, $id);

// Dados de Contratos (v3.5 ERP)
$stmt = $pdo->prepare("SELECT c.*, 
                       (SELECT COALESCE(SUM(valor_medido),0) FROM contract_measurements WHERE contract_id = c.id AND status = 'APROVADA') as total_medido 
                       FROM contracts c WHERE c.project_id = ?");
$stmt->execute([$id]);
$contracts = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Dados de Compras (v4.0 ERP)
$stmt = $pdo->prepare("SELECT COUNT(*) as qtd, COALESCE(SUM(valor_total),0) as total FROM purchase_orders WHERE project_id = ? AND status != 'CANCELADA'");
$stmt->execute([$id]);
$purchases_summary = $stmt->fetch(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("SELECT COALESCE(s.razao_social, po.fornecedor) as fornecedor, COUNT(*) as qtd, SUM(po.valor_total) as total 
                       FROM purchase_orders po 
                       LEFT JOIN suppliers s ON po.supplier_id = s.id 
                       WHERE po.project_id = ? AND po.status != 'CANCELADA' 
                       GROUP BY fornecedor 
                       ORDER BY total DESC LIMIT 5");
$stmt->execute([$id]);
$top_suppliers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Estatísticas de Fornecedores (v4.5)
$stmt = $pdo->prepare("SELECT AVG(nota) as media, AVG(prazo) as prazo, AVG(qualidade) as qualidade 
                       FROM supplier_evaluations e 
                       JOIN purchase_orders po ON e.order_id = po.id 
                       WHERE po.project_id = ?");
$stmt->execute([$id]);
$supplier_stats = $stmt->fetch(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <title>Relatório Executivo - <?php echo htmlspecialchars($project['name']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #fff;
            color: #333;
        }
        .header {
            border-bottom: 2px solid #000;
            padding-bottom: 20px;
            margin-bottom: 30px;
        }
        .company-logo {
            font-size: 24px;
            font-weight: bold;
            text-transform: uppercase;
        }
        .report-title {
            text-align: right;
        }
        .section-title {
            background-color: #f8f9fa;
            padding: 10px;
            border-left: 5px solid #0d6efd;
            margin-top: 30px;
            margin-bottom: 15px;
            font-weight: bold;
        }
        .kpi-box {
            border: 1px solid #dee2e6;
            padding: 15px;
            text-align: center;
            border-radius: 5px;
            background: #f8f9fa;
        }
        .kpi-value {
            font-size: 1.2em;
            font-weight: bold;
            margin-top: 5px;
        }
        .signature-line {
            border-top: 1px solid #000;
            width: 200px;
            margin-top: 80px;
            text-align: center;
            padding-top: 5px;
        }
        @media print {
            .no-print {
                display: none !important;
            }
            body {
                padding: 0;
            }
            .container {
                max-width: 100%;
            }
            a {
                text-decoration: none;
                color: #000;
            }
        }
    </style>
</head>
<body class="p-4">

    <div class="container">
        <!-- Actions -->
        <div class="no-print mb-4 text-end">
            <button onclick="window.print()" class="btn btn-primary"><i class="fas fa-print"></i> Imprimir / Salvar PDF</button>
            <button onclick="window.close()" class="btn btn-secondary">Fechar</button>
        </div>

        <!-- Header -->
        <div class="header d-flex justify-content-between align-items-center">
            <div class="company-logo">
                CONSTRUTORA EXEMPLO
                <div style="font-size: 12px; font-weight: normal; margin-top: 5px;">Sistema de Gestão de Obras</div>
            </div>
            <div class="report-title">
                <h3>RELATÓRIO EXECUTIVO</h3>
                <small>Gerado em: <?php echo date('d/m/Y H:i'); ?></small>
            </div>
        </div>

        <!-- Project Info -->
        <div class="row mb-4">
            <div class="col-md-6">
                <h4><?php echo htmlspecialchars($project['name']); ?></h4>
                <p><strong>Código:</strong> <?php echo htmlspecialchars($project['project_code'] ?? '-'); ?></p>
                <p><strong>Centro de Custo:</strong> <?php echo htmlspecialchars($project['cost_center'] ?? '-'); ?></p>
            </div>
            <div class="col-md-6 text-end">
                <p><strong>Gerente:</strong> <?php echo htmlspecialchars($project['manager_name'] ?? '-'); ?></p>
                <p><strong>Período:</strong> <?php echo formatDate($project['start_date']); ?> a <?php echo formatDate($project['expected_end_date']); ?></p>
                <p><strong>Status:</strong> <?php echo getStatusBadge($project['status']); ?></p>
            </div>
        </div>

        <!-- Financial Summary -->
        <h5 class="section-title">RESUMO FINANCEIRO</h5>
        <div class="row mb-4">
            <div class="col-3">
                <div class="kpi-box">
                    <small>ORÇAMENTO TOTAL</small>
                    <div class="kpi-value"><?php echo formatCurrency($project['budget']); ?></div>
                </div>
            </div>
            <div class="col-3">
                <div class="kpi-box">
                    <small>TOTAL DESPESAS</small>
                    <div class="kpi-value text-danger"><?php echo formatCurrency($total_expenses); ?></div>
                </div>
            </div>
            <div class="col-3">
                <div class="kpi-box">
                    <small>SALDO ORÇAMENTO</small>
                    <div class="kpi-value <?php echo $budget_balance >= 0 ? 'text-success' : 'text-danger'; ?>">
                        <?php echo formatCurrency($budget_balance); ?>
                    </div>
                </div>
            </div>
            <div class="col-3">
                <div class="kpi-box">
                    <small>MARGEM PREVISTA</small>
                    <div class="kpi-value text-primary"><?php echo formatCurrency($project['expected_profit_margin']); ?></div>
                </div>
            </div>
        </div>

        <!-- DRE ERP (v3.0) -->
        <h5 class="section-title">DEMONSTRATIVO DE RESULTADO DO EXERCÍCIO (DRE)</h5>
        <table class="table table-bordered table-striped mb-4">
            <tbody>
                <tr>
                    <td width="70%"><strong>RECEITA BRUTA</strong></td>
                    <td width="30%" class="text-end text-success"><?php echo formatCurrency($dre['gross_revenue']); ?></td>
                </tr>
                <tr>
                    <td>(-) Custos Diretos</td>
                    <td class="text-end text-danger"><?php echo formatCurrency($dre['direct_costs']); ?></td>
                </tr>
                <tr>
                    <td>(-) Custos Indiretos</td>
                    <td class="text-end text-danger"><?php echo formatCurrency($dre['indirect_costs']); ?></td>
                </tr>
                <tr class="table-dark text-white">
                    <td><strong>(=) LUCRO OPERACIONAL</strong></td>
                    <td class="text-end"><strong><?php echo formatCurrency($dre['gross_profit']); ?></strong></td>
                </tr>
                <tr>
                    <td><strong>MARGEM (%)</strong></td>
                    <td class="text-end"><strong><?php echo formatPercent($dre['margin_percent']); ?></strong></td>
                </tr>
            </tbody>
        </table>

        <!-- Cash Flow Forecast (v3.0) -->
        <h5 class="section-title">PREVISÃO DE FLUXO DE CAIXA (Próximos 30 Dias)</h5>
        <div class="row mb-4">
            <div class="col-4">
                <div class="kpi-box">
                    <small>ENTRADAS PREVISTAS</small>
                    <div class="kpi-value text-success"><?php echo formatCurrency($cashflow['expected_income']); ?></div>
                </div>
            </div>
            <div class="col-4">
                <div class="kpi-box">
                    <small>SAÍDAS PREVISTAS</small>
                    <div class="kpi-value text-danger"><?php echo formatCurrency($cashflow['expected_expense']); ?></div>
                </div>
            </div>
            <div class="col-4">
                <div class="kpi-box">
                    <small>SALDO PROJETADO</small>
                    <div class="kpi-value <?php echo $cashflow['projected_balance'] >= 0 ? 'text-primary' : 'text-danger'; ?>">
                        <?php echo formatCurrency($cashflow['projected_balance']); ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Progress -->
        <h5 class="section-title">EVOLUÇÃO FÍSICA</h5>
        <div class="mb-4">
            <p><strong>Percentual de Conclusão:</strong> <?php echo $project['completion_percentage']; ?>%</p>
            <div class="progress" style="height: 20px; border: 1px solid #ccc;">
                <div class="progress-bar bg-success" role="progressbar" style="width: <?php echo $project['completion_percentage']; ?>%;"></div>
            </div>
        </div>

        <!-- Contracts (v3.5 ERP) -->
        <?php if (!empty($contracts)): ?>
        <h5 class="section-title">RESUMO DE CONTRATOS E MEDIÇÕES</h5>
        <table class="table table-bordered table-sm mb-4">
            <thead>
                <tr class="table-light">
                    <th>Cliente</th>
                    <th>Objeto</th>
                    <th class="text-end">Valor Contrato</th>
                    <th class="text-end">Total Medido</th>
                    <th class="text-end">Saldo</th>
                    <th class="text-center">% Exec.</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($contracts as $c): ?>
                <?php 
                    $saldo = $c['valor_total'] - $c['total_medido'];
                    $perc = ($c['valor_total'] > 0) ? ($c['total_medido'] / $c['valor_total']) * 100 : 0;
                ?>
                <tr>
                    <td><?php echo htmlspecialchars($c['cliente_nome']); ?></td>
                    <td><?php echo htmlspecialchars($c['objeto']); ?></td>
                    <td class="text-end"><?php echo formatCurrency($c['valor_total']); ?></td>
                    <td class="text-end text-success"><?php echo formatCurrency($c['total_medido']); ?></td>
                    <td class="text-end"><?php echo formatCurrency($saldo); ?></td>
                    <td class="text-center"><?php echo number_format($perc, 1, ',', '.'); ?>%</td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>

        <!-- Purchases (v4.0 ERP) -->
        <h5 class="section-title">RESUMO DE COMPRAS</h5>
        <div class="row mb-4">
            <div class="col-md-4 text-center">
                <h6>Total em Compras</h6>
                <div class="kpi-box">
                    <div class="kpi-value"><?php echo formatCurrency($purchases_summary['total']); ?></div>
                    <small>(<?php echo $purchases_summary['qtd']; ?> Pedidos)</small>
                </div>
            </div>
            <div class="col-md-4 text-center">
                <h6>Avaliação Média (Fornecedores)</h6>
                <div class="kpi-box">
                    <div class="kpi-value"><?php echo number_format($supplier_stats['media'] ?? 0, 1); ?> / 5.0</div>
                    <small>
                        Prazo: <?php echo number_format($supplier_stats['prazo'] ?? 0, 1); ?> | 
                        Qualidade: <?php echo number_format($supplier_stats['qualidade'] ?? 0, 1); ?>
                    </small>
                </div>
            </div>
            <div class="col-md-4">
                <h6>Top 5 Fornecedores</h6>
                <table class="table table-sm table-striped" style="font-size: 0.8em;">
                    <thead>
                        <tr>
                            <th>Fornecedor</th>
                            <th class="text-end">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($top_suppliers as $s): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($s['fornecedor']); ?></td>
                            <td class="text-end"><?php echo formatCurrency($s['total']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($top_suppliers)): ?>
                        <tr><td colspan="2" class="text-center text-muted">Nenhuma compra.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Transactions -->
        <h5 class="section-title">DETALHAMENTO DE TRANSAÇÕES</h5>
        <table class="table table-bordered table-sm">
            <thead>
                <tr class="table-light">
                    <th>Data</th>
                    <th>Tipo</th>
                    <th>Categoria</th>
                    <th>Descrição</th>
                    <th class="text-end">Valor</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($transactions) > 0): ?>
                    <?php foreach ($transactions as $t): ?>
                    <tr>
                        <td><?php echo formatDate($t['transaction_date']); ?></td>
                        <td><?php echo $t['type'] == 'income' ? 'Receita' : 'Despesa'; ?></td>
                        <td><?php echo htmlspecialchars($t['category'] ?? '-'); ?></td>
                        <td><?php echo htmlspecialchars($t['description']); ?></td>
                        <td class="text-end <?php echo $t['type'] == 'income' ? 'text-success' : 'text-danger'; ?>">
                            <?php echo formatCurrency($t['amount']); ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" class="text-center">Nenhuma transação registrada.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Signatures -->
        <div class="row mt-5">
            <div class="col-6 text-center">
                <div class="signature-line">
                    <?php echo htmlspecialchars($project['manager_name'] ?? 'Gerente'); ?><br>
                    <small>Gerente Responsável</small>
                </div>
            </div>
            <div class="col-6 text-center">
                <div class="signature-line">
                    Diretoria<br>
                    <small>Aprovação Executiva</small>
                </div>
            </div>
        </div>

    </div>

    <script>
        // Auto print on load (optional, maybe better to let user click)
        // window.onload = function() { window.print(); }
    </script>
</body>
</html>
