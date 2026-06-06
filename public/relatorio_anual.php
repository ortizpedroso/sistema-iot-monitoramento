<?php
session_start();
if (empty($_SESSION['logado'])) {
    header('Location: login.php?restrito=1');
    exit;
}

require_once '../config/Autoload.php';

use Config\Database;
use App\Models\EstatisticaMensal;
use App\Services\DeteccaoAnomaliaService;

$db = new Database();
$conn = $db->connect();

$estatisticaModel = new EstatisticaMensal($conn);
$estatisticaModel->criarTabela(); // Garante que a tabela existe

// Obtém os ambientes disponíveis para o filtro
$ambientes_disponiveis = DeteccaoAnomaliaService::obterRegras($conn);

// Captura os filtros de Ambiente e Ano
$ambienteSelecionado = isset($_GET['ambiente']) ? $_GET['ambiente'] : array_key_first($ambientes_disponiveis);
$anoSelecionado = isset($_GET['ano']) ? (int)$_GET['ano'] : (int)date('Y');

$limiteTempMax = isset($ambientes_disponiveis[$ambienteSelecionado]) ? $ambientes_disponiveis[$ambienteSelecionado]['temp_max'] : null;

// Busca os dados consolidados no banco
$dadosAnuais = [];
if ($ambienteSelecionado) {
    $dadosAnuais = $estatisticaModel->obterHistoricoAnual($ambienteSelecionado, $anoSelecionado);
}

// Prepara os arrays para o Gráfico (Chart.js)
$mesesNomes = [1=>'Jan', 2=>'Fev', 3=>'Mar', 4=>'Abr', 5=>'Mai', 6=>'Jun', 7=>'Jul', 8=>'Ago', 9=>'Set', 10=>'Out', 11=>'Nov', 12=>'Dez'];
$chartLabels = array_values($mesesNomes);
$chartTempMedia = array_fill(0, 12, null);
$chartTempMax = array_fill(0, 12, null);
$chartUmidMedia = array_fill(0, 12, null);
$chartLimiteLinha = array_fill(0, 12, $limiteTempMax); // Preenche os 12 meses com o valor do limite máximo

$sugestaoPreditiva = "";
$classeAlerta = "alert-info";

if (!empty($dadosAnuais) && $limiteTempMax !== null) {
    $primeiro_mes = reset($dadosAnuais);
    $ultimo_mes = end($dadosAnuais);
    
    $diferenca_temp = $ultimo_mes['media_temp'] - $primeiro_mes['media_temp'];
    $meses_com_anomalia = [];
    $teve_anomalia_trimestral = false;
    $mes_trimestral = '';
    
    foreach ($dadosAnuais as $dado) {
        if ($dado['max_temp'] > $limiteTempMax || $dado['media_temp'] > $limiteTempMax) {
            $meses_com_anomalia[] = $mesesNomes[$dado['mes']];
        }
    }

    // Verifica se houve anomalia trimestral neste ano (Aumento > 0.5°C em 3 meses)
    for ($i = 2; $i < count($dadosAnuais); $i++) {
        $diff_trimestre = $dadosAnuais[$i]['media_temp'] - $dadosAnuais[$i - 2]['media_temp'];
        if ($diff_trimestre > 0.5) {
            $teve_anomalia_trimestral = true;
            $mes_trimestral = $mesesNomes[$dadosAnuais[$i]['mes']];
            break;
        }
    }
    
    $sugestaoPreditiva = "<h5 class='alert-heading fw-bold mb-3'><i class='bi bi-robot me-2'></i>Análise da Inteligência Preditiva</h5>";
    $sugestaoPreditiva .= "<strong>📈 Tendência ({$anoSelecionado}):</strong> ";
    if ($diferenca_temp > 0) {
        $sugestaoPreditiva .= "Foi detectado um aumento térmico gradual (+".number_format($diferenca_temp, 2)."°C entre " . $mesesNomes[$primeiro_mes['mes']] . " e " . $mesesNomes[$ultimo_mes['mes']] . ").<br><br>";
    } else {
        $sugestaoPreditiva .= "A temperatura do equipamento se manteve estável ou apresentou queda no período analisado.<br><br>";
    }
    
    if (count($meses_com_anomalia) > 0) {
        $primeiro_rompimento = $meses_com_anomalia[0];
        $sugestaoPreditiva .= "<strong>1️⃣ Alerta Trimestral (Médio Prazo):</strong> Ignorado ou não resolvido em tempo hábil.<br>";
        $sugestaoPreditiva .= "<strong>2️⃣ Anomalia Anual (Longo Prazo):</strong> Rompimento do limite de segurança ({$limiteTempMax}°C) detectado a partir de <strong>{$primeiro_rompimento}/{$anoSelecionado}</strong>!<br>";
        $sugestaoPreditiva .= "<strong>💡 Ação Corretiva Urgente:</strong> Falha crítica. O equipamento atingiu o fim de sua vida útil. Recomenda-se a <strong style='text-decoration: underline;'>substituição imediata do equipamento</strong>.";
        $classeAlerta = "alert-danger bg-danger text-white border-danger shadow-lg"; // Fundo VERMELHO VIVO com texto branco
    } elseif ($teve_anomalia_trimestral) {
        $sugestaoPreditiva .= "<strong>1️⃣ Alerta Trimestral (Médio Prazo):</strong> Degradação acelerada detectada em <strong>{$mes_trimestral}/{$anoSelecionado}</strong>.<br>";
        $sugestaoPreditiva .= "<strong>💡 Ação Preventiva Sugerida:</strong> Agendar manutenção preventiva urgente (limpeza de filtros/revisão) para reverter a tendência de quebra.";
        $classeAlerta = "alert-warning border-warning text-dark shadow-sm";
    } else {
        $sugestaoPreditiva .= "<strong>💡 Ação Preventiva Sugerida:</strong> Equipamento operando dentro dos limites. Manter rotina preventiva em dia (limpeza de filtros) para evitar falhas futuras.";
        $classeAlerta = "alert-primary border-primary shadow-sm";
    }
}

foreach ($dadosAnuais as $dado) {
    $idx = $dado['mes'] - 1; // Índice do array (0 a 11)
    $chartTempMedia[$idx] = round($dado['media_temp'], 2);
    $chartTempMax[$idx] = round($dado['max_temp'], 2);
    $chartUmidMedia[$idx] = round($dado['media_umid'], 2);
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Relatório Anual Preditivo - Sistema IoT</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <!-- Biblioteca Chart.js para os Gráficos -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
        .chart-container {
            position: relative;
            height: 400px;
            width: 100%;
        }
    </style>
</head>
<body>
    <?php include '../views/dashboard/navbar.php'; ?>

    <div class="container mb-5 mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h4 class="fw-bold text-primary mb-0"><i class="bi bi-bar-chart-line-fill me-2"></i>Análise Preditiva e Histórico Anual</h4>
        </div>

        <!-- Barra de Filtros -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-body">
                <form method="GET" action="relatorio_anual.php" class="row g-3 align-items-end">
                    <div class="col-md-6">
                        <label class="form-label fw-bold text-secondary">Selecione o Ambiente</label>
                        <select name="ambiente" class="form-select border-primary" onchange="this.form.submit()">
                            <?php foreach ($ambientes_disponiveis as $codigo => $regra): ?>
                                <option value="<?= htmlspecialchars($codigo) ?>" <?= $ambienteSelecionado === $codigo ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($codigo) ?> (<?= htmlspecialchars($regra['nome']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-bold text-secondary">Ano de Referência</label>
                        <select name="ano" class="form-select border-primary" onchange="this.form.submit()">
                            <?php 
                            $anoMax = max((int)date('Y'), 2026); // Garante que 2025 e 2026 apareçam na simulação do TCC
                            for ($i = $anoMax; $i >= 2023; $i--): ?>
                                <option value="<?= $i ?>" <?= $anoSelecionado === $i ? 'selected' : '' ?>><?= $i ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary w-100 fw-bold"><i class="bi bi-search me-1"></i> Filtrar</button>
                    </div>
                </form>
            </div>
        </div>

        <?php if (empty($dadosAnuais)): ?>
            <!-- Estado Vazio (Sem Dados) -->
            <div class="alert alert-warning shadow-sm border-start border-4 border-warning">
                <h5 class="alert-heading fw-bold"><i class="bi bi-info-circle-fill me-2"></i>Nenhum dado consolidado encontrado!</h5>
                <p class="mb-0">Não existem estatísticas mensais gravadas para o ambiente <strong><?= htmlspecialchars($ambienteSelecionado) ?></strong> no ano de <strong><?= $anoSelecionado ?></strong>.</p>
                <hr>
                <p class="mb-0 small text-muted"><strong>Nota Técnica:</strong> O sistema consolida os dados automaticamente apenas no 1º dia de cada mês. Se este é um sistema novo, aguarde a virada do mês ou injete dados de teste.</p>
            </div>
        <?php else: ?>

            <?php if (!empty($sugestaoPreditiva)): ?>
                <!-- Alerta Preditivo Dinâmico -->
                <div class="alert <?= $classeAlerta ?> border-start border-4 shadow-sm mb-4">
                    <?= $sugestaoPreditiva ?>
                </div>
            <?php endif; ?>

            <!-- Gráfico Chart.js -->
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header bg-white border-bottom-0 pt-4 pb-0">
                    <h5 class="fw-bold text-dark"><i class="bi bi-graph-up text-primary me-2"></i>Tendência Sazonal (<?= $anoSelecionado ?>)</h5>
                </div>
                <div class="card-body">
                    <div class="chart-container">
                        <canvas id="chartAnual"></canvas>
                    </div>
                </div>
            </div>

            <!-- Tabela de Dados Brutos -->
            <div class="card shadow-sm border-0">
                <div class="card-header bg-white border-bottom-0 pt-4 pb-0">
                    <h5 class="fw-bold text-dark"><i class="bi bi-table text-success me-2"></i>Dados Agregados Detalhados</h5>
                </div>
                <div class="card-body table-responsive">
                    <table class="table table-hover table-striped align-middle border">
                        <thead class="table-light">
                            <tr>
                                <th>Mês</th>
                                <th class="text-danger">Média Temp.</th>
                                <th class="text-danger">Pico Temp. Máx</th>
                                <th class="text-info">Média Umidade</th>
                                <th class="text-secondary">Total Leituras Analisadas</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($dadosAnuais as $dado): ?>
                            <tr>
                                <td class="fw-bold"><?= $mesesNomes[$dado['mes']] ?></td>
                                <td><?= number_format($dado['media_temp'], 2, ',', '.') ?> °C</td>
                                <td><span class="badge bg-danger rounded-pill"><?= number_format($dado['max_temp'], 2, ',', '.') ?> °C</span></td>
                                <td><?= number_format($dado['media_umid'], 2, ',', '.') ?> %</td>
                                <td><span class="badge bg-secondary"><?= number_format($dado['total_leituras'], 0, ',', '.') ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <?php if (!empty($dadosAnuais)): ?>
    <script>
        // Renderização do Gráfico Chart.js
        const ctx = document.getElementById('chartAnual').getContext('2d');
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: <?= json_encode($chartLabels) ?>,
                datasets: [
                    { label: 'Limite Máximo Permitido (°C)', data: <?= json_encode($chartLimiteLinha) ?>, borderColor: '#dc3545', borderWidth: 2, borderDash: [10, 5], pointRadius: 0, fill: false, tension: 0 },
                    { label: 'Média Temperatura (°C)', data: <?= json_encode($chartTempMedia) ?>, borderColor: '#0d6efd', backgroundColor: 'rgba(13, 110, 253, 0.1)', borderWidth: 3, tension: 0.3, fill: true },
                    { label: 'Pico Máximo Temperatura (°C)', data: <?= json_encode($chartTempMax) ?>, borderColor: '#fd7e14', borderDash: [2, 2], borderWidth: 2, tension: 0.3, fill: false },
                    { label: 'Média Umidade (%)', data: <?= json_encode($chartUmidMedia) ?>, borderColor: '#0dcaf0', backgroundColor: 'rgba(13, 202, 240, 0.1)', borderWidth: 3, tension: 0.3, fill: true }
                ]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false }
            }
        });
    </script>
    <?php endif; ?>
</body>
</html>