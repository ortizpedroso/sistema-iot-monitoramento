<?php
// Script para verificação de inatividade de Sensores (Watchdog)
// Recomendado rodar via Cron Job a cada 5 ou 10 minutos.

require_once '../config/Autoload.php';

use Config\Config;
use Config\Database;
use App\Models\Leitura;
use App\Services\DeteccaoAnomaliaService;
use App\Services\NotificacaoService;

$token_esperado = Config::$cron_watchdog_token;
$is_cli = (php_sapi_name() === 'cli');
$token_recebido = $_GET['token'] ?? '';

if (!$is_cli && $token_recebido !== $token_esperado) {
    http_response_code(403);
    die('Acesso negado. Token de segurança inválido.');
}

$db = new Database();
$conn = $db->connect();

$leituraModel = new Leitura($conn);
$ambientes = DeteccaoAnomaliaService::obterRegras($conn);

// Define o tempo máximo sem dados antes de considerar o sensor OFFLINE (ex: 15 minutos)
$limite_minutos = 15; 
$agora = new DateTime();

$resultados = [];

foreach ($ambientes as $codigo => $amb) {
    $ultima = $leituraModel->obterUltima($codigo);
    
    if ($ultima) {
        $dataUltima = new DateTime($ultima['data_hora']);
        $intervalo = $agora->diff($dataUltima);
        $minutos_passados = ($intervalo->days * 24 * 60) + ($intervalo->h * 60) + $intervalo->i;

        if ($minutos_passados >= $limite_minutos) {
            // O EQUIPAMENTO ESTÁ INATIVO!
            $identificador = 'watchdog_' . $codigo;
            
            // Cooldown de 60 minutos para não floodar o WhatsApp/E-mail com avisos de offline
            if (NotificacaoService::podeEnviarAlerta($identificador, 60)) {
                $nome_ambiente = $amb['nome'];
                
                // 1. WhatsApp
                $msg_wa = "🚨 *ALERTA DE SENSOR OFFLINE* 🚨\n\n";
                $msg_wa .= "📍 *Ambiente:* {$nome_ambiente}\n";
                $msg_wa .= "⚠️ *Status:* DESCONECTADO\n";
                $msg_wa .= "⏳ *Última leitura:* " . date('d/m/Y H:i:s', strtotime($ultima['data_hora'])) . "\n";
                $msg_wa .= "⏱️ *Tempo sem resposta:* Mais de {$limite_minutos} minutos.\n\n";
                $msg_wa .= "💡 *Ação Sugerida:* Verifique a energia ou a conexão Wi-Fi do ESP32 no local.";
                
                NotificacaoService::enviarWhatsApp($msg_wa);
                
                // 2. E-mail
                $assunto = "🚨 SENSOR OFFLINE: " . $nome_ambiente;
                $html = "<div style='font-family: Arial; padding: 20px; border: 1px solid #ddd; border-radius: 10px;'>";
                $html .= "<h2 style='color:#e74c3c;'>⚠️ Alerta de Perda de Sinal</h2>";
                $html .= "<p>O sistema perdeu a comunicação com um dos sensores.</p>";
                $html .= "<ul><li>📍 <strong>Ambiente:</strong> {$nome_ambiente}</li>";
                $html .= "<li>⏳ <strong>Última comunicação:</strong> " . date('d/m/Y H:i:s', strtotime($ultima['data_hora'])) . "</li></ul>";
                $html .= "<p style='padding: 10px; background: #eaf2f8; border-radius: 5px;'>💡 <strong>Surgestão:</strong> O equipamento pode ter sido desligado ou perdeu a conexão com a rede.</p></div>";
                
                NotificacaoService::enviarEmail($assunto, $html);

                $resultados[] = "⚠️ ALERTA ENVIADO: {$codigo} está offline há {$minutos_passados} min.";
            } else {
                $resultados[] = "🤫 {$codigo} está offline, mas o alerta está em cooldown (pausa anti-spam).";
            }
        } else {
             $resultados[] = "✅ {$codigo} está ONLINE (última leitura há {$minutos_passados} min).";
        }
    } else {
         $resultados[] = "ℹ️ {$codigo} não possui nenhuma leitura registrada no banco ainda.";
    }
}

// Exibe o relatório na tela caso seja acessado pelo navegador
echo "<h2 style='font-family: sans-serif; color: #1e3a8a;'>🕵️ Diagnóstico do Watchdog</h2>";
echo "<ul style='font-family: sans-serif; line-height: 1.6;'>";
foreach ($resultados as $r) { echo "<li>$r</li>"; }
echo "</ul>";
?>