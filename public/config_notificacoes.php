<?php
session_start();
if (empty($_SESSION['logado'])) { header('Location: login.php?restrito=1'); exit; }
if (($_SESSION['usuario_nivel'] ?? '') !== 'ADMIN') { die('Acesso negado.'); }
require_once '../config/Autoload.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notificações - Sistema IoT</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        :root { --primary-color: #1e3a8a; --secondary-color: #3b82f6; }
        body { background-color: #f4f7f6; padding-top: 90px; min-height: 100vh; font-family: 'Segoe UI', Tahoma, sans-serif; }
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
                    <h4 class="fw-bold text-primary mb-0"><i class="bi bi-bell-fill me-2"></i>Configurações de Notificação</h4>
                </div>
                
                <?php if (isset($_GET['mensagem'])): ?>
                    <div class="alert alert-success shadow-sm"><i class="bi bi-check-circle-fill me-2"></i> <?php echo htmlspecialchars($_GET['mensagem']); ?></div>
                <?php endif; ?>

                <div class="card shadow-sm border-0">
                    <div class="card-body p-4 p-md-5">
                        <form action="index.php?request=salvar_config" method="POST">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                            <div class="mb-3">
                                <label class="form-label fw-bold text-secondary small">Chave de API do ESP32 (Segurança)</label>
                                <div class="input-group">
                                    <input type="text" class="form-control bg-light" id="api_key_esp32" name="api_key_esp32" value="<?php echo htmlspecialchars(\Config\Config::$api_key_esp32); ?>">
                                    <button class="btn btn-outline-primary fw-bold" type="button" onclick="gerarApiKey()">
                                        <i class="bi bi-key-fill"></i> Gerar Chave Segura
                                    </button>
                                </div>
                                <div class="form-text">O sensor deve enviar esta chave na URL: <code id="api_key_exemplo">&api_key=<?php echo htmlspecialchars(\Config\Config::$api_key_esp32); ?></code></div>
                            </div><hr>
                            <div class="mb-3">
                                <label class="form-label fw-bold text-secondary small">E-mail Remetente (Gmail)</label>
                                <input type="email" class="form-control" name="email_usuario" value="<?php echo htmlspecialchars(\Config\Config::$email_usuario); ?>">
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold text-secondary small">E-mail de Destino (Recebedor)</label>
                                <input type="email" class="form-control" name="email_destino" value="<?php echo htmlspecialchars(\Config\Config::$email_destino); ?>">
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold text-secondary small">Senha do E-mail (App Password)</label>
                                <input type="password" class="form-control" name="email_senha" value="<?php echo htmlspecialchars(\Config\Config::$email_senha); ?>">
                            </div>
                            <div class="mb-4">
                                <label class="form-label fw-bold text-secondary small">Servidor SMTP</label>
                                <input type="text" class="form-control" name="email_smtp" value="<?php echo htmlspecialchars(\Config\Config::$email_smtp); ?>">
                            </div>
                            <hr>
                            <div class="mb-3 form-check form-switch border p-3 rounded bg-light">
                                <input class="form-check-input ms-0 mt-1 me-2" type="checkbox" id="whatsapp_alerta" name="whatsapp_alerta" <?php echo \Config\Config::$whatsapp_alerta ? 'checked' : ''; ?>>
                                <label class="form-check-label fw-bold text-success" for="whatsapp_alerta"><i class="bi bi-whatsapp"></i> Ativar Alertas via WhatsApp</label>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-bold text-secondary small">WhatsApp (com +55 e DDD)</label>
                                <input type="text" class="form-control" name="whatsapp_telefone" value="<?php echo htmlspecialchars(\Config\Config::$whatsapp_telefone); ?>">
                            </div>
                            <div class="mb-4">
                                <label class="form-label fw-bold text-secondary small">CallMeBot API Key</label>
                                <input type="text" class="form-control" name="whatsapp_apikey" value="<?php echo htmlspecialchars(\Config\Config::$whatsapp_apikey); ?>">
                            </div>
                            <button type="submit" class="btn btn-primary px-4 fw-bold"><i class="bi bi-save me-2"></i> Salvar Configurações</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function gerarApiKey() {
            const caracteres = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';
            let apiKey = 'IoT_Secret_';
            for (let i = 0; i < 16; i++) {
                apiKey += caracteres.charAt(Math.floor(Math.random() * caracteres.length));
            }
            document.getElementById('api_key_esp32').value = apiKey;
            document.getElementById('api_key_exemplo').innerText = '&api_key=' + apiKey;
        }
    </script>
</body>
</html>