<?php
namespace App\Controllers;

use App\Models\Leitura;
use App\Models\Alerta;
use App\Services\DeteccaoAnomaliaService;

class DashboardController {
    private Leitura $leituraModel;
    private \mysqli $conn;

    public function __construct(\mysqli $conn) {
        $this->conn = $conn;
        $this->leituraModel = new Leitura($conn);
    }

    public function index(?string $ambiente = null) {
        $leituras = $this->leituraModel->obterTodas(50, $ambiente);
        $ultima = $this->leituraModel->obterUltima($ambiente);
        $stats = $this->leituraModel->obterEstatisticas($ambiente);
        $anomalias = $this->leituraModel->obterAnomalias(10, $ambiente);
        $regras = DeteccaoAnomaliaService::obterRegras($this->conn);

        $alertaModel = new Alerta($this->conn);
        $alertasPendentes = $alertaModel->obterNaoResolvidos($ambiente);

        return [
            'leituras' => $leituras,
            'ultima' => $ultima,
            'stats' => $stats,
            'anomalias' => $anomalias,
            'regras' => $regras,
            'ambiente_filtro' => $ambiente,
            'alertas_pendentes' => $alertasPendentes,
        ];
    }

    public function obterJSON(?string $ambiente = null) {
        header('Content-Type: application/json; charset=utf-8');

        $leituras = $this->leituraModel->obterTodas(50, $ambiente);
        $ultima = $this->leituraModel->obterUltima($ambiente);
        $stats = $this->leituraModel->obterEstatisticas($ambiente);
        $regras = DeteccaoAnomaliaService::obterRegras($this->conn);

        foreach ($leituras as &$l) {
            $l['data_hora_formatada'] = date('d/m/Y H:i:s', strtotime($l['data_hora']));
        }

        echo json_encode([
            'status' => 'sucesso',
            'leituras' => $leituras,
            'ultima' => $ultima,
            'stats' => $stats,
            'regras' => $regras,
            'ambiente_filtro' => $ambiente
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function salvarConfiguracoes() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (($_SESSION['usuario_nivel'] ?? '') !== 'ADMIN') {
            throw new \Exception('Acesso negado. Somente administradores podem alterar configurações do sistema.');
        }
        
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            throw new \Exception('Token CSRF inválido');
        }
        
        // Validação de entrada
        if (!filter_var($_POST['email_usuario'] ?? '', FILTER_VALIDATE_EMAIL)) {
            throw new \Exception('Email inválido');
        }
        if (strlen($_POST['api_key_esp32'] ?? '') < 10) {
            throw new \Exception('API Key deve ter no mínimo 10 caracteres');
        }
        
        $file = __DIR__ . '/../../config/settings.json';
        $data = [];
        if (file_exists($file)) {
            $data = json_decode(file_get_contents($file), true);
        }

        $data['email_usuario'] = filter_var($_POST['email_usuario'], FILTER_VALIDATE_EMAIL);
        $data['email_senha'] = $_POST['email_senha'] ?? '';
        $data['email_smtp'] = $_POST['email_smtp'] ?? 'smtp.gmail.com';
        $data['email_destino'] = filter_var($_POST['email_destino'] ?? '', FILTER_VALIDATE_EMAIL) ?: '';
        $data['whatsapp_telefone'] = preg_replace('/[^\d+]/', '', $_POST['whatsapp_telefone'] ?? '');
        $data['whatsapp_apikey'] = $_POST['whatsapp_apikey'] ?? '';
        $data['whatsapp_alerta'] = isset($_POST['whatsapp_alerta']) ? true : false;
        $data['api_key_esp32'] = $_POST['api_key_esp32'] ?? '';

        file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT));

        header('Location: config_notificacoes.php?mensagem=Configurações salvas com sucesso');
        exit;
    }

    public function editarPerfil() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            throw new \Exception('Token CSRF inválido');
        }
        
        $id = $_SESSION['usuario_id'] ?? 0;
        $nome = trim($_POST['nome'] ?? '');
        $usuario = trim($_POST['usuario'] ?? '');
        $senha = $_POST['senha'] ?? '';

        if (!$id || !$nome || !$usuario) {
            throw new \Exception('Dados incompletos');
        }
        
        if (strlen($nome) < 3) {
            throw new \Exception('Nome deve ter no mínimo 3 caracteres');
        }
        if (strlen($usuario) < 3) {
            throw new \Exception('Usuário deve ter no mínimo 3 caracteres');
        }
        if (!empty($senha) && strlen($senha) < 6) {
            throw new \Exception('Senha deve ter no mínimo 6 caracteres');
        }

        if (!empty($senha)) {
            $senha_hash = password_hash($senha, PASSWORD_DEFAULT);
            $stmt = $this->conn->prepare("UPDATE usuarios SET nome=?, usuario=?, senha=? WHERE id=?");
            $stmt->bind_param('sssi', $nome, $usuario, $senha_hash, $id);
        } else {
            $stmt = $this->conn->prepare("UPDATE usuarios SET nome=?, usuario=? WHERE id=?");
            $stmt->bind_param('ssi', $nome, $usuario, $id);
        }
        
        if ($stmt->execute()) {
            $_SESSION['usuario_nome'] = $nome;
            $_SESSION['usuario_login'] = $usuario;
            header('Location: index.php?mensagem=Perfil atualizado com sucesso');
            exit;
        }
        throw new \Exception('Erro ao atualizar perfil');
    }
}
?>