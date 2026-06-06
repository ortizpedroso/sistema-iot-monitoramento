<?php
// Inicializa as variáveis esperadas pela View com base no array $dados do Controller
$dados = $dados ?? [];
$ultima = $dados['ultima'] ?? null;
$stats = $dados['stats'] ?? null;
$leituras = $dados['leituras'] ?? [];
$regras = $dados['regras'] ?? [];
$anomalias = $dados['anomalias'] ?? [];
$ambiente_filtro = $dados['ambiente_filtro'] ?? null;
$alertas_pendentes = $dados['alertas_pendentes'] ?? [];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>📊 Dashboard IoT - Detecção de Anomalias</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        :root {
            --primary-color: #1e3a8a;
            --secondary-color: #3b82f6;
            --danger-color: #dc3545;
            --warning-color: #ffc107;
            --success-color: #198754;
            --info-color: #0dcaf0;
        }

        body {
            background-color: #f4f7f6;
            min-height: 100vh;
            padding-top: 90px;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            display: flex;
            flex-direction: column;
        }

        .metric-card {
            background: #ffffff;
            border: none;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
            margin-bottom: 20px;
        }

        .metric-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 15px rgba(0, 0, 0, 0.1);
        }

        .metric-card h6 {
            font-size: 0.85rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 10px;
        }

        .metric-card h3 {
            font-size: 2.2rem;
            font-weight: bold;
            margin-bottom: 0;
        }

        .chart-container {
            background: #ffffff;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            margin-bottom: 30px;
        }

        .chart-container h5 {
            font-weight: 600;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #ecf0f1;
        }

        .anomalia-alert {
            animation: pulse 1s infinite;
            border-left: 5px solid var(--danger-color);
            background: rgba(231, 76, 60, 0.1) !important;
            color: var(--danger-color) !important;
            font-weight: 500;
        }

        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.7; }
        }

        .table tbody tr {
            border-bottom: 1px solid #ecf0f1;
            transition: background-color 0.3s ease;
        }

        .table tbody tr:hover {
            background-color: #f8f9fa;
        }

        .table tbody td {
            padding: 15px;
            vertical-align: middle;
        }

        .temp-cell {
            color: var(--danger-color);
            font-weight: bold;
        }

        .humidity-cell {
            color: var(--info-color);
            font-weight: bold;
        }

        .status-badge {
            padding: 8px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
            display: inline-block;
        }

        .status-ok {
            background: #d5f4e6;
            color: var(--success-color);
        }

        .status-anomalia {
            background: #fadbd8;
            color: var(--danger-color);
        }

        .btn-custom {
            border-radius: 10px;
            padding: 10px 20px;
            font-weight: 600;
            transition: all 0.3s ease;
            margin-right: 10px;
            margin-bottom: 10px;
        }

        .btn-custom:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }

        .footer-info {
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);
            padding: 12px 0;
            color: #ffffff;
            text-align: center;
            font-size: 0.9rem;
        }

        @media (max-width: 768px) {
            .metric-card h3 {
                font-size: 1.8rem;
            }

            .chart-container {
                padding: 15px;
            }

            .table {
                font-size: 0.9rem;
            }

            .table thead th {
                padding: 10px;
                font-size: 0.75rem;
            }

            .table tbody td {
                padding: 8px 10px;
            }
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <?php include __DIR__ . '/navbar.php'; ?>

    <div class="container mt-4">
        <!-- Mensagem de Sucesso -->
        <?php if (isset($_GET['mensagem'])): ?>
        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
            ✅ <strong>Sucesso!</strong> <?php echo htmlspecialchars($_GET['mensagem']); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        <?php endif; ?>

        <!-- Alertas de Anomalias -->
        <?php if (!empty($anomalias)): ?>
        <div class="alert alert-danger anomalia-alert" role="alert">
            <strong>⚠️ <?php echo count($anomalias); ?> Anomalia(s) detectada(s)!</strong>
            <p class="mb-0">Verifique as leituras anômalas no histórico abaixo.</p>
        </div>
        <?php endif; ?>

        <?php if (!empty($alertas_pendentes)): ?>
        <div class="alert alert-warning shadow-sm border-start border-4 border-warning" role="alert">
            <strong><i class="bi bi-bell-fill me-1"></i> <?php echo count($alertas_pendentes); ?> alerta(s) pendente(s)</strong>
            <p class="mb-0 small">Último: <?php echo htmlspecialchars($alertas_pendentes[0]['mensagem'] ?? ''); ?></p>
        </div>
        <?php endif; ?>

        <!-- Filtro por Ambiente -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-body py-3">
                <form method="GET" action="index.php" class="row g-2 align-items-end">
                    <div class="col-md-8">
                        <label class="form-label fw-bold small text-secondary mb-1">
                            <i class="bi bi-funnel me-1"></i> Filtrar por equipamento
                        </label>
                        <select name="ambiente" class="form-select" onchange="this.form.submit()">
                            <option value="">Todos os dispositivos (visão geral)</option>
                            <?php foreach ($regras as $codigo => $regra): ?>
                                <option value="<?= htmlspecialchars($codigo) ?>" <?= $ambiente_filtro === $codigo ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($codigo) ?> — <?= htmlspecialchars($regra['nome']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <?php if ($ambiente_filtro): ?>
                            <a href="comparacao.php?prototipo=<?= urlencode($ambiente_filtro) ?>" class="btn btn-outline-warning w-100 fw-bold">
                                <i class="bi bi-intersect me-1"></i> Comparar com outro equipamento
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>

        <!-- Cards de Métricas -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card metric-card" style="border-left: 4px solid var(--danger-color);">
                    <div class="card-body p-4">
                        <h6 class="text-secondary"><i class="bi bi-thermometer-half text-danger me-2"></i>Temperatura Atual</h6>
                        <h3 class="text-dark mb-0" id="temp_atual">
                            <?php echo $ultima ? number_format($ultima['temperatura'], 2) : '--'; ?> °C
                        </h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card metric-card" style="border-left: 4px solid var(--info-color);">
                    <div class="card-body p-4">
                        <h6 class="text-secondary"><i class="bi bi-droplet-half text-info me-2"></i>Umidade Atual</h6>
                        <h3 class="text-dark mb-0" id="umid_atual">
                            <?php echo $ultima ? number_format($ultima['umidade'], 2) : '--'; ?> %
                        </h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card metric-card" style="border-left: 4px solid var(--warning-color);">
                    <div class="card-body p-4">
                        <h6 class="text-secondary"><i class="bi bi-graph-up text-warning me-2"></i>Temperatura Média</h6>
                        <h3 class="text-dark mb-0" id="temp_media">
                            <?php echo ($stats && $stats['temp_media'] !== null) ? number_format($stats['temp_media'], 2) : '--'; ?> °C
                        </h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card metric-card" style="border-left: 4px solid var(--success-color);">
                    <div class="card-body p-4">
                        <h6 class="text-secondary"><i class="bi bi-database text-success me-2"></i>Total de Leituras</h6>
                        <h3 class="text-dark mb-0" id="total_leituras">
                            <?php echo $stats ? $stats['total_leituras'] : '0'; ?>
                        </h3>
                    </div>
                </div>
            </div>
        </div>

        <!-- Gráficos -->
        <div class="row mb-4">
            <div class="col-lg-6">
                <div class="chart-container">
                    <h5 class="text-secondary"><i class="bi bi-activity me-2"></i>Histórico de Temperatura</h5>
                    <div style="position: relative; height: 300px; width: 100%;">
                        <canvas id="chartTemperatura"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="chart-container">
                    <h5 class="text-secondary"><i class="bi bi-water me-2"></i>Histórico de Umidade</h5>
                    <div style="position: relative; height: 300px; width: 100%;">
                        <canvas id="chartUmidade"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tabela de Leituras -->
        <div class="card shadow-sm border-0 mb-5">
            <div class="card-header text-white py-3" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);">
                <h5 class="mb-0"><i class="bi bi-list-ul me-2"></i>Últimas Leituras Recebidas</h5>
            </div>
            <div class="card-body p-0 table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="bg-light text-secondary small text-uppercase">
                        <tr>
                            <th class="px-4 border-0">ID</th>
                            <th class="border-0">Temperatura</th>
                            <th class="border-0">Umidade</th>
                            <th class="border-0">Dispositivo</th>
                            <th class="border-0">Status</th>
                            <th class="border-0">Data / Hora</th>
                        </tr>
                    </thead>
                    <tbody id="tabela_corpo">
                        <?php if (!empty($leituras)): ?>
                            <?php foreach ($leituras as $row): ?>
                            <?php
                                $regra = $regras[$row['dispositivo']] ?? null;
                                $limites_str = $regra ? "<br><small class='text-muted' style='font-size: 0.75rem; font-weight: normal;'>Limites: {$regra['temp_min']}~{$regra['temp_max']}°C | {$regra['umid_min']}~{$regra['umid_max']}%</small>" : "";
                                
                                $is_temp_out = $regra && ($row['temperatura'] < $regra['temp_min'] || $row['temperatura'] > $regra['temp_max']);
                                $is_umid_out = $regra && ($row['umidade'] < $regra['umid_min'] || $row['umidade'] > $regra['umid_max']);
                                
                                $is_out_of_bounds = $is_temp_out || $is_umid_out;

                                if (!$regra && $row['eh_anomalia'] == '1') {
                                    $is_temp_out = true;
                                    $is_umid_out = true;
                                    $is_out_of_bounds = true;
                                }
                            ?>
                            <tr>
                                <td class="px-4"><strong>#<?php echo $row['id']; ?></strong></td>
                                <td class="temp-cell">
                                    <?php if ($is_temp_out): ?><span class="status-badge status-anomalia"><?php echo number_format($row['temperatura'], 2); ?></span><?php else: ?><?php echo number_format($row['temperatura'], 2); ?><?php endif; ?>
                                </td>
                                <td class="humidity-cell">
                                    <?php if ($is_umid_out): ?><span class="status-badge status-anomalia"><?php echo number_format($row['umidade'], 2); ?></span><?php else: ?><?php echo number_format($row['umidade'], 2); ?><?php endif; ?>
                                </td>
                                <td><span class="badge bg-secondary"><?php echo htmlspecialchars($row['dispositivo']); ?></span><?php echo $limites_str; ?></td>
                                <td>
                                    <?php if ($row['eh_anomalia'] == '1'): ?>
                                        <?php if ($regra && !$is_out_of_bounds): ?>
                                            <span class="status-badge" style="background: #fef9e7; color: #d35400;">📈 DESVIO</span>
                                        <?php else: ?>
                                            <span class="status-badge status-anomalia">⚠️ <?php echo htmlspecialchars($row['severidade_anomalia'] ?? ''); ?></span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="status-badge status-ok">✅ OK</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo date('d/m/Y H:i:s', strtotime($row['data_hora'])); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted py-5">
                                    <i class="bi bi-inbox fs-2 d-block mb-2"></i> Nenhum dado encontrado. Aguardando leituras do dispositivo...
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Botões de Ação -->
        <div class="row mb-4">
            <div class="col-12">
                <a href="simular_dados.php" class="btn btn-primary btn-custom"><i class="bi bi-cpu me-1"></i> Simular Dados</a>
                <?php if (($_SESSION['usuario_nivel'] ?? '') === 'ADMIN'): ?>
                <a href="limpar_dados.php" class="btn btn-outline-danger btn-custom"><i class="bi bi-trash me-1"></i> Limpar Dados</a>
                <?php endif; ?>
            </div>
        </div>
        </div>

    <!-- Footer Completo -->
    <footer class="footer-info mt-auto">
        <div class="container">
            <p class="mb-0">
                © 2026 Sistema IoT - Especialização em Computação Aplicada à Indústria 4.0 | 
                <strong>Detecção de Anomalias com Machine Learning</strong>
            </p>
        </div>
    </footer>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let chartTemp = null;
        let chartUmid = null;

        function renderizarGrafico(dados) {
            const labels = dados.map(d => d.data_hora);
            const temperaturas = dados.map(d => parseFloat(d.temperatura));
            const umidades = dados.map(d => parseFloat(d.umidade));

            // Gráfico de Temperatura
            const ctxTemp = document.getElementById('chartTemperatura');
            if (chartTemp) {
                chartTemp.data.labels = labels;
                chartTemp.data.datasets[0].data = temperaturas;
                chartTemp.update();
            } else {
                if (ctxTemp) {
                    const ctx = ctxTemp.getContext('2d');
                    chartTemp = new Chart(ctx, {
                        type: 'line',
                        data: {
                            labels: labels,
                            datasets: [{
                                label: 'Temperatura (°C)',
                                data: temperaturas,
                                borderColor: 'rgb(231, 76, 60)',
                                backgroundColor: 'rgba(231, 76, 60, 0.1)',
                                borderWidth: 2,
                                fill: true,
                                tension: 0.3,
                                pointRadius: 4,
                                pointBackgroundColor: 'rgb(231, 76, 60)',
                                pointBorderColor: '#fff',
                                pointBorderWidth: 2,
                                pointHoverRadius: 6
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            animation: { duration: 400 },
                            plugins: {
                                legend: {
                                    display: true,
                                    labels: {
                                        font: { size: 12, weight: 'bold' },
                                        padding: 15
                                    }
                                }
                            },
                            scales: {
                                y: {
                                    beginAtZero: false,
                                    ticks: { font: { size: 11 } },
                                    title: { display: true, text: 'Temperatura (°C)' }
                                },
                                x: {
                                    ticks: { font: { size: 11 } }
                                }
                            }
                        }
                    });
                }
            }

            // Gráfico de Umidade
            const ctxUmid = document.getElementById('chartUmidade');
            if (chartUmid) {
                chartUmid.data.labels = labels;
                chartUmid.data.datasets[0].data = umidades;
                chartUmid.update();
            } else {
                if (ctxUmid) {
                    const ctx = ctxUmid.getContext('2d');
                    chartUmid = new Chart(ctx, {
                        type: 'line',
                        data: {
                            labels: labels,
                            datasets: [{
                                label: 'Umidade (%)',
                                data: umidades,
                                borderColor: 'rgb(52, 152, 219)',
                                backgroundColor: 'rgba(52, 152, 219, 0.1)',
                                borderWidth: 2,
                                fill: true,
                                tension: 0.3,
                                pointRadius: 4,
                                pointBackgroundColor: 'rgb(52, 152, 219)',
                                pointBorderColor: '#fff',
                                pointBorderWidth: 2,
                                pointHoverRadius: 6
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            animation: { duration: 400 },
                            plugins: {
                                legend: {
                                    display: true,
                                    labels: {
                                        font: { size: 12, weight: 'bold' },
                                        padding: 15
                                    }
                                }
                            },
                            scales: {
                                y: {
                                    beginAtZero: false,
                                    ticks: { font: { size: 11 } },
                                    title: { display: true, text: 'Umidade (%)' }
                                },
                                x: {
                                    ticks: { font: { size: 11 } }
                                }
                            }
                        }
                    });
                }
            }
        }

        // Inicializar gráficos com dados da página
        let initialDados = <?php echo json_encode(array_reverse($leituras)); ?>;
        if (initialDados && initialDados.length > 0) {
            renderizarGrafico(initialDados);
        }
        
        const regrasGlobais = <?php echo json_encode($regras ?? []); ?>;
        const ambienteFiltro = <?php echo json_encode($ambiente_filtro); ?>;

        function escapeHtml(str) {
            if (str === null || str === undefined) return '';
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function urlPolling() {
            const params = new URLSearchParams({ ajax: '1' });
            if (ambienteFiltro) params.set('ambiente', ambienteFiltro);
            return '?' + params.toString();
        }

        // Polling: Busca dados novos a cada 3 segundos
        setInterval(() => {
            fetch(urlPolling())
                .then(response => {
                    if (response.status === 401) {
                        window.location.href = 'login.php?restrito=1';
                        return null;
                    }
                    return response.json();
                })
                .then(data => {
                    if (!data) return;
                    // Se a página estava vazia e chegaram dados novos, recarrega
                    if (!document.getElementById('temp_atual') && data.leituras && data.leituras.length > 0) {
                        location.reload();
                        return;
                    }

                    if (document.getElementById('temp_atual') && data.ultima && data.stats) {
                        // Atualizar cards
                        document.getElementById('temp_atual').innerText = parseFloat(data.ultima.temperatura).toFixed(2) + ' °C';
                        document.getElementById('umid_atual').innerText = parseFloat(data.ultima.umidade).toFixed(2) + ' %';
                        document.getElementById('temp_media').innerText = data.stats.temp_media !== null ? parseFloat(data.stats.temp_media).toFixed(2) + ' °C' : '-- °C';
                        document.getElementById('total_leituras').innerText = data.stats.total_leituras;

                        const regrasAtuais = data.regras || regrasGlobais;

                        // Atualizar tabela
                        let htmlTabela = '';
                        data.leituras.forEach(row => {
                            const regra = regrasAtuais[row.dispositivo];
                            let limitesHtml = '';
                            let tempHtml = `${parseFloat(row.temperatura).toFixed(2)}`;
                            let umidHtml = `${parseFloat(row.umidade).toFixed(2)}`;
                            let isOutOfBounds = false;

                            if (regra) {
                                limitesHtml = `<br><small class='text-muted' style='font-size: 0.75rem; font-weight: normal;'>Limites: ${regra.temp_min}~${regra.temp_max}°C | ${regra.umid_min}~${regra.umid_max}%</small>`;
                                if (parseFloat(row.temperatura) < regra.temp_min || parseFloat(row.temperatura) > regra.temp_max) {
                                    tempHtml = `<span class="status-badge status-anomalia">${tempHtml}</span>`;
                                    isOutOfBounds = true;
                                }
                                if (parseFloat(row.umidade) < regra.umid_min || parseFloat(row.umidade) > regra.umid_max) {
                                    umidHtml = `<span class="status-badge status-anomalia">${umidHtml}</span>`;
                                    isOutOfBounds = true;
                                }
                            } else if (row.eh_anomalia == '1') {
                                tempHtml = `<span class="status-badge status-anomalia">${tempHtml}</span>`;
                                umidHtml = `<span class="status-badge status-anomalia">${umidHtml}</span>`;
                                isOutOfBounds = true;
                            }

                            let anomaliaHtml = `<span class="status-badge status-ok">✅ OK</span>`;
                            if (row.eh_anomalia == '1') {
                                if (regra && !isOutOfBounds) {
                                    anomaliaHtml = `<span class="status-badge" style="background: #fef9e7; color: #d35400;">📈 DESVIO</span>`;
                                } else {
                                    anomaliaHtml = `<span class="status-badge status-anomalia">⚠️ ${escapeHtml(row.severidade_anomalia)}</span>`;
                                }
                            }

                            htmlTabela += `<tr>
                                <td><strong>#${escapeHtml(row.id)}</strong></td>
                                <td class="temp-cell">${tempHtml}</td>
                                <td class="humidity-cell">${umidHtml}</td>
                                <td><span class="badge bg-secondary">${escapeHtml(row.dispositivo)}</span>${limitesHtml}</td>
                                <td>${anomaliaHtml}</td>
                                <td>${escapeHtml(row.data_hora_formatada)}</td>
                            </tr>`;
                        });
                        document.getElementById('tabela_corpo').innerHTML = htmlTabela;

                        // Atualizar gráficos
                        renderizarGrafico(data.leituras.reverse());
                    }
                })
                .catch(error => console.error('Erro ao buscar dados:', error));
        }, 3000);
    </script>
</body>