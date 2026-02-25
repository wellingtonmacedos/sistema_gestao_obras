<?php
require_once 'config/config.php';
require_once 'includes/functions.php';

checkLogin();
checkPermission(['admin', 'manager']);

include 'includes/header.php';
?>

<?php include 'includes/sidebar.php'; ?>

<div id="content">
    <?php include 'includes/navbar.php'; ?>

    <h2>Relatórios Gerenciais</h2>
    
    <div class="row mt-4">
        <!-- Relatório de Obras -->
        <div class="col-md-4">
            <div class="card mb-4 shadow-sm">
                <div class="card-body">
                    <h5 class="card-title"><i class="fas fa-building text-primary"></i> Relatório de Obras</h5>
                    <p class="card-text">Listagem completa de obras com status e orçamento.</p>
                    <form action="export.php" method="GET" target="_blank">
                        <input type="hidden" name="report" value="projects">
                        <button type="submit" name="format" value="excel" class="btn btn-success btn-sm"><i class="fas fa-file-excel"></i> Excel</button>
                        <button type="submit" name="format" value="print" class="btn btn-secondary btn-sm"><i class="fas fa-print"></i> Imprimir</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Relatório Financeiro -->
        <div class="col-md-4">
            <div class="card mb-4 shadow-sm">
                <div class="card-body">
                    <h5 class="card-title"><i class="fas fa-dollar-sign text-success"></i> Financeiro</h5>
                    <p class="card-text">Receitas e despesas por período.</p>
                    <form action="export.php" method="GET" target="_blank">
                        <input type="hidden" name="report" value="financial">
                        <div class="row g-2 mb-2">
                            <div class="col">
                                <input type="date" name="start_date" class="form-control form-control-sm">
                            </div>
                            <div class="col">
                                <input type="date" name="end_date" class="form-control form-control-sm">
                            </div>
                        </div>
                        <button type="submit" name="format" value="excel" class="btn btn-success btn-sm"><i class="fas fa-file-excel"></i> Excel</button>
                        <button type="submit" name="format" value="print" class="btn btn-secondary btn-sm"><i class="fas fa-print"></i> Imprimir</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Relatório de Estoque -->
        <div class="col-md-4">
            <div class="card mb-4 shadow-sm">
                <div class="card-body">
                    <h5 class="card-title"><i class="fas fa-boxes text-warning"></i> Estoque</h5>
                    <p class="card-text">Posição atual do estoque de materiais.</p>
                    <form action="export.php" method="GET" target="_blank">
                        <input type="hidden" name="report" value="inventory">
                        <button type="submit" name="format" value="excel" class="btn btn-success btn-sm"><i class="fas fa-file-excel"></i> Excel</button>
                        <button type="submit" name="format" value="print" class="btn btn-secondary btn-sm"><i class="fas fa-print"></i> Imprimir</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
