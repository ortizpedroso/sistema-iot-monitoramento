<?php
$pagina_atual = basename($_SERVER['PHP_SELF']);
?>
<style>
    .sidebar-menu .list-group-item {
        border: none;
        border-left: 4px solid transparent;
        color: #6c757d;
        font-weight: 500;
        transition: all 0.2s ease;
        font-size: 0.95rem;
    }
    .sidebar-menu .list-group-item:hover {
        background-color: #f8f9fa;
        color: #343a40;
        border-left-color: #dee2e6;
    }
    
    /* Sobrescrevendo o estado Ativo (Active) do Bootstrap */
    .sidebar-menu .list-group-item.active {
        background-color: #f8f9fa;
        color: #212529;
        font-weight: 700;
    }
    
    /* Cores Dinâmicas das Bordas na aba ativa */
    .sidebar-menu .item-geral.active { border-left-color: var(--primary-color); }
    .sidebar-menu .item-notif.active { border-left-color: var(--primary-color); }
    .sidebar-menu .item-users.active { border-left-color: var(--success-color); }
    .sidebar-menu .item-ambs.active { border-left-color: var(--warning-color); }
    .sidebar-menu .item-manual.active { border-left-color: var(--success-color); }
    .sidebar-menu .item-simul.active { border-left-color: var(--danger-color); }
</style>

<div class="card shadow-sm border-0 mb-4">
    <div class="card-body p-0">
        <div class="list-group list-group-flush border-0 rounded sidebar-menu" style="overflow: hidden;">
            <a href="configuracoes.php" class="list-group-item list-group-item-action item-geral py-3 <?php echo $pagina_atual == 'configuracoes.php' ? 'active' : ''; ?>">
                <i class="bi bi-grid-1x2-fill me-2 <?php echo $pagina_atual == 'configuracoes.php' ? 'text-primary' : 'text-secondary'; ?>"></i> Painel Geral
            </a>
            <a href="config_notificacoes.php" class="list-group-item list-group-item-action item-notif py-3 <?php echo $pagina_atual == 'config_notificacoes.php' ? 'active' : ''; ?>">
                <i class="bi bi-bell-fill me-2 <?php echo $pagina_atual == 'config_notificacoes.php' ? 'text-primary' : 'text-secondary'; ?>"></i> Notificações
            </a>
            <a href="usuarios.php" class="list-group-item list-group-item-action item-users py-3 <?php echo $pagina_atual == 'usuarios.php' ? 'active' : ''; ?>">
                <i class="bi bi-people-fill me-2 <?php echo $pagina_atual == 'usuarios.php' ? 'text-success' : 'text-secondary'; ?>"></i> Usuários e Permissões
            </a>
            <a href="ambientes.php" class="list-group-item list-group-item-action item-ambs py-3 <?php echo $pagina_atual == 'ambientes.php' ? 'active' : ''; ?>">
                <i class="bi bi-building-gear me-2 <?php echo $pagina_atual == 'ambientes.php' ? 'text-warning' : 'text-secondary'; ?>"></i> Ambientes Monitorados
            </a>
            <a href="inserir_manual.php" class="list-group-item list-group-item-action item-manual py-3 <?php echo $pagina_atual == 'inserir_manual.php' ? 'active' : ''; ?>">
                <i class="bi bi-pencil-square me-2 <?php echo $pagina_atual == 'inserir_manual.php' ? 'text-success' : 'text-secondary'; ?>"></i> Inserir Leituras Manuais
            </a>
            <a href="simular_dados.php" class="list-group-item list-group-item-action item-simul py-3 <?php echo $pagina_atual == 'simular_dados.php' ? 'active' : ''; ?>">
                <i class="bi bi-cpu-fill me-2 <?php echo $pagina_atual == 'simular_dados.php' ? 'text-danger' : 'text-secondary'; ?>"></i> Simulador de Dados
            </a>
        </div>
    </div>
</div>