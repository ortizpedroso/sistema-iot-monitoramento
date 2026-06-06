<?php
session_start();
if (empty($_SESSION['logado'])) { header('Location: login.php?restrito=1'); exit; }
if (($_SESSION['usuario_nivel'] ?? '') !== 'ADMIN') { die('Acesso negado.'); }
require_once '../config/Autoload.php';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configurações - Sistema IoT</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        :root {
            --primary-color: #1e3a8a;
            --secondary-color: #3b82f6;
            --danger-color: #dc3545;
            --warning-color: #ffc107;
            --success-color: #198754;
            --info-color: #0dcaf0;
        }
        body { background-color: #f4f7f6; padding-top: 90px; min-height: 100vh; font-family: 'Segoe UI', Tahoma, sans-serif; }
        .config-card { transition: transform 0.2s ease, box-shadow 0.2s ease; border-radius: 12px; border: none; }
        .config-card:hover { transform: translateY(-4px); box-shadow: 0 8px 15px rgba(0,0,0,0.1) !important; }
    </style>
</head>
<body>
    <?php include '../views/dashboard/navbar.php'; ?>

    <div class="container mb-5 mt-4">
        <div class="row">
            <div class="col-lg-3">
                <?php include '../views/dashboard/sidebar_config.php'; ?>
            </div>
            <div class="col-lg-9">
                <div class="d-flex justify-content-between align-items-center mb-4" style="min-height: 38px;">
                    <h4 class="fw-bold text-primary mb-0"><i class="bi bi-grid-1x2-fill me-2"></i>Painel Central de Configurações</h4>
                </div>
                
                <div class="row g-4">
                    <div class="col-md-6">
                        <a href="config_notificacoes.php" class="text-decoration-none">
                            <div class="card config-card shadow-sm h-100" style="border-left: 4px solid var(--primary-color);">
                                <div class="card-body p-4 text-start">
                                    <h6 class="text-secondary text-uppercase" style="font-size: 0.85rem; font-weight: 600; letter-spacing: 1px;"><i class="bi bi-bell-fill text-primary me-2"></i>Notificações</h6>
                                    <h3 class="text-dark fw-bold mb-1 mt-3">Alertas</h3>
                                    <p class="text-muted small mb-0 mt-2">E-mail, SMTP, CallMeBot WhatsApp e API Key.</p>
                                </div>
                            </div>
                        </a>
                    </div>
                    <div class="col-md-6">
                        <a href="usuarios.php" class="text-decoration-none">
                            <div class="card config-card shadow-sm h-100" style="border-left: 4px solid var(--success-color);">
                                <div class="card-body p-4 text-start">
                                    <h6 class="text-secondary text-uppercase" style="font-size: 0.85rem; font-weight: 600; letter-spacing: 1px;"><i class="bi bi-people-fill text-success me-2"></i>Usuários</h6>
                                    <h3 class="text-dark fw-bold mb-1 mt-3">Permissões</h3>
                                    <p class="text-muted small mb-0 mt-2">Gerenciar níveis de acesso, administradores e operadores.</p>
                                </div>
                            </div>
                        </a>
                    </div>
                    <div class="col-md-6">
                        <a href="ambientes.php" class="text-decoration-none">
                            <div class="card config-card shadow-sm h-100" style="border-left: 4px solid var(--warning-color);">
                                <div class="card-body p-4 text-start">
                                    <h6 class="text-secondary text-uppercase" style="font-size: 0.85rem; font-weight: 600; letter-spacing: 1px;"><i class="bi bi-building-gear text-warning me-2"></i>Ambientes</h6>
                                    <h3 class="text-dark fw-bold mb-1 mt-3">Sensores</h3>
                                    <p class="text-muted small mb-0 mt-2">Limites térmicos, regulamentações e modo de manutenção.</p>
                                </div>
                            </div>
                        </a>
                    </div>
                    <div class="col-md-6">
                        <a href="simular_dados.php" class="text-decoration-none">
                            <div class="card config-card shadow-sm h-100" style="border-left: 4px solid var(--danger-color);">
                                <div class="card-body p-4 text-start">
                                    <h6 class="text-secondary text-uppercase" style="font-size: 0.85rem; font-weight: 600; letter-spacing: 1px;"><i class="bi bi-cpu-fill text-danger me-2"></i>Simulador</h6>
                                    <h3 class="text-dark fw-bold mb-1 mt-3">Testes</h3>
                                    <p class="text-muted small mb-0 mt-2">Injetar dados de teste e forçar comportamento anômalo.</p>
                                </div>
                            </div>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>