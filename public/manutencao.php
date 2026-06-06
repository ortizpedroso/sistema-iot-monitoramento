<?php
require_once '../config/bootstrap.php';

use Config\Config;
use App\Services\ManutencaoService;

$token_esperado = Config::$cron_watchdog_token;
$is_cli = (php_sapi_name() === 'cli');
$token_recebido = $_GET['token'] ?? '';

if (!$is_cli && $token_recebido !== $token_esperado) {
    http_response_code(403);
    die('Acesso negado. Token de segurança inválido.');
}

$conn = bootstrap_conexao();
bootstrap_inicializar_banco($conn);

$forcar = isset($_GET['forcar']) && $_GET['forcar'] === '1';
$servico = new ManutencaoService($conn);
$resultado = $servico->executar($forcar);

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'status' => 'sucesso',
    'mensagem' => 'Manutenção executada',
    'resultado' => $resultado,
], JSON_UNESCAPED_UNICODE);
