<?php
session_start();
if (empty($_SESSION['logado'])) {
    header('Location: login.php?restrito=1');
    exit;
}

require_once '../config/Autoload.php';

use Config\Database;
use App\Services\DeteccaoAnomaliaService;

$db = new Database();
$conn = $db->connect();

$ambientes_disponiveis = DeteccaoAnomaliaService::obterRegras($conn);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Processamento dos filtros via POST + Sessão (para manter URL limpa)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao']) && $_POST['acao'] === 'filtrar') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die('Erro de segurança: Token CSRF inválido.');
    }
    $_SESSION['relatorio_filtros'] = [
        'data_inicio' => $_POST['data_inicio'] ?? '',
        'data_fim' => $_POST['data_fim'] ?? '',
        'ambiente' => $_POST['ambiente'] ?? '',
        'apenas_anomalias' => isset($_POST['apenas_anomalias']) ? true : false
    ];
    header('Location: relatorios.php');
    exit;
}

$is_export = ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao']) && $_POST['acao'] === 'exportar_csv');

if ($is_export) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die('Erro de segurança: Token CSRF inválido.');
    }
}

// Capturando os filtros (do POST se for exportar, ou da SESSÃO para exibição normal)
if ($is_export) {
    $filtro_data_inicio = $_POST['data_inicio'] ?? '';
    $filtro_data_fim = $_POST['data_fim'] ?? '';
    $filtro_ambiente = $_POST['ambiente'] ?? '';
    $filtro_anomalias = isset($_POST['apenas_anomalias']) ? true : false;
} else {
    $filtros = $_SESSION['relatorio_filtros'] ?? [];
    $filtro_data_inicio = $filtros['data_inicio'] ?? date('Y-m-d', strtotime('-7 days'));
    $filtro_data_fim = $filtros['data_fim'] ?? date('Y-m-d');
    $filtro_ambiente = $filtros['ambiente'] ?? '';
    $filtro_anomalias = $filtros['apenas_anomalias'] ?? false;
}

// Configurações de Paginação
$pagina_atual = isset($_GET['pagina']) ? max(1, intval($_GET['pagina'])) : 1;
$registros_por_pagina = 50;
$offset = ($pagina_atual - 1) * $registros_por_pagina;

// Construção dinâmica da Query SQL baseada nos filtros
$condicoes = "";
$params = [];
$types = '';

if (!empty($filtro_data_inicio)) {
    $condicoes .= " AND data_hora >= ?";
    $types .= 's';
    $params[] = $filtro_data_inicio . " 00:00:00";
}
if (!empty($filtro_data_fim)) {
    $condicoes .= " AND data_hora <= ?";
    $types .= 's';
    $params[] = $filtro_data_fim . " 23:59:59";
}
if (!empty($filtro_ambiente)) {
    $condicoes .= " AND dispositivo = ?";
    $types .= 's';
    $params[] = $filtro_ambiente;
}
if ($filtro_anomalias) {
    $condicoes .= " AND eh_anomalia = '1'";
}

if ($is_export) {
    $sql = "SELECT temperatura, umidade, dispositivo, eh_anomalia, severidade_anomalia, data_hora FROM leituras WHERE 1=1" . $condicoes . " ORDER BY data_hora DESC LIMIT 10000";
    $stmt = $conn->prepare($sql);
    if ($types) $stmt->bind_param($types, ...$params);
} else {
    // Conta o total para gerar a paginação corretamente
    $sql_count = "SELECT COUNT(*) as total FROM leituras WHERE 1=1" . $condicoes;
    $stmt_count = $conn->prepare($sql_count);
    if ($types) $stmt_count->bind_param($types, ...$params);
    $stmt_count->execute();
    $total_registros = $stmt_count->get_result()->fetch_assoc()['total'] ?? 0;
    $stmt_count->close();
    $total_paginas = max(1, ceil($total_registros / $registros_por_pagina));
    
    $sql = "SELECT temperatura, umidade, dispositivo, eh_anomalia, severidade_anomalia, data_hora FROM leituras WHERE 1=1" . $condicoes . " ORDER BY data_hora DESC LIMIT ? OFFSET ?";
    $stmt = $conn->prepare($sql);
    $types_pag = $types . 'ii';
    $params_pag = array_merge($params, [$registros_por_pagina, $offset]);
    $stmt->bind_param($types_pag, ...$params_pag);
}

$stmt->execute();
$resultado = $stmt->get_result();

$leituras = [];
while ($row = $resultado->fetch_assoc()) {
    $leituras[] = $row;
}

// Lógica de Exportação para CSV (Excel)
if ($is_export) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=relatorio_iot_' . date('Ymd_His') . '.csv');
    
    $output = fopen('php://output', 'w');
    // Adiciona o BOM (Byte Order Mark) para o Excel Brasileiro reconhecer acentos em UTF-8
    fputs($output, "\xEF\xBB\xBF");
    
    // Cabeçalho do Arquivo
    fputcsv($output, ['Data e Hora', 'Ambiente', 'Temperatura (°C)', 'Umidade (%)', 'Status', 'Severidade'], ';');
    
    foreach ($leituras as $row) {
        $nome_ambiente = str_replace('_', ' ', $row['dispositivo']);
        $status = $row['eh_anomalia'] ? 'ANOMALIA' : 'NORMAL';
        $severidade = $row['severidade_anomalia'] ? $row['severidade_anomalia'] : '-';
        
        fputcsv($output, [
            date('d/m/Y H:i:s', strtotime($row['data_hora'])),
            $nome_ambiente,
            number_format($row['temperatura'], 2, ',', ''), // Formato brasileiro de decimais
            number_format($row['umidade'], 2, ',', ''),
            $status,
            $severidade
        ], ';');
    }
    fclose($output);
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Relatórios - Sistema IoT</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        :root {
            --primary-color: #1e3a8a;
            --secondary-color: #3b82f6;
        }
        body {
            background: #f4f7f6;
            padding-top: 90px;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
    </style>
</head>
<body>
    <?php include '../views/dashboard/navbar.php'; ?>

    <div class="container mb-5 mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h4 class="fw-bold text-primary mb-0"><i class="bi bi-file-earmark-text-fill me-2"></i>Relatórios de Leituras</h4>
            <a href="relatorio_anual.php" class="btn btn-outline-primary fw-bold shadow-sm">
                <i class="bi bi-graph-up-arrow me-1"></i> Ver Histórico Anual Preditivo
            </a>
            <a href="comparacao.php" class="btn btn-outline-warning fw-bold shadow-sm">
                <i class="bi bi-intersect me-1"></i> Comparar Protótipo vs. Local
            </a>
        </div>

        <!-- Painel de Filtros -->
        <div class="card shadow-sm border-0 mb-4">
            <div class="card-header bg-white border-bottom py-3">
                <h5 class="mb-0 text-primary fw-bold"><i class="bi bi-funnel me-2"></i>Filtros de Pesquisa</h5>
            </div>
            <div class="card-body bg-light p-4">
                <form method="POST" action="relatorios.php" class="row g-3 align-items-end">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                    <div class="col-md-3">
                        <label class="form-label fw-bold">Data Inicial</label>
                        <input type="date" name="data_inicio" class="form-control border-0 shadow-sm" value="<?php echo htmlspecialchars($filtro_data_inicio); ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold">Data Final</label>
                        <input type="date" name="data_fim" class="form-control border-0 shadow-sm" value="<?php echo htmlspecialchars($filtro_data_fim); ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold">Ambiente</label>
                        <select name="ambiente" class="form-select border-0 shadow-sm">
                            <option value="">Todos os Ambientes</option>
                            <?php foreach ($ambientes_disponiveis as $chave => $regra): ?>
                                <option value="<?php echo $chave; ?>" <?php echo $filtro_ambiente === $chave ? 'selected' : ''; ?>>
                                    <?php echo str_replace('_', ' ', $chave); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" name="apenas_anomalias" id="apenas_anomalias" value="1" <?php echo $filtro_anomalias ? 'checked' : ''; ?>>
                            <label class="form-check-label fw-bold text-danger" for="apenas_anomalias">
                                <i class="bi bi-exclamation-triangle-fill me-1"></i> Apenas Anomalias
                            </label>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="submit" name="acao" value="filtrar" class="btn btn-primary w-50 fw-bold">🔍 Filtrar</button>
                            <button type="submit" name="acao" value="exportar_csv" class="btn btn-outline-success w-50 fw-bold"><i class="bi bi-file-earmark-excel"></i> CSV</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Tabela de Resultados -->
        <div class="card shadow-sm border-0 mb-5">
            <div class="card-header text-white d-flex justify-content-between align-items-center py-3" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);">
                <h5 class="mb-0"><i class="bi bi-table me-2"></i>Resultados Encontrados: <?php echo $is_export ? count($leituras) : ($total_registros ?? count($leituras)); ?></h5>
            </div>
            <div class="card-body p-0 table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-light text-secondary small text-uppercase">
                    <tr>
                        <th class="px-4 border-0">Data e Hora</th>
                        <th class="border-0">Ambiente</th>
                        <th class="border-0">Temp. (°C)</th>
                        <th class="border-0">Umid. (%)</th>
                        <th class="border-0">Status</th>
                        <th class="border-0">Severidade</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($leituras as $row): ?>
                        <tr>
                            <td class="px-4 text-muted"><?php echo date('d/m/Y H:i:s', strtotime($row['data_hora'])); ?></td>
                            <td class="fw-bold text-secondary"><?php echo str_replace('_', ' ', $row['dispositivo']); ?></td>
                            <td><?php echo number_format($row['temperatura'], 1, ',', ''); ?>°C</td>
                            <td><?php echo number_format($row['umidade'], 1, ',', ''); ?>%</td>
                            <td>
                                <?php if ($row['eh_anomalia']): ?>
                                    <span class="badge bg-danger">ANOMALIA</span>
                                <?php else: ?>
                                    <span class="badge bg-success">NORMAL</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($row['severidade_anomalia']): ?>
                                    <span class="badge <?php echo $row['severidade_anomalia'] == 'CRÍTICA' ? 'bg-dark' : 'bg-warning text-dark'; ?>">
                                        <?php echo $row['severidade_anomalia']; ?>
                                    </span>
                                <?php else: ?>
                                    -
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (count($leituras) === 0): ?>
                        <tr><td colspan="6" class="text-center py-5 text-muted"><i class="bi bi-inbox fs-2 d-block mb-2"></i>Nenhuma leitura encontrada para os filtros selecionados.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Navegação de Paginação -->
        <?php if (!$is_export && isset($total_paginas) && $total_paginas > 1): ?>
            <div class="card-footer bg-white border-top py-3">
                <nav aria-label="Navegação de páginas">
                    <ul class="pagination justify-content-center mb-0">
                        <li class="page-item <?php echo $pagina_atual <= 1 ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?pagina=<?php echo $pagina_atual - 1; ?>">Anterior</a>
                        </li>
                        <li class="page-item disabled"><span class="page-link text-dark fw-bold">Página <?php echo $pagina_atual; ?> de <?php echo $total_paginas; ?></span></li>
                        <li class="page-item <?php echo $pagina_atual >= $total_paginas ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?pagina=<?php echo $pagina_atual + 1; ?>">Próxima</a>
                        </li>
                    </ul>
                </nav>
            </div>
        <?php endif; ?>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>