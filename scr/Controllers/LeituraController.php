<?php
namespace App\Controllers;

use App\Models\Leitura;
use App\Models\Alerta;
use App\Services\DeteccaoAnomaliaService;
use App\Services\NotificacaoService;

class LeituraController {
    private Leitura $leituraModel;
    private DeteccaoAnomaliaService $deteccaoService;
    private \mysqli $conn;

    public function __construct(\mysqli $conn) {
        $this->conn = $conn;
        $this->leituraModel = new Leitura($conn);
        $this->deteccaoService = new DeteccaoAnomaliaService($conn);
    }

    public function receberDados() {
        header('Content-Type: application/json');

        try {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new \Exception('Use apenas POST');
            }

            if (empty($_POST['api_key']) || $_POST['api_key'] !== \Config\Config::$api_key_esp32) {
                throw new \Exception('Acesso Negado: API Key inválida.');
            }

            $temperatura = floatval($_POST['temperatura'] ?? NAN);
            $umidade = floatval($_POST['umidade'] ?? NAN);
            $dispositivo = preg_replace('/[^a-zA-Z0-9_-]/', '', trim($_POST['dispositivo'] ?? ''));

            // Validação: Verificar se valores foram fornecidos
            if (is_nan($temperatura) || is_nan($umidade)) {
                throw new \Exception('Temperatura e umidade são obrigatórias');
            }
            
            // Validação: Ranges físicos realistas
            if ($temperatura < -50 || $temperatura > 150) {
                throw new \Exception('Temperatura fora do intervalo permitido (-50°C a 150°C)');
            }
            if ($umidade < 0 || $umidade > 100) {
                throw new \Exception('Umidade deve estar entre 0% e 100%');
            }
            if (empty($dispositivo)) {
                throw new \Exception('Dispositivo inválido');
            }

            $regras = DeteccaoAnomaliaService::obterRegras($this->conn);
            $ambienteCadastrado = isset($regras[$dispositivo]);
            $nomeAmbiente = $ambienteCadastrado ? $regras[$dispositivo]['nome'] : null;

            // Detectar anomalia
            $deteccao = $this->deteccaoService->detectarAnomalia($temperatura, $umidade, $dispositivo);

            // Criar leitura
            $this->leituraModel->temperatura = $temperatura;
            $this->leituraModel->umidade = $umidade;
            $this->leituraModel->dispositivo = $dispositivo;
            $this->leituraModel->eh_anomalia = $deteccao['eh_anomalia'] ? '1' : '0';
            $this->leituraModel->severidade_anomalia = $deteccao['severidade'] ?? null;

            $leitura_id = $this->leituraModel->salvar();

            // Disparar notificações e registrar alerta se for anomalia
            $regra = $regras[$dispositivo] ?? null;
            if ($deteccao['eh_anomalia'] && $ambienteCadastrado && (!$regra || !$regra['em_manutencao'])) {
                if (NotificacaoService::podeEnviarAlerta('anomalia_' . $dispositivo, 30)) {
                    $alertaModel = new Alerta($this->conn);
                    $alertaModel->criarTabela();
                    $alertaModel->leitura_id = $leitura_id;
                    $alertaModel->tipo = 'ANOMALIA';
                    $alertaModel->severidade = $deteccao['severidade'] ?? 'MÉDIA';
                    $alertaModel->mensagem = ($deteccao['motivo'] ?? 'Anomalia detectada') . " — {$nomeAmbiente}: {$temperatura}°C / {$umidade}%";
                    $alertaModel->criar();

                    $sugestao = "Verificar equipamento para comportamento inesperado.";
                    if ($regra) {
                        if ($temperatura > $regra['temp_max']) $sugestao = "Ativar sistema de refrigeração.";
                        elseif ($temperatura < $regra['temp_min']) $sugestao = "Ativar sistema de aquecimento.";
                        elseif ($umidade > $regra['umid_max']) $sugestao = "Ativar desumidificador.";
                        elseif ($umidade < $regra['umid_min']) $sugestao = "Ativar umidificador.";
                    }

                    // 1. WhatsApp
                    $msg_wa = "⚠️ *ALERTA SISTEMA IOT* ⚠️\n\n";
                    $msg_wa .= "📍 *Ambiente:* {$nomeAmbiente}\n";
                    $msg_wa .= "🔧 *Dispositivo:* {$dispositivo}\n";
                    $msg_wa .= "🚨 *Prioridade:* {$deteccao['severidade']}\n";
                    $msg_wa .= "🌡️ *Temp:* {$temperatura}°C | 💧 *Umid:* {$umidade}%\n";
                    if ($regra) {
                        $msg_wa .= "📏 *Parâmetros:* {$regra['temp_min']}~{$regra['temp_max']}°C | {$regra['umid_min']}~{$regra['umid_max']}%\n";
                    }
                    $msg_wa .= "📋 *Motivo:* {$deteccao['motivo']}\n";
                    $msg_wa .= "💡 *Ação Sugerida:* {$sugestao}";

                    NotificacaoService::enviarWhatsApp($msg_wa);

                    // 2. E-mail (Formato HTML)
                    $assunto = "🚨 ALERTA " . $deteccao['severidade'] . ": Anomalia no " . $nomeAmbiente;

                    $html = "<div style='font-family: Arial, sans-serif; max-width: 600px; margin: auto; padding: 20px; border: 1px solid #ddd; border-radius: 10px;'>";
                    $html .= "<h2 style='color: #e74c3c; margin-top: 0;'>⚠️ Alerta Sistema IoT</h2>";
                    $html .= "<p>Uma anomalia foi detectada no seu ambiente monitorado.</p>";
                    $html .= "<ul style='list-style: none; padding: 0;'>";
                    $html .= "<li>📍 <strong>Ambiente:</strong> {$nomeAmbiente}</li>";
                    $html .= "<li>🔧 <strong>Dispositivo:</strong> {$dispositivo}</li>";
                    $html .= "<li>🚨 <strong>Prioridade:</strong> {$deteccao['severidade']}</li>";
                    $html .= "<li>🌡️ <strong>Temperatura:</strong> {$temperatura}°C</li>";
                    $html .= "<li>💧 <strong>Umidade:</strong> {$umidade}%</li>";
                    if ($regra) {
                        $html .= "<li>📏 <strong>Parâmetros Aceitáveis:</strong> {$regra['temp_min']} a {$regra['temp_max']}°C | {$regra['umid_min']} a {$regra['umid_max']}%</li>";
                    }
                    $html .= "</ul>";
                    $html .= "<p style='padding: 15px; background-color: #f8d7da; color: #721c24; border-radius: 5px;'><strong>Motivo:</strong> {$deteccao['motivo']}</p>";
                    $html .= "<p style='padding: 15px; background-color: #eaf2f8; color: #1b4f72; border-radius: 5px;'>💡 <strong>Ação Sugerida:</strong> {$sugestao}</p>";
                    $html .= "<hr><p style='font-size: 12px; color: #888;'>Enviado automaticamente pelo Sistema IoT.</p>";
                    $html .= "</div>";

                    NotificacaoService::enviarEmail($assunto, $html);
                }
            }

            $resposta = [
                'status' => 'sucesso',
                'mensagem' => 'Dados recebidos',
                'leitura_id' => $leitura_id,
                'dispositivo' => $dispositivo,
                'ambiente_cadastrado' => $ambienteCadastrado,
                'ambiente_nome' => $nomeAmbiente,
                'deteccao' => $deteccao
            ];

            if (!$ambienteCadastrado) {
                $resposta['aviso'] = 'Dispositivo ainda não cadastrado. Crie um ambiente em ambientes.php com este ID.';
            }

            echo json_encode($resposta, JSON_UNESCAPED_UNICODE);

        } catch (\Exception $e) {
            http_response_code(400);
            echo json_encode([
                'status' => 'erro',
                'mensagem' => $e->getMessage()
            ]);
        }

        exit;
    }
}
?>