<?php
require_once __DIR__ . '/../config/bootstrap.php';

bootstrap_exigir_admin();

$conn = bootstrap_conexao();
bootstrap_inicializar_banco($conn);

$manutencao = new \App\Services\ManutencaoService($conn);
$resultado = $manutencao->executar(true);

echo json_encode([
    'status' => 'ok',
    'mensagem' => 'Banco inicializado com sucesso',
    'manutencao' => $resultado,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
