<?php
session_start();
if (empty($_SESSION['logado'])) {
    header('Location: login.php?restrito=1');
    exit;
}
if (($_SESSION['usuario_nivel'] ?? '') !== 'ADMIN') {
    die('Acesso negado. Apenas administradores podem gerenciar ambientes.');
}

require_once '../config/Autoload.php';

use Config\Database;
use App\Models\Leitura;

$db = new Database();
$conn = $db->connect();
$leituraModel = new Leitura($conn);

$mensagem = '';
$erro = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Processar formulários (Adicionar, Editar, Excluir)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die('Erro de segurança: Token CSRF inválido.');
    }

    $acao = $_POST['acao'] ?? '';

    if ($acao === 'adicionar' || $acao === 'editar') {
        $codigo = $_POST['codigo_dispositivo'] ?? '';
        $nome = $_POST['nome'] ?? '';
        $temp_min = floatval($_POST['temp_min'] ?? 0);
        $temp_max = floatval($_POST['temp_max'] ?? 0);
        $umid_min = floatval($_POST['umid_min'] ?? 0);
        $umid_max = floatval($_POST['umid_max'] ?? 0);
        $prioridade = $_POST['prioridade'] ?? 'BAIXA';
        $normas = $_POST['normas'] ?? '';
        $localizacao = trim($_POST['localizacao'] ?? '');
        $em_manutencao = isset($_POST['em_manutencao']) ? 1 : 0;

        if ($acao === 'adicionar') {
            $stmt = $conn->prepare("INSERT INTO ambientes (codigo_dispositivo, nome, temp_min, temp_max, umid_min, umid_max, prioridade, normas, em_manutencao, localizacao) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param('ssddddssis', $codigo, $nome, $temp_min, $temp_max, $umid_min, $umid_max, $prioridade, $normas, $em_manutencao, $localizacao);
            if ($stmt->execute()) {
                $mensagem = "Ambiente adicionado com sucesso!";
            } else {
                $erro = "Erro ao adicionar: " . $conn->error;
            }
            $stmt->close();
        } else {
            $id = intval($_POST['id']);
            $stmt = $conn->prepare("UPDATE ambientes SET codigo_dispositivo=?, nome=?, temp_min=?, temp_max=?, umid_min=?, umid_max=?, prioridade=?, normas=?, em_manutencao=?, localizacao=? WHERE id=?");
            $stmt->bind_param('ssddddssisi', $codigo, $nome, $temp_min, $temp_max, $umid_min, $umid_max, $prioridade, $normas, $em_manutencao, $localizacao, $id);
            if ($stmt->execute()) {
                $mensagem = "Ambiente atualizado com sucesso!";
            } else {
                $erro = "Erro ao atualizar: " . $conn->error;
            }
            $stmt->close();
        }
    } elseif ($acao === 'excluir') {
        $id = intval($_POST['id']);
        $stmt = $conn->prepare("DELETE FROM ambientes WHERE id=?");
        $stmt->bind_param('i', $id);
        if ($stmt->execute()) {
            $mensagem = "Ambiente excluído com sucesso!";
        } else {
            $erro = "Erro ao excluir: " . $conn->error;
        }
        $stmt->close();
    } elseif ($acao === 'dispensar') {
        $codigo = preg_replace('/[^a-zA-Z0-9_-]/', '', $_POST['codigo_dispositivo'] ?? '');
        if ($codigo) {
            $leituraModel->dispensarDispositivo($codigo);
            $mensagem = "Dispositivo " . htmlspecialchars($codigo) . " dispensado. Ele não aparecerá mais na lista de pendentes.";
        }
    } elseif ($acao === 'restaurar') {
        $codigo = preg_replace('/[^a-zA-Z0-9_-]/', '', $_POST['codigo_dispositivo'] ?? '');
        if ($codigo) {
            $leituraModel->restaurarDispositivo($codigo);
            $mensagem = "Dispositivo " . htmlspecialchars($codigo) . " restaurado à lista de pendentes.";
        }
    }
}

// Buscar todos os ambientes
$ambientes = [];
$resultado = $conn->query("SELECT * FROM ambientes ORDER BY id ASC");
if ($resultado) {
    while ($row = $resultado->fetch_assoc()) {
        $ultima = $leituraModel->obterUltima($row['codigo_dispositivo']);
        $row['ultima_leitura'] = $ultima ? $ultima['data_hora'] : null;
        $ambientes[] = $row;
    }
}

$dispositivosPendentes = $leituraModel->obterDispositivosNaoCadastrados();
$dispositivosIgnorados = $leituraModel->obterDispositivosIgnorados();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestão de Ambientes - Sistema IoT</title>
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
                    <h4 class="fw-bold text-primary mb-0"><i class="bi bi-building-gear me-2"></i>Gestão de Ambientes</h4>
                    <button class="btn btn-primary fw-bold shadow-sm" onclick="novoAmbiente(); abrirModal();">
                        <i class="bi bi-plus-lg me-1"></i> Novo Ambiente
                    </button>
                </div>

        <?php if ($mensagem): ?>
            <div class="alert alert-success shadow-sm"><i class="bi bi-check-circle-fill me-2"></i> <?php echo htmlspecialchars($mensagem); ?></div>
        <?php endif; ?>
        <?php if ($erro): ?>
            <div class="alert alert-danger shadow-sm"><i class="bi bi-exclamation-triangle-fill me-2"></i> <?php echo htmlspecialchars($erro); ?></div>
        <?php endif; ?>

        <?php if (!empty($dispositivosPendentes)): ?>
        <div class="alert alert-warning shadow-sm border-start border-4 border-warning mb-4">
            <h6 class="fw-bold mb-2"><i class="bi bi-cpu me-1"></i> Protótipos aguardando cadastro</h6>
            <p class="small mb-3">Estes IDs foram enviados pelo ESP32. Cadastre como ambiente ou dispense caso não queira monitorar.</p>
            <div class="table-responsive">
                <table class="table table-sm table-bordered bg-white mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>ID do ESP32</th>
                            <th>Última leitura</th>
                            <th>Total</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($dispositivosPendentes as $pend): ?>
                        <tr>
                            <td><code><?php echo htmlspecialchars($pend['dispositivo']); ?></code></td>
                            <td><?php echo date('d/m/Y H:i', strtotime($pend['ultima_leitura'])); ?></td>
                            <td><?php echo (int)$pend['total_leituras']; ?></td>
                            <td class="text-nowrap">
                                <button type="button" class="btn btn-sm btn-warning fw-bold me-1"
                                    onclick="cadastrarDispositivo(<?php echo htmlspecialchars(json_encode($pend['dispositivo'])); ?>)">
                                    <i class="bi bi-plus-circle me-1"></i> Cadastrar
                                </button>
                                <form method="POST" action="ambientes.php" class="d-inline"
                                    onsubmit="return confirm('Dispensar este dispositivo? Ele não aparecerá mais na lista de pendentes.')">
                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                    <input type="hidden" name="acao" value="dispensar">
                                    <input type="hidden" name="codigo_dispositivo" value="<?php echo htmlspecialchars($pend['dispositivo']); ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary">
                                        <i class="bi bi-x-circle me-1"></i> Dispensar
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!empty($dispositivosIgnorados)): ?>
        <div class="mb-4">
            <details>
                <summary class="text-muted small" style="cursor:pointer">
                    <i class="bi bi-eye-slash me-1"></i>
                    <?php echo count($dispositivosIgnorados); ?> dispositivo(s) dispensado(s) — clique para ver
                </summary>
                <div class="card shadow-sm border-0 mt-2">
                    <div class="card-body p-2">
                        <table class="table table-sm mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>ID do ESP32</th>
                                    <th>Dispensado em</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($dispositivosIgnorados as $ign): ?>
                                <tr>
                                    <td><code><?php echo htmlspecialchars($ign['dispositivo']); ?></code></td>
                                    <td><?php echo date('d/m/Y H:i', strtotime($ign['dispensado_em'])); ?></td>
                                    <td>
                                        <form method="POST" action="ambientes.php" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                            <input type="hidden" name="acao" value="restaurar">
                                            <input type="hidden" name="codigo_dispositivo" value="<?php echo htmlspecialchars($ign['dispositivo']); ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-warning">
                                                <i class="bi bi-arrow-counterclockwise me-1"></i> Restaurar
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </details>
        </div>
        <?php endif; ?>

        <div class="row g-4">
            <?php foreach ($ambientes as $amb): ?>
            <div class="col-md-12 col-xl-6">
                <div class="card shadow-sm border-0 h-100">
                    <div class="card-header bg-white border-bottom-0 pt-3 pb-0 d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <h6 class="fw-bold mb-0 text-dark text-break"><?php echo htmlspecialchars($amb['codigo_dispositivo']); ?></h6>
                        <div class="d-flex gap-1 flex-wrap">
                            <?php 
                            $status_badge = '<span class="badge bg-secondary" title="Nenhuma leitura"><i class="bi bi-dash-circle"></i> Sem Dados</span>';
                            if ($amb['em_manutencao']) {
                                $status_badge = '<span class="badge bg-warning text-dark"><i class="bi bi-tools"></i> Manutenção</span>';
                            } elseif ($amb['ultima_leitura']) {
                                $agora = new DateTime();
                                $dataUltima = new DateTime($amb['ultima_leitura']);
                                $minutos = ($agora->getTimestamp() - $dataUltima->getTimestamp()) / 60;
                                if ($minutos > 15) {
                                    $status_badge = '<span class="badge bg-danger" title="Sem dados há ' . floor($minutos) . ' min"><i class="bi bi-wifi-off"></i> Offline</span>';
                                } else {
                                    $status_badge = '<span class="badge bg-success" title="Enviando dados"><i class="bi bi-wifi"></i> Online</span>';
                                }
                            }
                            echo $status_badge;
                            ?>
                            <span class="badge bg-<?php echo $amb['prioridade'] == 'CRÍTICA' ? 'danger' : ($amb['prioridade'] == 'ALTA' ? 'warning text-dark' : 'secondary'); ?>">
                                <?php echo htmlspecialchars($amb['prioridade']); ?>
                            </span>
                        </div>
                    </div>
                    <div class="card-body">
                        <p class="text-muted small mb-3 border-bottom pb-2">👉 <?php echo htmlspecialchars($amb['nome']); ?></p>
                        <?php if (!empty($amb['localizacao'])): ?>
                        <p class="text-muted small mb-2"><i class="bi bi-geo-alt me-1"></i> <?php echo htmlspecialchars($amb['localizacao']); ?></p>
                        <?php endif; ?>
                        
                        <div class="d-flex justify-content-between mb-2 small">
                            <span class="text-secondary"><i class="bi bi-thermometer-half text-danger"></i> Temp:</span>
                            <span class="fw-bold"><?php echo htmlspecialchars($amb['temp_min']); ?>°C a <?php echo htmlspecialchars($amb['temp_max']); ?>°C</span>
                        </div>
                        <div class="d-flex justify-content-between mb-3 small">
                            <span class="text-secondary"><i class="bi bi-droplet-half text-info"></i> Umid:</span>
                            <span class="fw-bold"><?php echo htmlspecialchars($amb['umid_min']); ?>% a <?php echo htmlspecialchars($amb['umid_max']); ?>%</span>
                        </div>
                        <div class="mb-3 small">
                            <span class="badge bg-dark w-100 text-start py-2"><i class="bi bi-file-earmark-text me-1"></i> <?php echo htmlspecialchars($amb['normas']); ?></span>
                        </div>
                    </div>
                    <div class="card-footer bg-white border-top-0 pb-3 d-flex justify-content-end gap-2">
                        <button class="btn btn-sm btn-outline-primary" onclick='editarAmbiente(<?php echo json_encode($amb); ?>)'>
                            <i class="bi bi-pencil-square"></i> Editar
                        </button>
                        <form method="POST" class="d-inline" onsubmit="return confirm('Tem certeza que deseja excluir o ambiente <?php echo htmlspecialchars($amb['codigo_dispositivo']); ?>?');">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="acao" value="excluir">
                            <input type="hidden" name="id" value="<?php echo $amb['id']; ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i> Excluir</button>
                        </form>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
            </div>
        </div>
    </div>

    <!-- Modal Adicionar/Editar Ambiente -->
    <div class="modal fade" id="modalAmbiente" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content border-0 shadow">
                <div class="modal-header text-white" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);">
                    <h5 class="modal-title" id="modalTitulo"><i class="bi bi-gear me-2"></i>Configurar Ambiente</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <form method="POST" action="ambientes.php">
                    <div class="modal-body p-4">
                        <input type="hidden" name="acao" id="acaoForm" value="adicionar">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                        <input type="hidden" name="id" id="id" value="">

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-bold small text-secondary">ID do Dispositivo (ESP32)</label>
                                <input type="text" class="form-control font-monospace" name="codigo_dispositivo" id="codigo_dispositivo" required placeholder="ESP32_AABBCCDDEEFF" pattern="[A-Za-z0-9_-]+">
                                <div class="form-text">Copie do Serial Monitor do ESP32 (ex: <code>ESP32_24D7C8A1B2C3</code>). O nome do ambiente (CGAF, etc.) você define no campo ao lado.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold small text-secondary">Nome Real do Ambiente</label>
                                <input type="text" class="form-control" name="nome" id="nome" required placeholder="Ex: Laboratório Químico">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold small text-secondary">Localização Física</label>
                                <input type="text" class="form-control" name="localizacao" id="localizacao" placeholder="Ex: Bloco A — Sala 12">
                                <div class="form-text">Usado para identificar onde o equipamento está instalado.</div>
                            </div>
                            
                            <div class="col-12 mt-4 border-top pt-3"><h6 class="fw-bold text-dark">Limites Aceitáveis</h6></div>
                            
                            <div class="col-md-3">
                                <label class="form-label fw-bold small text-secondary">Temp. Mínima</label>
                                <input type="number" step="0.1" class="form-control" name="temp_min" id="temp_min" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-bold small text-secondary">Temp. Máxima</label>
                                <input type="number" step="0.1" class="form-control" name="temp_max" id="temp_max" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-bold small text-secondary">Umid. Mínima</label>
                                <input type="number" step="0.1" class="form-control" name="umid_min" id="umid_min" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-bold small text-secondary">Umid. Máxima</label>
                                <input type="number" step="0.1" class="form-control" name="umid_max" id="umid_max" required>
                            </div>

                            <div class="col-12 mt-4 border-top pt-3"><h6 class="fw-bold text-dark">Classificação e Normas</h6></div>

                            <div class="col-md-6">
                                <label class="form-label fw-bold small text-secondary">Prioridade de Alerta</label>
                                <select class="form-select" name="prioridade" id="prioridade" required>
                                    <option value="BAIXA">BAIXA (Aviso simples)</option>
                                    <option value="MÉDIA">MÉDIA (Atenção requerida)</option>
                                    <option value="ALTA">ALTA (Intervenção rápida)</option>
                                    <option value="CRÍTICA">CRÍTICA (Risco imediato)</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold small text-secondary">Normas/Regulamentações</label>
                                <input type="text" class="form-control" name="normas" id="normas" required placeholder="Ex: NR-15, RDC-216">
                            </div>
                            <div class="col-md-12 mt-3">
                                <div class="form-check form-switch border p-3 rounded bg-light">
                                    <input class="form-check-input ms-0 me-2 mt-1" type="checkbox" name="em_manutencao" id="em_manutencao" value="1">
                                    <label class="form-check-label fw-bold text-danger" for="em_manutencao"><i class="bi bi-tools me-1"></i> Modo de Manutenção (Desativar Alertas)</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light border-top-0">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-1"></i> Salvar Ambiente</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function novoAmbiente() {
            document.getElementById('acaoForm').value = 'adicionar';
            document.getElementById('modalTitulo').innerHTML = '<i class="bi bi-plus-circle me-2"></i>Cadastrar Novo Ambiente';
            document.getElementById('id').value = '';
            document.querySelectorAll('#modalAmbiente input[type=text], #modalAmbiente input[type=number]').forEach(el => el.value = '');
            document.getElementById('em_manutencao').checked = false;
        }

        function abrirModal() {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('modalAmbiente')).show();
        }

        function cadastrarDispositivo(codigo) {
            novoAmbiente();
            document.getElementById('codigo_dispositivo').value = codigo;
            abrirModal();
            setTimeout(() => document.getElementById('nome').focus(), 400);
        }

        function editarAmbiente(amb) {
            document.getElementById('acaoForm').value = 'editar';
            document.getElementById('modalTitulo').innerHTML = '<i class="bi bi-pencil-square me-2"></i>Editar Ambiente';
            Object.keys(amb).forEach(key => {
                const el = document.getElementById(key);
                if (el && el.type !== 'checkbox') el.value = amb[key] ?? '';
            });
            document.getElementById('em_manutencao').checked = amb.em_manutencao == 1;
            abrirModal();
        }
    </script>
</body>
</html>