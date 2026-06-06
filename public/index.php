<?php
require_once '../config/bootstrap.php';

use Config\Database;
use App\Controllers\DashboardController;
use App\Controllers\LeituraController;
use App\Controllers\ComparacaoController;

$request = $_GET['request'] ?? 'dashboard';

if ($request !== 'receber_dados') {
    bootstrap_exigir_login(isset($_GET['ajax']));
}

$db = new Database();
$conn = $db->connect();
bootstrap_inicializar_banco($conn);

switch ($request) {
    case 'dashboard':
        $ambienteFiltro = $_GET['ambiente'] ?? null;
        if ($ambienteFiltro === '') {
            $ambienteFiltro = null;
        }
        if (isset($_GET['ajax']) && $_GET['ajax'] == '1') {
            $controller = new DashboardController($conn);
            $controller->obterJSON($ambienteFiltro);
        } else {
            $controller = new DashboardController($conn);
            $dados = $controller->index($ambienteFiltro);
            include '../views/dashboard/index.php';
        }
        break;

    case 'comparacao_json':
        $controller = new ComparacaoController($conn);
        $controller->obterJSON();
        break;

    case 'receber_dados':
        $controller = new LeituraController($conn);
        $controller->receberDados();
        break;

    case 'salvar_config':
        try {
            $controller = new DashboardController($conn);
            $controller->salvarConfiguracoes();
        } catch (\Exception $e) {
            die("<div style='padding:20px; font-family:sans-serif; color:#dc3545;'><strong>Erro:</strong> " . htmlspecialchars($e->getMessage()) . "<br><br><a href='config_notificacoes.php'>Voltar</a></div>");
        }
        break;

    case 'editar_perfil':
        try {
            $controller = new DashboardController($conn);
            $controller->editarPerfil();
        } catch (\Exception $e) {
            die("<div style='padding:20px; font-family:sans-serif; color:#dc3545;'><strong>Erro de Segurança:</strong> " . htmlspecialchars($e->getMessage()) . "<br><br>⚠️ <em>Dica: Certifique-se de que o input csrf_token foi adicionado no formulário!</em><br><br><a href='index.php'>Voltar ao Dashboard</a></div>");
        }
        break;

    default:
        http_response_code(404);
        echo json_encode(['erro' => 'Rota não encontrada']);
        break;
}
?>