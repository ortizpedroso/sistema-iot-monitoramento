<?php
session_start();

if (empty($_SESSION['logado'])) {
    header('Location: login.php?restrito=1');
    exit;
}
if (($_SESSION['usuario_nivel'] ?? '') !== 'ADMIN') {
    die('Acesso negado. Somente Administradores podem simular dados.');
}

require_once '../config/Autoload.php';

use Config\Database;
use App\Models\Leitura;
use App\Services\DeteccaoAnomaliaService;
use App\Models\EstatisticaMensal;
use App\Services\NotificacaoService;

$db = new Database();
$conn = $db->connect();

$ambienteModel = new \App\Models\Ambiente($conn);
$ambienteModel->criarTabela();

$leitura = new Leitura($conn);
$leitura->criarTabela();

$deteccaoService = new DeteccaoAnomaliaService($conn);
$ambientes_disponiveis = DeteccaoAnomaliaService::obterRegras($conn);

$mensagem_sucesso = '';
$mensagem_erro = '';
$total_inserido = 0;

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die('Erro de segurança: Token CSRF inválido.');
    }

    $acao = $_POST['acao'] ?? '';

    if ($acao === 'simular_leituras') {
        $ambientes_selecionados = $_POST['ambientes'] ?? [];
        // Simula leituras nos últimos 5 dias
        for ($d = 5; $d >= 0; $d--) {
            foreach ($ambientes_selecionados as $ambiente) {
                if (!isset($ambientes_disponiveis[$ambiente])) continue; // Evita injeção de ambiente inválido

                $regra = $ambientes_disponiveis[$ambiente];

                // 4 leituras por dia para cada ambiente
                for ($h = 0; $h <= 18; $h += 6) { 
                    // COMPORTAMENTO NORMAL (ESTÁVEL): 
                    // Para o Z-Score funcionar, o ambiente precisa ter um histórico estável.
                    // Vamos gerar temperaturas sempre perto do "meio" do limite.
                    $centro_temp = ($regra['temp_min'] + $regra['temp_max']) / 2;
                    $centro_umid = ($regra['umid_min'] + $regra['umid_max']) / 2;
                    
                    $temp = $centro_temp + (mt_rand(-15, 15) / 10); // Flutuação de 1.5°C
                    $umid = $centro_umid + (mt_rand(-30, 30) / 10); // Flutuação de 3%

                    // 10% de chance de gerar uma anomalia
                    if (mt_rand(1, 100) <= 10) {
                        $tipo_anomalia = mt_rand(1, 3);
                        if ($tipo_anomalia == 1) { // 1. Muito quente (Quebra limite)
                            $temp = $regra['temp_max'] + mt_rand(2, 5);
                        } elseif ($tipo_anomalia == 2) { // 2. Muito seco (Quebra limite)
                            $umid = $regra['umid_min'] - mt_rand(5, 10);
                        } else { 
                            // 3. ANOMALIA ESTATÍSTICA (Z-SCORE)
                            // Sobe bastante a temperatura, mas MANTÉM DENTRO DA NORMA (0.5 abaixo do máximo).
                            // Como o normal estava lá no centro, o Machine Learning vai surtar!
                            $temp = $regra['temp_max'] - 0.5;
                        }
                    }

                    $horas_atras = ($d * 24) + (24 - $h);
                    $data_hora = date('Y-m-d H:i:s', strtotime("-$horas_atras hours"));
                    
                    // Passa os dados pelo Cérebro de Machine Learning (Z-Score)
                    $deteccao = $deteccaoService->detectarAnomalia($temp, $umid, $ambiente);
                    
                    $eh_anomalia_db = $deteccao['eh_anomalia'] ? '1' : '0';
                    $severidade_db = $deteccao['severidade'];

                    $sql = "INSERT INTO leituras (temperatura, umidade, dispositivo, eh_anomalia, severidade_anomalia, data_hora) VALUES (?, ?, ?, ?, ?, ?)";
                    $stmt = $conn->prepare($sql);
                    $stmt->bind_param('ddssss', $temp, $umid, $ambiente, $eh_anomalia_db, $severidade_db, $data_hora);
                    $stmt->execute();
                    $total_inserido++;

                    // Se gerou anomalia na simulação, dispara o e-mail também
                    if ($eh_anomalia_db === '1' && !$regra['em_manutencao']) {
                        $sugestao = "Verificar equipamento para comportamento inesperado.";
                        if ($temp > $regra['temp_max']) $sugestao = "Ativar sistema de refrigeração.";
                        elseif ($temp < $regra['temp_min']) $sugestao = "Ativar sistema de aquecimento.";
                        elseif ($umid > $regra['umid_max']) $sugestao = "Ativar desumidificador.";
                        elseif ($umid < $regra['umid_min']) $sugestao = "Ativar umidificador.";

                        $nome_ambiente = str_replace('_', ' ', $ambiente);
                        $assunto = "🚨 ALERTA SIMULADO " . $severidade_db . ": Anomalia no " . $nome_ambiente;
                        
                        $html = "<div style='font-family: Arial, sans-serif; max-width: 600px; margin: auto; padding: 20px; border: 1px solid #ddd; border-radius: 10px;'>";
                        $html .= "<h2 style='color: #e74c3c; margin-top: 0;'>⚠️ Alerta Simulado (Sistema IoT)</h2>";
                        $html .= "<p>Uma anomalia foi detectada durante a execução do <strong>Simulador</strong>.</p>";
                        $html .= "<ul style='list-style: none; padding: 0;'>";
                        $html .= "<li>📍 <strong>Ambiente:</strong> {$nome_ambiente}</li>";
                        $html .= "<li>🚨 <strong>Prioridade:</strong> {$severidade_db}</li>";
                        $html .= "<li>🌡️ <strong>Temperatura:</strong> {$temp}°C | 💧 <strong>Umidade:</strong> {$umid}%</li>";
                        $html .= "<li>📏 <strong>Parâmetros Aceitáveis:</strong> {$regra['temp_min']} a {$regra['temp_max']}°C | {$regra['umid_min']} a {$regra['umid_max']}%</li>";
                        $html .= "</ul>";
                        $html .= "<p style='padding: 15px; background-color: #f8d7da; color: #721c24; border-radius: 5px;'><strong>Motivo:</strong> {$deteccao['motivo']}</p>";
                        $html .= "<p style='padding: 15px; background-color: #eaf2f8; color: #1b4f72; border-radius: 5px;'>💡 <strong>Ação Sugerida:</strong> {$sugestao}</p>";
                        $html .= "<hr><p style='font-size: 12px; color: #888;'>Enviado automaticamente pelo Simulador de Dados IoT.</p></div>";
                        
                        // Disparar notificação de WhatsApp na Simulação
                        $msg_wa = "⚠️ *ALERTA SIMULADO SISTEMA IOT* ⚠️\n\n";
                        $msg_wa .= "📍 *Ambiente:* {$nome_ambiente}\n";
                        $msg_wa .= "🚨 *Prioridade:* {$severidade_db}\n";
                        $msg_wa .= "🌡️ *Temp:* {$temp}°C | 💧 *Umid:* {$umid}%\n";
                        $msg_wa .= "📏 *Parâmetros:* {$regra['temp_min']}~{$regra['temp_max']}°C | {$regra['umid_min']}~{$regra['umid_max']}%\n";
                        $msg_wa .= "📋 *Motivo:* {$deteccao['motivo']}\n";
                        $msg_wa .= "💡 *Ação Sugerida:* {$sugestao}";
                        
                        NotificacaoService::enviarWhatsApp($msg_wa);
                        NotificacaoService::enviarEmail($assunto, $html);
                    }
                }
            }
        }
        $mensagem_sucesso = "{$total_inserido} leituras simuladas com sucesso para os ambientes selecionados!";
    } elseif ($acao === 'gerar_historico') {
        $ambiente_historico = $_POST['ambiente_historico'] ?? null;
        if ($ambiente_historico && isset($ambientes_disponiveis[$ambiente_historico])) {
            $estatisticaModel = new EstatisticaMensal($conn);
            $estatisticaModel->criarTabela();

            $regra = $ambientes_disponiveis[$ambiente_historico];
            $centro_temp = ($regra['temp_min'] + $regra['temp_max']) / 2;
            $centro_umid = ($regra['umid_min'] + $regra['umid_max']) / 2;
            
            // LIMPEZA ABSOLUTA: Apaga TODO o histórico desse ambiente para não sobrar nenhum "dado fantasma"
            $stmt_delete = $conn->prepare("DELETE FROM estatisticas_mensais WHERE dispositivo = ?");
            $stmt_delete->bind_param('s', $ambiente_historico);
            $stmt_delete->execute();

            $meses_simulados = 0;
            $degradacao_acumulada = 0;
            $mes_parada = isset($_POST['mes_parada']) ? (int)$_POST['mes_parada'] : (int)date('m');
            $meses_com_anomalia = [];
            $historico_temp_2026 = [];
            $meses_nomes_abrev = [1=>'Jan', 2=>'Fev', 3=>'Mar', 4=>'Abr', 5=>'Mai', 6=>'Jun', 7=>'Jul', 8=>'Ago', 9=>'Set', 10=>'Out', 11=>'Nov', 12=>'Dez'];

            for ($ano = 2025; $ano <= 2026; $ano++) {
                // Trava: se for 2026, para o laço (loop) obrigatoriamente no mês escolhido
                $mes_limite = ($ano == 2026) ? $mes_parada : 12;
                
                for ($mes = 1; $mes <= $mes_limite; $mes++) {
                    // Simula sazonalidade (mais quente no verão brasileiro)
                    $sazonalidade_temp = 0;
                    if ($mes >= 1 && $mes <= 3) $sazonalidade_temp = mt_rand(10, 25) / 10; // Verão
                    if ($mes >= 10 && $mes <= 12) $sazonalidade_temp = mt_rand(10, 25) / 10; // Verão
                    if ($mes >= 6 && $mes <= 8) $sazonalidade_temp = mt_rand(-25, -10) / 10; // Inverno

                    // PREDITIVA: Em 2025 não há degradação. Em 2026, simula uma falha AGRESSIVA.
                    $degradacao_temp = 0;
                    if ($ano == 2026) {
                        // Distância do centro até o limite máximo do ambiente
                        $distancia_limite = $regra['temp_max'] - $centro_temp;
                        
                        // Aumenta a temperatura de forma proporcional para garantir que rompa o limite em qualquer ambiente
                        $degradacao_temp = $mes * ($distancia_limite / 8); 
                    }
                    $degradacao_acumulada = $degradacao_temp; // Salva o valor final para a mensagem

                    $media_temp = $centro_temp + $sazonalidade_temp + $degradacao_temp + (mt_rand(-5, 5) / 10);

                    if ($ano == 2026) {
                        $historico_temp_2026[$mes] = $media_temp;
                    }
                    
                    // Permite que picos estourem ligeiramente para demonstrar a falha preditiva
                    $max_temp = min($media_temp + mt_rand(10, 30) / 10, $regra['temp_max'] + 2.0);
                    $min_temp = max($media_temp - mt_rand(10, 30) / 10, $regra['temp_min'] + 0.1);

                    // Verifica se a simulação ultrapassou a linha vermelha neste mês
                    if ($max_temp > $regra['temp_max'] || $media_temp > $regra['temp_max']) {
                        $meses_com_anomalia[] = $meses_nomes_abrev[$mes] . '/' . $ano;
                    }

                    $media_umid = $centro_umid + (mt_rand(-50, 50) / 10);
                    $max_umid = min($media_umid + mt_rand(50, 100) / 10, $regra['umid_max'] - 1);
                    $min_umid = max($media_umid - mt_rand(50, 100) / 10, $regra['umid_min'] + 1);

                    $total_leituras = mt_rand(250000, 260000);

                    $sqlInsert = "INSERT INTO estatisticas_mensais (dispositivo, mes, ano, media_temp, max_temp, min_temp, media_umid, max_umid, min_umid, total_leituras) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                    $stmtInsert = $conn->prepare($sqlInsert);
                    $stmtInsert->bind_param('siiddddddi', $ambiente_historico, $mes, $ano, $media_temp, $max_temp, $min_temp, $media_umid, $max_umid, $min_umid, $total_leituras);
                    $stmtInsert->execute();

                    $meses_simulados++;
                }
            }

            // Simulação de Análise Trimestral (Verifica se subiu > 0.5 em um intervalo de 3 meses em 2026)
            $alerta_trimestral_disparado = false;
            $mes_trimestral = '';
            for ($m = 3; $m <= count($historico_temp_2026); $m++) {
                if (isset($historico_temp_2026[$m]) && isset($historico_temp_2026[$m-2])) {
                    if (($historico_temp_2026[$m] - $historico_temp_2026[$m-2]) > 0.5) {
                        $alerta_trimestral_disparado = true;
                        $mes_trimestral = $meses_nomes_abrev[$m];
                        break;
                    }
                }
            }

            // Construção do Relatório de Inteligência para a tela do Simulador
            $sugestao = "<h5 class='text-primary fw-bold mb-3'><i class='bi bi-robot me-2'></i>Relatório da Simulação Preditiva</h5>";
            
            if ($alerta_trimestral_disparado) {
                $sugestao .= "<div class='alert alert-warning border-warning shadow-sm mb-3'><strong>1️⃣ Anomalia Trimestral (Médio Prazo):</strong><br>O robô detectou degradação térmica contínua a partir de <strong>{$mes_trimestral}/2026</strong>.<br><strong>💡 Sugestão Preventiva:</strong> Realizar limpeza de filtros e revisão técnica para tentar reverter a degradação inicial.</div>";
            }

            if (count($meses_com_anomalia) > 0) {
                $primeiro_rompimento = $meses_com_anomalia[0];
                $sugestao .= "<div class='alert alert-danger border-danger shadow-sm mb-0'><strong>2️⃣ Anomalia Anual (Longo Prazo):</strong><br>A falha não foi corrigida e rompeu o limite estipulado ({$regra['temp_max']}°C) em <strong>{$primeiro_rompimento}</strong>.<br><strong>💡 Sugestão Corretiva/Estratégica:</strong> O equipamento atingiu o fim da vida útil. Recomenda-se a <strong class='text-danger text-decoration-underline'>troca imediata do equipamento</strong>.</div>";
            } else {
                $sugestao .= "<div class='alert alert-success border-success shadow-sm mb-0'><strong>✅ Status Anual:</strong><br>O equipamento não rompeu o limite de {$regra['temp_max']}°C no período simulado.<br><strong>💡 Sugestão Estratégica:</strong> Continuar monitoramento trimestral.</div>";
            }

            $ambiente_url = urlencode($ambiente_historico);
            $mensagem_sucesso = "Histórico preditivo gerado com sucesso! Foram criados <strong>12 meses para 2025</strong> e <strong>{$mes_parada} meses para 2026</strong>. <br><br> {$sugestao} <br><br> <a href='relatorio_anual.php?ambiente={$ambiente_url}&ano=2026' class='alert-link fw-bold'>Visualizar Gráfico Preditivo (Ano 2026)</a>.";
        } else {
            $mensagem_erro = "Por favor, selecione um ambiente para gerar o histórico.";
        }
    } elseif ($acao === 'apagar_historico') {
        $ambiente_historico = $_POST['ambiente_historico'] ?? null;
        if ($ambiente_historico && isset($ambientes_disponiveis[$ambiente_historico])) {
            $stmt_delete = $conn->prepare("DELETE FROM estatisticas_mensais WHERE dispositivo = ?");
            $stmt_delete->bind_param('s', $ambiente_historico);
            $stmt_delete->execute();
            $afetados = $stmt_delete->affected_rows;
            if ($afetados > 0) {
                $mensagem_sucesso = "Sucesso! <strong>{$afetados} meses</strong> de histórico do ambiente '{$ambiente_historico}' foram apagados permanentemente.";
            } else {
                $mensagem_erro = "Atenção: Nenhum dado foi apagado. O histórico do ambiente '{$ambiente_historico}' já estava vazio.";
            }
        } else {
            $mensagem_erro = "Por favor, selecione um ambiente para apagar o histórico.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Simular Dados - Sistema IoT</title>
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
    </style>
</head>
<body>
    <?php include '../views/dashboard/navbar.php'; ?>

    <div class="container mb-5 mt-4">
        <div class="row">
            <div class="col-lg-3">
                <?php include '../views/dashboard/sidebar_config.php'; ?>
            </div>
            <div class="col-lg-9">
                <div class="d-flex justify-content-between align-items-center mb-4" style="min-height: 38px;">
                    <h4 class="fw-bold text-primary mb-0"><i class="bi bi-cpu-fill me-2"></i>Simulador de Dados</h4>
                </div>
                <div class="card shadow-sm border-0 mb-5">
                    <div class="card-header text-white d-flex justify-content-between align-items-center py-3" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);">
                        <h5 class="mb-0"><i class="bi bi-cpu me-2"></i>Simulador de Dados IoT</h5>
                    </div>
                    <div class="card-body p-4 p-md-5">
                        <h6 class="text-secondary mb-4 border-bottom pb-2">Escolha os Ambientes para Simulação</h6>
                    
                    <?php if ($mensagem_sucesso): ?>
                        <div class="alert alert-success"><i class="bi bi-check-circle-fill me-2"></i> <?php echo $mensagem_sucesso; ?></div>
                    <?php endif; ?>

                    <?php if ($mensagem_erro): ?>
                        <div class="alert alert-danger"><i class="bi bi-exclamation-triangle-fill me-2"></i> <?php echo htmlspecialchars($mensagem_erro, ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>

                    <form method="POST" action="">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="row mb-4">
                            <?php foreach ($ambientes_disponiveis as $chave => $regra): ?>
                                <div class="col-md-12 mb-3">
                                    <div class="card shadow-sm border-0 bg-light p-2">
                                        <div class="form-check form-switch fs-5 mb-2 ms-2 mt-2">
                                            <input class="form-check-input" type="checkbox" name="ambientes[]" value="<?php echo $chave; ?>" id="<?php echo $chave; ?>">
                                            <label class="form-check-label fw-bold text-dark" for="<?php echo $chave; ?>">
                                                <?php echo str_replace('_', ' ', $chave); ?> 
                                                <small class="text-muted fs-6 fw-normal ms-2">👉 Ambiente Real: <strong><?php echo $regra['nome']; ?></strong></small>
                                            </label>
                                        </div>
                                        <div class="d-flex flex-wrap gap-2 ms-2 ms-md-5 mt-2 mb-2">
                                            <span class="badge bg-white text-dark border"><i class="bi bi-thermometer-half text-danger"></i> <?php echo $regra['temp_min']; ?>°C a <?php echo $regra['temp_max']; ?>°C</span>
                                            <span class="badge bg-white text-dark border"><i class="bi bi-droplet-half text-info"></i> <?php echo $regra['umid_min']; ?>% a <?php echo $regra['umid_max']; ?>%</span>
                                            <span class="badge bg-<?php echo $regra['prioridade'] == 'CRÍTICA' ? 'danger' : ($regra['prioridade'] == 'ALTA' ? 'warning text-dark' : 'secondary'); ?>">
                                                <i class="bi bi-exclamation-circle"></i> Prioridade: <?php echo $regra['prioridade']; ?>
                                            </span>
                                            <span class="badge bg-dark"><i class="bi bi-file-earmark-text"></i> <?php echo $regra['normas']; ?></span>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="d-flex justify-content-end gap-2 mt-4 border-top pt-4">
                            <a href="index.php" class="btn btn-secondary px-4">Cancelar</a>
                            <button type="submit" name="acao" value="simular_leituras" class="btn btn-success px-4">
                                <i class="bi bi-play-fill"></i> Iniciar Simulação
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- NOVO SIMULADOR DE HISTÓRICO -->
            <div class="card shadow-sm border-0 mt-5">
                <div class="card-header text-white d-flex justify-content-between align-items-center py-3" style="background: linear-gradient(135deg, #6d28d9 0%, #9f1239 100%);">
                    <h5 class="mb-0"><i class="bi bi-calendar-range me-2"></i>Simulador de Histórico Anual (Preditivo)</h5>
                </div>
                <div class="card-body p-4 p-md-5">
                    <p class="text-muted">Esta ferramenta irá gerar <strong>dados estatísticos de 2025 (ano completo) e 2026 (apenas até o mês atual)</strong> embutindo uma degradação proposital no equipamento. Isso permite demonstrar a capacidade de gerar um <strong>Alerta de Manutenção Preditiva e sugerir uma ação corretiva</strong> para a equipe técnica.</p>
                    <form method="POST" action="">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="row align-items-end">
                            <div class="col-md-5">
                                <label class="form-label fw-bold text-secondary">Ambiente para Gerar Histórico</label>
                                <select name="ambiente_historico" class="form-select" required>
                                    <option value="">-- Selecione um ambiente --</option>
                                    <?php 
                                    $amb_selecionado = $_POST['ambiente_historico'] ?? '';
                                    foreach ($ambientes_disponiveis as $chave => $regra): 
                                        $selected = ($chave === $amb_selecionado) ? 'selected' : '';
                                    ?>
                                        <option value="<?php echo $chave; ?>" <?php echo $selected; ?>><?php echo str_replace('_', ' ', $chave); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label fw-bold text-secondary">Parar 2026 em qual mês?</label>
                                <select name="mes_parada" class="form-select" required>
                                    <?php 
                                    $meses_nomes = [1=>'Janeiro', 2=>'Fevereiro', 3=>'Março', 4=>'Abril', 5=>'Maio', 6=>'Junho', 7=>'Julho', 8=>'Agosto', 9=>'Setembro', 10=>'Outubro', 11=>'Novembro', 12=>'Dezembro'];
                                    $mesAtual = (int)date('m');
                                    foreach ($meses_nomes as $num => $nome) {
                                        $selected = ($num == $mesAtual) ? 'selected' : '';
                                        echo "<option value=\"$num\" $selected>$nome</option>";
                                    }
                                    ?>
                                </select>
                            </div>
                            <div class="col-md-3 d-flex flex-column gap-2">
                                <button type="submit" name="acao" value="gerar_historico" class="btn btn-warning w-100 fw-bold text-dark">
                                    <i class="bi bi-clock-history"></i> Gerar Dados 25/26
                                </button>
                                <button type="submit" name="acao" value="apagar_historico" class="btn btn-outline-danger w-100 fw-bold" onclick="return confirm('Tem certeza que deseja apagar todo o histórico gerado para este ambiente?');">
                                    <i class="bi bi-trash"></i> Apagar Histórico
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        </div>
    </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>