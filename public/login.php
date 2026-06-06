<?php
session_start();
require_once '../config/Autoload.php';
use Config\Config;
use Config\Database;
use App\Models\Usuario;

if (!empty($_SESSION['logado'])) {
    header('Location: index.php');
    exit;
}

$erro = '';
if (isset($_GET['restrito'])) {
    $erro = '⚠️ Área Restrita! Por favor, faça login para acessar o sistema.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $db = new Database();
    $conn = $db->connect();
    
    $usuarioModel = new Usuario($conn);
    $usuarioModel->criarTabela();

    if ($user = $usuarioModel->autenticar($_POST['usuario'] ?? '', $_POST['senha'] ?? '')) {
        $_SESSION['logado'] = true;
        $_SESSION['usuario_id'] = $user['id'];
        $_SESSION['usuario_nome'] = $user['nome'];
        $_SESSION['usuario_login'] = $user['usuario'];
        $_SESSION['usuario_nivel'] = $user['nivel_acesso'];
        header('Location: index.php');
        exit;
    } else {
        $erro = 'Credenciais inválidas!';
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Sistema IoT</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
</head>
<body class="d-flex align-items-center justify-content-center" style="height: 100vh; background-color: #f4f7f6;">
    <div class="card shadow-sm border-0 p-4" style="width: 100%; max-width: 400px; border-radius: 12px;">
        <div class="text-center mb-4">
            <h3 class="fw-bold text-primary"><i class="bi bi-cloud-haze2 me-2"></i>Sistema IoT</h3>
            <p class="text-muted">Faça login para acessar o Dashboard</p>
        </div>
        <?php if ($erro): ?>
            <div class="alert alert-danger fw-bold text-center"><?php echo htmlspecialchars($erro); ?></div>
        <?php elseif (Config::$debug): ?>
            <div class="alert alert-info text-center small">Modo debug ativo. Consulte o administrador do sistema para credenciais.</div>
        <?php endif; ?>
        <form method="POST">
            <div class="mb-3">
                <label class="form-label fw-bold">Usuário</label>
                <input type="text" name="usuario" class="form-control" required autofocus>
            </div>
            <div class="mb-4">
                <label class="form-label fw-bold">Senha de Acesso</label>
                <input type="password" name="senha" class="form-control" required>
            </div>
            <button type="submit" class="btn btn-primary w-100 fw-bold py-2"><i class="bi bi-box-arrow-in-right me-2"></i> Entrar no Sistema</button>
        </form>
    </div>
</body>
</html>