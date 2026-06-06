<?php
// Script para Análise Preditiva Trimestral/Semestral
// Recomendado rodar via Cron Job no servidor a cada 3 meses.

require_once '../config/Autoload.php';

use Config\Config;
use Config\Database;
use App\Models\EstatisticaMensal;
use App\Services\DeteccaoAnomaliaService;
use App\Services\NotificacaoService;

$token_esperado = Config::$cron_preditivo_token;
$is_cli = (php_sapi_name() === 'cli');
$token_recebido = $_GET['token'] ?? '';

if (!$is_cli && $token_recebido !== $token_esperado) {
    http_response_code(403);
    die('Acesso negado. Token de segurança inválido.');
}

$db = new Database();
$conn = $db->connect();

$estatisticaModel = new EstatisticaMensal($conn);
$ambientes = DeteccaoAnomaliaService::obterRegras($conn);

$resultados = [];

foreach ($ambientes as $codigo => $regra) {
    // Busca todo o histórico consolidado do ambiente
    $dados = $estatisticaModel->obterHistoricoCompleto($codigo);
    
    // Só faz a análise se tiver pelo menos 3 meses de dados no banco
    if (count($dados) >= 3) {
        // Isola apenas os últimos 3 meses para a avaliação trimestral
        $ultimos_3 = array_slice($dados, -3);
        $mes_inicial = $ultimos_3[0];
        $mes_final = $ultimos_3[2];
        
        // Calcula a tendência térmica (Mês atual menos o mês de 3 meses atrás)
        $tendencia_temp = $mes_final['media_temp'] - $mes_inicial['media_temp'];
        
        // REGRA PREDITIVA: Se a temperatura média subiu mais de 0.5°C de forma contínua neste trimestre
        if ($tendencia_temp > 0.5) {
            $nome_ambiente = $regra['nome'];
            
            // Disparo de WhatsApp com alerta de Manutenção
            $msg_wa = "📊 *ANÁLISE PREDITIVA TRIMESTRAL* 📊\n\n";
            $msg_wa .= "📍 *Ambiente:* {$nome_ambiente}\n";
            $msg_wa .= "📈 *Tendência:* Aumento térmico de +" . number_format($tendencia_temp, 2) . "°C nos últimos 3 meses.\n";
            $msg_wa .= "⚠️ *Diagnóstico:* O equipamento apresenta perda gradual de eficiência (degradação).\n";
            $msg_wa .= "💡 *Ação:* Agendar manutenção preventiva (limpeza/revisão) antes da quebra crítica.";
            NotificacaoService::enviarWhatsApp($msg_wa);
            
            // Disparo de E-mail detalhado
            $assunto = "📊 Relatório Preditivo Trimestral: " . $nome_ambiente;
            $html = "<div style='font-family: Arial; padding: 20px; border: 1px solid #ddd; border-radius: 10px;'><h2 style='color:#1e3a8a;'>📊 Análise Preditiva Trimestral</h2><p>O algoritmo detectou um padrão de degradação térmica.</p><ul><li>📍 <strong>Ambiente:</strong> {$nome_ambiente}</li><li>📈 <strong>Tendência:</strong> Aumento de +" . number_format($tendencia_temp, 2) . "°C nos últimos 3 meses.</li></ul><p style='padding: 10px; background: #eaf2f8; border-radius: 5px;'>💡 <strong>Ação Sugerida:</strong> Agendar manutenção preventiva antes que o equipamento sofra uma quebra crítica.</p></div>";
            NotificacaoService::enviarEmail($assunto, $html);
            
            $resultados[] = "⚠️ ALERTA ENVIADO: {$codigo} (Aumento de +" . number_format($tendencia_temp, 2) . "°C no trimestre)";
        } else {
            $resultados[] = "✅ {$codigo}: Equipamento saudável. Sem degradação neste trimestre.";
        }
    } else {
        $resultados[] = "ℹ️ {$codigo}: Dados insuficientes para análise trimestral (possui " . count($dados) . " meses).";
    }
}

echo "<h2 style='font-family: sans-serif; color: #1e3a8a;'>🤖 Relatório de Execução Preditiva (Trimestral)</h2>";
echo "<ul style='font-family: sans-serif; line-height: 1.6; font-size: 18px;'>";
foreach ($resultados as $r) { echo "<li>$r</li>"; }
echo "</ul>";
?>