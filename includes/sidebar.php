<nav id="sidebar">
    <div class="sidebar-header">
        <?php if (defined('COMPANY_LOGO_DYN') && COMPANY_LOGO_DYN): ?>
            <img src="<?php echo COMPANY_LOGO_DYN; ?>" alt="Logo" class="img-fluid" style="max-height: 50px;">
        <?php else: ?>
            <h3><?php echo SITE_NAME; ?></h3>
        <?php endif; ?>
    </div>

    <ul class="list-unstyled components">
        <p>Menu Principal</p>
        <?php if (checkPermission(['admin', 'manager'], false)): ?>
        <li class="<?php echo basename($_SERVER['PHP_SELF']) == 'corporate_dashboard.php' ? 'active' : ''; ?>">
            <a href="corporate_dashboard.php"><i class="fas fa-chart-bar"></i> Painel Corporativo</a>
        </li>
        <?php endif; ?>
        <li class="<?php echo basename($_SERVER['PHP_SELF']) == 'executive_dashboard.php' ? 'active' : ''; ?>">
            <a href="executive_dashboard.php"><i class="fas fa-chart-pie"></i> Painel Executivo</a>
        </li>
        <li class="<?php echo basename($_SERVER['PHP_SELF']) == 'index.php' ? 'active' : ''; ?>">
            <a href="index.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
        </li>
        <li class="<?php echo basename($_SERVER['PHP_SELF']) == 'projects.php' ? 'active' : ''; ?>">
            <a href="projects.php"><i class="fas fa-building"></i> Obras</a>
        </li>
        <li class="<?php echo basename($_SERVER['PHP_SELF']) == 'cashflow.php' ? 'active' : ''; ?>">
            <a href="cashflow.php"><i class="fas fa-chart-line"></i> Fluxo de Caixa (ERP)</a>
        </li>
        <li class="<?php echo basename($_SERVER['PHP_SELF']) == 'contracts.php' ? 'active' : ''; ?>">
            <a href="contracts.php"><i class="fas fa-file-signature"></i> Contratos</a>
        </li>
        <li class="<?php echo basename($_SERVER['PHP_SELF']) == 'purchase_requests.php' || basename($_SERVER['PHP_SELF']) == 'purchase_orders.php' ? 'active' : ''; ?>">
            <a href="#purchaseSubmenu" data-bs-toggle="collapse" aria-expanded="false" class="dropdown-toggle"><i class="fas fa-shopping-cart"></i> Compras</a>
            <ul class="collapse list-unstyled" id="purchaseSubmenu">
                <li>
                    <a href="purchase_requests.php">Solicitações</a>
                </li>
                <li>
                    <a href="purchase_orders.php">Ordens de Compra</a>
                </li>
            </ul>
        </li>
        <li class="<?php echo basename($_SERVER['PHP_SELF']) == 'suppliers.php' ? 'active' : ''; ?>">
            <a href="suppliers.php"><i class="fas fa-truck"></i> Fornecedores</a>
        </li>
        <li class="<?php echo basename($_SERVER['PHP_SELF']) == 'team.php' ? 'active' : ''; ?>">
            <a href="team.php"><i class="fas fa-users"></i> Equipe</a>
        </li>
        <li class="<?php echo basename($_SERVER['PHP_SELF']) == 'suppliers.php' ? 'active' : ''; ?>">
            <a href="suppliers.php"><i class="fas fa-truck"></i> Fornecedores</a>
        </li>
        <li class="<?php echo basename($_SERVER['PHP_SELF']) == 'stock_consumption.php' ? 'active' : ''; ?>">
            <a href="stock_consumption.php"><i class="fas fa-boxes"></i> Estoque</a>
        </li>
        <li class="<?php echo basename($_SERVER['PHP_SELF']) == 'materials.php' ? 'active' : ''; ?>">
            <a href="materials.php"><i class="fas fa-boxes"></i> Materiais</a>
        </li>
        <li class="<?php echo basename($_SERVER['PHP_SELF']) == 'reports.php' ? 'active' : ''; ?>">
            <a href="reports.php"><i class="fas fa-chart-line"></i> Relatórios</a>
        </li>
        
        <?php if (checkPermission(['admin', 'manager'], false)): ?>
        <li class="<?php echo basename($_SERVER['PHP_SELF']) == 'users.php' ? 'active' : ''; ?>">
            <a href="users.php"><i class="fas fa-user-cog"></i> Usuários</a>
        </li>
        <?php endif; ?>

        <?php if (checkPermission(['admin'], false)): ?>
        <li class="<?php echo basename($_SERVER['PHP_SELF']) == 'settings.php' ? 'active' : ''; ?>">
            <a href="settings.php"><i class="fas fa-cogs"></i> Configurações</a>
        </li>
        <li class="<?php echo basename($_SERVER['PHP_SELF']) == 'admin_backup.php' ? 'active' : ''; ?>">
            <a href="admin_backup.php"><i class="bi bi-database"></i> Backup & Manutenção</a>
        </li>
        <?php endif; ?>
        
        <li class="<?php echo basename($_SERVER['PHP_SELF']) == 'about.php' ? 'active' : ''; ?>">
            <a href="about.php"><i class="fas fa-info-circle"></i> Sobre o Sistema</a>
        </li>
    </ul>

    <ul class="list-unstyled CTAs">
        <li>
            <a href="logout.php" class="download">Sair</a>
        </li>
    </ul>
    
    <div class="sidebar-footer p-3 text-center small text-white-50">
        ERP Estratégico para Construtoras - v6.2 ERP - Backup & Maintenance
    </div>
</nav>
