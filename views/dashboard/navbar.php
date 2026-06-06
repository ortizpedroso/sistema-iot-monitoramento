<style>
    /* Força a barra de rolagem vertical a estar sempre visível para evitar o "pulo" do layout (Scrollbar Jump) */
    body { overflow-y: scroll; }

    /* Suavidade e Animações no Menu */
    .navbar .nav-link {
        transition: all 0.3s ease-in-out !important;
    }
    .navbar .nav-link:hover {
        opacity: 0.85;
    }
    .dropdown-menu {
        animation: slideFadeIn 0.3s ease-in-out;
        border-radius: 10px;
    }
    .dropdown-item {
        transition: all 0.2s ease-in-out;
    }
    .dropdown-item:hover {
        background-color: #f1f5f9;
    }
    @keyframes slideFadeIn {
        from { opacity: 0; transform: translateY(-10px); }
        to { opacity: 1; transform: translateY(0); }
    }
</style>

<nav class="navbar navbar-expand-lg navbar-dark fixed-top" style="background: linear-gradient(135deg, #1e3a8a 0%, #3b82f6 100%); box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2); padding: 1rem 0; z-index: 1030;">
    <div class="container">
        <a class="navbar-brand text-white" href="index.php" style="font-size: 1.5rem; font-weight: 600; letter-spacing: 0.5px;">📊 Sistema IoT</a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Alternar navegação" style="border-color: rgba(255,255,255,0.5);">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-center">
                <li class="nav-item me-2">
                    <a class="nav-link text-white" href="index.php">🏠 Dashboard</a>
                </li>
                <li class="nav-item me-2">
                    <a class="nav-link text-white" href="relatorios.php">📊 Relatórios</a>
                </li>
                <li class="nav-item me-2">
                    <a class="nav-link text-white" href="comparacao.php">🔀 Comparação</a>
                </li>
                <?php if (($_SESSION['usuario_nivel'] ?? '') === 'ADMIN'): ?>
                    <li class="nav-item me-2">
                        <a class="nav-link text-white" href="configuracoes.php">⚙️ Configurações</a>
                    </li>
                <?php endif; ?>
                <li class="nav-item dropdown ms-lg-3 mt-2 mt-lg-0">
                    <a class="nav-link dropdown-toggle text-light" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-person-circle"></i> <?php echo htmlspecialchars($_SESSION['usuario_nome'] ?? 'Usuário'); ?>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end shadow border-0" aria-labelledby="userDropdown">
                        <li><a class="dropdown-item text-primary" href="#" data-bs-toggle="modal" data-bs-target="#perfilModal"><i class="bi bi-person-lines-fill me-2"></i> Editar Perfil</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i> Sair do Sistema</a></li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>

<!-- Modal de Editar Perfil -->
<div class="modal fade" id="perfilModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content border-0 shadow">
            <div class="modal-header text-white" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);">
                <h5 class="modal-title"><i class="bi bi-person-lines-fill me-2"></i>Editar Meu Perfil</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form action="index.php?request=editar_perfil" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                <div class="modal-body p-4 text-dark">
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-secondary">Nome Completo</label>
                        <input type="text" class="form-control" name="nome" value="<?php echo htmlspecialchars($_SESSION['usuario_nome'] ?? ''); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small text-secondary">Usuário (Login)</label>
                        <input type="text" class="form-control" name="usuario" value="<?php echo htmlspecialchars($_SESSION['usuario_login'] ?? ''); ?>" required>
                    </div>
                    <div class="mb-4">
                        <label class="form-label fw-bold small text-secondary">Nova Senha de Acesso</label>
                        <input type="password" class="form-control" name="senha">
                        <div class="form-text text-muted">Atenção: Deixe em branco para manter a senha atual.</div>
                    </div>
                </div>
                <div class="modal-footer bg-light border-top-0">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-1"></i> Salvar Alterações</button>
                </div>
            </form>
        </div>
    </div>
</div>