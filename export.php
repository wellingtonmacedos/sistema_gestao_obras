<?php
require_once 'config/config.php';
require_once 'includes/functions.php';

checkLogin();
checkPermission(['admin', 'manager']);

// Carregar Configurações da Empresa
$stmt = $pdo->query("SELECT * FROM settings LIMIT 1");
$settings = $stmt->fetch();
$company_name = $settings['company_name'] ?? SITE_NAME;
$company_logo = $settings['company_logo'] ?? '';
$company_address = $settings['company_address'] ?? '';
$company_cnpj = $settings['company_cnpj'] ?? '';

$report = $_GET['report'] ?? '';
$format = $_GET['format'] ?? 'print';
$report_title = '';

switch($report) {
    case 'projects': $report_title = 'Relatório de Obras'; break;
    case 'financial': $report_title = 'Relatório Financeiro'; break;
    case 'inventory': $report_title = 'Relatório de Estoque'; break;
    default: $report_title = 'Relatório Geral';
}

// Preparar cabeçalhos para Excel
if ($format == 'excel') {
    header("Content-Type: application/vnd.ms-excel");
    header("Content-Disposition: attachment; filename=relatorio_{$report}_" . date('Y-m-d') . ".xls");
    header("Pragma: no-cache");
    header("Expires: 0");
    
    // Excel simples não suporta imagens/estilos complexos facilmente via HTML table, 
    // mas vamos manter o cabeçalho de texto.
    echo "<h1>$company_name</h1>";
    echo "<h3>$report_title</h3>";
    echo "<p>CNPJ: $company_cnpj | Endereço: $company_address</p>";
    echo "<p>Gerado em: " . date('d/m/Y H:i') . " por " . $_SESSION['user_name'] . "</p>";
    echo "<hr>";
}

// Layout para impressão (PDF/Print)
if ($format == 'print') {
    echo '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><title>' . $report_title . '</title>';
    echo '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">';
    echo '<style>
            body { padding: 40px; font-family: Arial, sans-serif; } 
            @media print { 
                .no-print { display: none; } 
                a[href]:after { content: none !important; }
            }
            .report-header { border-bottom: 2px solid #333; padding-bottom: 20px; margin-bottom: 30px; display: flex; align-items: center; justify-content: space-between; }
            .company-info h2 { margin: 0; font-size: 24px; color: #333; }
            .company-info p { margin: 2px 0; color: #666; font-size: 14px; }
            .report-meta { text-align: right; font-size: 12px; color: #999; }
            .logo { max-height: 80px; max-width: 200px; }
            .signature-box { margin-top: 80px; text-align: center; width: 300px; float: right; }
            .signature-line { border-top: 1px solid #000; margin-top: 50px; padding-top: 10px; }
            .footer { position: fixed; bottom: 0; left: 0; width: 100%; text-align: center; font-size: 10px; color: #ccc; border-top: 1px solid #eee; padding: 10px; background: white; }
          </style>';
    echo '</head><body>';
    
    echo '<div class="no-print mb-3 text-end">
            <button onclick="window.print()" class="btn btn-primary"><i class="fas fa-print"></i> Imprimir / Salvar PDF</button>
            <button onclick="window.close()" class="btn btn-secondary">Fechar</button>
          </div>';
    
    // Header Corporativo
    echo '<div class="report-header">';
    echo '<div class="company-info">';
    if ($company_logo && file_exists($company_logo)) {
        echo '<img src="' . $company_logo . '" alt="Logo" class="logo mb-2"><br>';
    }
    echo '<h2>' . $company_name . '</h2>';
    echo '<p>CNPJ: ' . $company_cnpj . '</p>';
    echo '<p>' . $company_address . '</p>';
    echo '</div>';
    echo '<div class="report-meta">';
    echo '<h4>' . $report_title . '</h4>';
    echo '<p>Data: ' . date('d/m/Y') . '</p>';
    echo '<p>Hora: ' . date('H:i') . '</p>';
    echo '<p>Ref: #' . strtoupper(uniqid()) . '</p>';
    echo '</div>';
    echo '</div>';
}

// Conteúdo do Relatório
echo '<table class="table table-striped table-bordered">';

if ($report == 'projects') {
    echo '<thead class="table-dark"><tr><th>ID</th><th>Nome da Obra</th><th>Status</th><th>Orçamento</th><th>Início</th><th>Previsão Fim</th></tr></thead><tbody>';
    $stmt = $pdo->query("SELECT * FROM projects ORDER BY start_date DESC");
    while ($row = $stmt->fetch()) {
        $status_color = $row['status'] == 'Concluído' ? 'success' : ($row['status'] == 'Em Andamento' ? 'primary' : 'secondary');
        $status_label = ($format == 'print') ? "<span class='badge bg-$status_color'>{$row['status']}</span>" : $row['status'];
        
        echo "<tr>";
        echo "<td>{$row['id']}</td>";
        echo "<td><strong>{$row['name']}</strong></td>";
        echo "<td>{$status_label}</td>";
        echo "<td>R$ " . number_format($row['budget'], 2, ',', '.') . "</td>";
        echo "<td>" . date('d/m/Y', strtotime($row['start_date'])) . "</td>";
        echo "<td>" . date('d/m/Y', strtotime($row['end_date'])) . "</td>";
        echo "</tr>";
    }
} elseif ($report == 'inventory') {
    echo '<thead class="table-dark"><tr><th>ID</th><th>Material</th><th>Categoria</th><th>Quantidade</th><th>Estoque Mínimo</th><th>Status</th></tr></thead><tbody>';
    $stmt = $pdo->query("SELECT * FROM materials ORDER BY name ASC");
    while ($row = $stmt->fetch()) {
        $alert = ($row['quantity'] <= $row['min_quantity']);
        $row_style = $alert ? 'class="table-danger"' : '';
        $status = $alert ? 'BAIXO ESTOQUE' : 'Normal';
        
        echo "<tr $row_style>";
        echo "<td>{$row['id']}</td>";
        echo "<td>{$row['name']}</td>";
        echo "<td>{$row['category']}</td>";
        echo "<td><strong>{$row['quantity']}</strong></td>";
        echo "<td>{$row['min_quantity']}</td>";
        echo "<td>{$status}</td>";
        echo "</tr>";
    }
} elseif ($report == 'financial') {
    $start_date = $_GET['start_date'] ?? '1970-01-01';
    $end_date = $_GET['end_date'] ?? date('Y-m-d');
    
    echo '<thead class="table-dark"><tr><th>Data</th><th>Tipo</th><th>Descrição</th><th>Valor</th></tr></thead><tbody>';
    
    // Verificar se tabela existe antes de consultar (para evitar erros se não tiver sido criada ainda)
    try {
        $stmt = $pdo->prepare("SELECT * FROM financials WHERE date BETWEEN ? AND ? ORDER BY date DESC");
        $stmt->execute([$start_date, $end_date]);
        
        $total = 0;
        $income = 0;
        $expense = 0;

        while ($row = $stmt->fetch()) {
            $is_income = $row['type'] == 'income';
            $color = $is_income ? 'text-success' : 'text-danger';
            $val = $row['amount'];
            
            if ($is_income) {
                $total += $val;
                $income += $val;
            } else {
                $total -= $val;
                $expense += $val;
            }
            
            echo "<tr>";
            echo "<td>" . date('d/m/Y', strtotime($row['date'])) . "</td>";
            echo "<td>" . ($is_income ? 'Receita' : 'Despesa') . "</td>";
            echo "<td>{$row['description']}</td>";
            echo "<td class='$color'>R$ " . number_format($val, 2, ',', '.') . "</td>";
            echo "</tr>";
        }
        
        // Linha de Totais
        echo "<tr class='table-light fw-bold'>";
        echo "<td colspan='3' class='text-end'>Total Receitas:</td>";
        echo "<td class='text-success'>R$ " . number_format($income, 2, ',', '.') . "</td>";
        echo "</tr>";
        echo "<tr class='table-light fw-bold'>";
        echo "<td colspan='3' class='text-end'>Total Despesas:</td>";
        echo "<td class='text-danger'>R$ " . number_format($expense, 2, ',', '.') . "</td>";
        echo "</tr>";
        echo "<tr class='table-active fw-bold'>";
        echo "<td colspan='3' class='text-end'>SALDO LÍQUIDO:</td>";
        echo "<td>R$ " . number_format($total, 2, ',', '.') . "</td>";
        echo "</tr>";

    } catch (PDOException $e) {
        echo "<tr><td colspan='4'>Nenhum registro financeiro encontrado ou tabela não existe.</td></tr>";
    }
}

echo '</tbody></table>';

if ($format == 'print') {
    // Assinatura
    echo '<div class="signature-box">';
    echo '<div class="signature-line">';
    echo '<strong>' . $_SESSION['user_name'] . '</strong><br>';
    echo 'Responsável / Gerente';
    echo '</div>';
    echo '</div>';
    
    // Rodapé
    echo '<div class="footer">';
    echo $company_name . ' - ' . SYSTEM_VERSION . ' - Gerado em ' . date('d/m/Y H:i:s') . ' por ' . $_SESSION['user_name'];
    echo '</div>';
    
    echo '</body></html>';
}
?>
