<?php
require_once 'config/config.php';
require_once 'includes/functions.php';

checkLogin();

include 'includes/header.php';
?>

<?php include 'includes/sidebar.php'; ?>

<div id="content">
    <?php include 'includes/navbar.php'; ?>

    <div class="container-fluid">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card shadow-sm">
                    <div class="card-body text-center p-5">
                        <h1 class="display-4 text-primary mb-3">
                            <i class="fas fa-hard-hat"></i>
                        </h1>
                        <h2 class="mb-4">Plataforma de Gestão Estratégica de Obras</h2>
                        
                        <div class="badge bg-success fs-5 mb-4"><?php echo SYSTEM_VERSION; ?></div>
                        
                        <p class="lead text-muted mb-5">
                            Uma solução completa para controle financeiro, operacional e executivo de suas obras.
                            Desenvolvido para garantir eficiência e transparência em cada etapa do seu projeto.
                        </p>

                        <hr>

                        <div class="text-start mt-4">
                            <h4><i class="fas fa-history"></i> Changelog</h4>
                            
                            <div class="mt-3">
                                <h5>Versão 2.0 PRO <small class="text-muted">- 25/02/2026</small></h5>
                                <ul class="list-group list-group-flush">
                                    <li class="list-group-item"><i class="fas fa-check text-success me-2"></i> Implementação do sistema White-Label (Logo e Cores personalizáveis).</li>
                                    <li class="list-group-item"><i class="fas fa-check text-success me-2"></i> Novo módulo de Segurança Avançada (CSRF, Rate Limiting).</li>
                                    <li class="list-group-item"><i class="fas fa-check text-success me-2"></i> Relatórios Corporativos com assinatura digital.</li>
                                    <li class="list-group-item"><i class="fas fa-check text-success me-2"></i> Sistema de Backup Automático do banco de dados.</li>
                                    <li class="list-group-item"><i class="fas fa-check text-success me-2"></i> Instalador Automático via interface web.</li>
                                    <li class="list-group-item"><i class="fas fa-check text-success me-2"></i> Licenciamento por domínio com trava de segurança.</li>
                                </ul>
                            </div>

                            <div class="mt-4">
                                <h5>Versão 1.0 <small class="text-muted">- 01/01/2025</small></h5>
                                <ul class="list-group list-group-flush">
                                    <li class="list-group-item"><i class="fas fa-check text-secondary me-2"></i> Lançamento inicial.</li>
                                    <li class="list-group-item"><i class="fas fa-check text-secondary me-2"></i> Gestão de Obras, Equipes e Fornecedores.</li>
                                    <li class="list-group-item"><i class="fas fa-check text-secondary me-2"></i> Controle Financeiro básico.</li>
                                </ul>
                            </div>
                        </div>

                        <div class="mt-5 text-muted small">
                            <p>&copy; <?php echo date('Y'); ?> <?php echo defined('COMPANY_NAME') ? COMPANY_NAME : 'Gestão de Obras'; ?>. Todos os direitos reservados.</p>
                            <p>Licenciado para: <strong><?php echo $_SERVER['HTTP_HOST']; ?></strong></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>
