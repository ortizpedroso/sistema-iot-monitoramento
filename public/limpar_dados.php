<?php
session_start();
if (empty($_SESSION['logado'])) {
    header('Location: login.php?restrito=1');
    exit;
}
if (($_SESSION['usuario_nivel'] ?? '') !== 'ADMIN') {
    die('Acesso negado. Somente Administradores podem apagar os dados do banco.');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

require_once '../config/Autoload.php';

use Config\Database;
use App\Models\Leitura;

$sucesso = null;
$erro = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $erro = 'Token de segurança inválido. Tente novamente.';
    } elseif (empty($_POST['confirmar'])) {
        $erro = 'Confirmação obrigatória para apagar todos os dados.';
    } else {
        $db = new Database();
        $conn = $db->connect();
        $leitura = new Leitura($conn);
        $sucesso = $leitura->limparTodas();
        if (!$sucesso) {
            $erro = 'Erro inesperado ao limpar o banco de dados.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Limpar Dados - Sistema IoT</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        :root {
            --primary-color: #1e3a8a;
            --secondary-color: #3b82f6;
        }
        body {
            background-color: #f4f7f6;
            padding-top: 90px;
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .icon-large {
            font-size: 5rem;
            margin-bottom: 20px;
            line-height: 1;
        }
    </style>
</head>
<body>
    <?php include '../views/dashboard/navbar.php'; ?>

    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="card shadow-sm border-0 p-5 text-center mt-5">
                    <?php if ($sucesso === true): ?>
                        <div class="icon-large text-success"><i class="bi bi-check-circle"></i></div>
                        <h2 class="text-success fw-bold mb-3">Dados Apagados!</h2>
                        <p class="text-secondary fs-5 mb-5">Todos os registros e alertas foram removidos com sucesso. O sistema está limpo e pronto para receber novas leituras reais.</p>
                        <a href="index.php" class="btn btn-outline-secondary btn-lg px-5 fw-bold mt-2">
                            <i class="bi bi-arrow-left me-2"></i> Voltar ao Dashboard
                        </a>
                    <?php elseif ($erro): ?>
                        <div class="icon-large text-danger"><i class="bi bi-x-circle"></i></div>
                        <h2 class="text-danger fw-bold mb-3">Não foi possível apagar</h2>
                        <p class="text-secondary fs-5 mb-4"><?= htmlspecialchars($erro) ?></p>
                        <a href="limpar_dados.php" class="btn btn-outline-danger fw-bold">Tentar novamente</a>
                    <?php else: ?>
                        <div class="icon-large text-warning"><i class="bi bi-exclamation-triangle"></i></div>
                        <h2 class="text-danger fw-bold mb-3">Apagar todos os dados?</h2>
                        <p class="text-secondary mb-4">Esta ação remove <strong>todas as leituras</strong> e alertas do sistema. Não pode ser desfeita.</p>
                        <form method="POST" class="text-start">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                            <div class="form-check mb-4 p-3 border rounded bg-light">
                                <input class="form-check-input" type="checkbox" name="confirmar" value="1" id="confirmar" required>
                                <label class="form-check-label fw-bold text-danger" for="confirmar">
                                    Eu entendo que todos os dados serão apagados permanentemente.
                                </label>
                            </div>
                            <div class="d-flex gap-2 justify-content-center">
                                <a href="index.php" class="btn btn-secondary px-4">Cancelar</a>
                                <button type="submit" class="btn btn-danger px-4 fw-bold">
                                    <i class="bi bi-trash me-1"></i> Apagar Tudo
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
