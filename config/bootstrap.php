<?php
/**
 * Bootstrap centralizado: sessão, CSRF e autenticação.
 */
require_once __DIR__ . '/Autoload.php';

function bootstrap_iniciar_sessao(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

function bootstrap_exigir_login(bool $json = false): void {
    bootstrap_iniciar_sessao();
    if (!empty($_SESSION['logado'])) {
        return;
    }
    if ($json) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        exit(json_encode(['erro' => 'Não autorizado']));
    }
    header('Location: login.php?restrito=1');
    exit;
}

function bootstrap_exigir_admin(): void {
    bootstrap_exigir_login();
    if (($_SESSION['usuario_nivel'] ?? '') !== 'ADMIN') {
        http_response_code(403);
        die('Acesso negado. Somente administradores.');
    }
}

function bootstrap_validar_csrf(): void {
    bootstrap_iniciar_sessao();
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        http_response_code(403);
        die('Erro de segurança: Token CSRF inválido.');
    }
}

function bootstrap_conexao(): \mysqli {
    $db = new \Config\Database();
    return $db->connect();
}

function bootstrap_banco_ja_inicializado(\mysqli $conn): bool {
    // Evita rodar CREATE/ALTER a cada requisição (isso deixa o sistema lento).
    // Basta garantir que as tabelas principais existam.
    $sql = "SELECT COUNT(*) AS total
            FROM information_schema.tables
            WHERE table_schema = DATABASE()
              AND table_name IN ('ambientes', 'leituras', 'alertas', 'usuarios')";
    $res = $conn->query($sql);
    if (!$res) return false;
    $row = $res->fetch_assoc();
    return ((int)($row['total'] ?? 0)) >= 4;
}

function bootstrap_inicializar_banco(\mysqli $conn): void {
    if (bootstrap_banco_ja_inicializado($conn)) {
        return;
    }

    $ambiente = new \App\Models\Ambiente($conn);
    $ambiente->criarTabela();

    $leitura = new \App\Models\Leitura($conn);
    $leitura->criarTabela();

    $alerta = new \App\Models\Alerta($conn);
    $alerta->criarTabela();

    $usuario = new \App\Models\Usuario($conn);
    $usuario->criarTabela();
}
