<?php
session_start();
if (empty($_SESSION['logado'])) {
    header('Location: login.php?restrito=1');
    exit;
}
if (($_SESSION['usuario_nivel'] ?? '') !== 'ADMIN') {
    die('Acesso negado. Somente Administradores podem inserir leituras manuais.');
}

require_once '../config/Autoload.php';

use Config\Database;
use App\Services\DeteccaoAnomaliaService;

$db = new Database();
$conn = $db->connect();

$ambientesDisponiveis = DeteccaoAnomaliaService::obterRegras($conn);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$mensagem = '';
$erro = '';
$inseridos = 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die('Erro de segurança: Token CSRF inválido.');
    }

    $dispositivo = preg_replace('/[^a-zA-Z0-9_-]/', '', $_POST['dispositivo'] ?? '');
    $linhas = $_POST['linhas'] ?? [];

    if (empty($dispositivo)) {
        $erro = 'Selecione um ambiente.';
    } elseif (empty($linhas)) {
        $erro = 'Nenhuma leitura informada.';
    } else {
        $stmt = $conn->prepare(
            "INSERT INTO leituras (temperatura, umidade, dispositivo, eh_anomalia, severidade_anomalia, data_hora)
             VALUES (?, ?, ?, '0', NULL, ?)"
        );

        foreach ($linhas as $linha) {
            $temp  = floatval($linha['temperatura'] ?? '');
            $umid  = floatval($linha['umidade'] ?? '');
            $dthr  = trim($linha['data_hora'] ?? '');

            if ($temp == 0 && $umid == 0) continue;
            if (empty($dthr)) continue;

            // Converte dd/mm/aaaa hh:mm → aaaa-mm-dd hh:mm:ss
            if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})\s(\d{2}:\d{2})$/', $dthr, $m)) {
                $dthr = "{$m[3]}-{$m[2]}-{$m[1]} {$m[4]}:00";
            } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}/', $dthr)) {
                continue;
            }

            $stmt->bind_param('ddss', $temp, $umid, $dispositivo, $dthr);
            $stmt->execute();
            $inseridos++;
        }

        $stmt->close();

        if ($inseridos > 0) {
            $mensagem = "{$inseridos} leitura(s) inserida(s) com sucesso para o ambiente <strong>{$dispositivo}</strong>.";
        } else {
            $erro = 'Nenhuma leitura válida foi encontrada. Verifique os campos preenchidos.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inserir Leituras Manuais - Sistema IoT</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        :root { --primary-color: #1e3a8a; --secondary-color: #3b82f6; }
        body { background-color: #f4f7f6; padding-top: 90px; font-family: 'Segoe UI', sans-serif; }
        th { white-space: nowrap; }
        .linha-leitura td { vertical-align: middle; }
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

                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h4 class="fw-bold text-primary mb-0">
                        <i class="bi bi-pencil-square me-2"></i>Inserir Leituras Manuais
                    </h4>
                </div>

                <div class="alert alert-info border-start border-4 border-info shadow-sm mb-4">
                    <h6 class="fw-bold mb-1"><i class="bi bi-info-circle me-1"></i> Para que serve esta página?</h6>
                    <p class="mb-1 small">Use para registrar leituras de <strong>equipamentos de referência</strong> (ex.: CAREL do MPERR, equipamento oficial da CGAF) com data e hora exatas, permitindo comparação lado a lado com o protótipo ESP32 na página <a href="comparacao.php">Comparação</a>.</p>
                    <p class="mb-0 small"><strong>Passo a passo:</strong> 1. Crie o ambiente em <a href="ambientes.php">Ambientes</a> (ex.: <code>CAREL_MPERR</code>). &nbsp;2. Insira as leituras aqui. &nbsp;3. Compare em <a href="comparacao.php">Comparação</a>.</p>
                </div>

                <?php if ($mensagem): ?>
                    <div class="alert alert-success shadow-sm"><i class="bi bi-check-circle-fill me-2"></i><?php echo $mensagem; ?></div>
                <?php endif; ?>
                <?php if ($erro): ?>
                    <div class="alert alert-danger shadow-sm"><i class="bi bi-exclamation-triangle-fill me-2"></i><?php echo htmlspecialchars($erro); ?></div>
                <?php endif; ?>

                <div class="card shadow-sm border-0">
                    <div class="card-header bg-white fw-bold pt-3">
                        <i class="bi bi-table me-2 text-primary"></i>Planilha de Leituras
                    </div>
                    <div class="card-body">
                        <form method="POST" action="inserir_manual.php" id="formManual">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

                            <div class="row g-3 mb-4">
                                <div class="col-md-6">
                                    <label class="form-label fw-bold small text-secondary">Ambiente (Dispositivo de Referência)</label>
                                    <select class="form-select" name="dispositivo" required>
                                        <option value="">— Selecione —</option>
                                        <?php foreach ($ambientesDisponiveis as $codigo => $regra): ?>
                                            <option value="<?php echo htmlspecialchars($codigo); ?>"
                                                <?php echo (($_POST['dispositivo'] ?? '') === $codigo) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($regra['nome']); ?> (<?php echo htmlspecialchars($codigo); ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="form-text">Se o equipamento de referência ainda não aparece, <a href="ambientes.php">cadastre-o primeiro</a>.</div>
                                </div>
                                <div class="col-md-6 d-flex align-items-end">
                                    <div class="w-100">
                                        <label class="form-label fw-bold small text-secondary">Preencher data/hora automaticamente</label>
                                        <div class="input-group">
                                            <input type="text" class="form-control" id="dtBase" placeholder="05/05/2026 12:25">
                                            <input type="number" class="form-control" id="intervaloSeg" placeholder="30" min="1" style="max-width:90px">
                                            <span class="input-group-text small">seg</span>
                                            <button type="button" class="btn btn-outline-secondary" onclick="preencherDatas()">
                                                <i class="bi bi-clock"></i> Preencher
                                            </button>
                                        </div>
                                        <div class="form-text">Data inicial + intervalo → preenche a coluna Data/Hora em sequência.</div>
                                    </div>
                                </div>

                                <!-- Preenchimento em massa de temperatura e umidade -->
                                <div class="col-12">
                                    <div class="card border-0 bg-light p-3">
                                        <p class="fw-bold small text-secondary mb-2">
                                            <i class="bi bi-magic me-1"></i> Preencher Temperatura e Umidade em todos os campos
                                        </p>
                                        <div class="row g-2 align-items-end">
                                            <div class="col-auto">
                                                <label class="form-label small mb-1">Temperatura (°C)</label>
                                                <input type="number" step="0.1" class="form-control form-control-sm" id="tempPadrao" placeholder="19.5" style="width:110px">
                                            </div>
                                            <div class="col-auto">
                                                <label class="form-label small mb-1">Umidade (%)</label>
                                                <input type="number" step="0.1" class="form-control form-control-sm" id="umidPadrao" placeholder="45.0" style="width:110px">
                                            </div>
                                            <div class="col-auto">
                                                <label class="form-label small mb-1 d-block">Aplicar em</label>
                                                <div class="btn-group btn-group-sm">
                                                    <button type="button" class="btn btn-primary" onclick="preencherValores('todos')">
                                                        <i class="bi bi-check-all me-1"></i> Todos
                                                    </button>
                                                    <button type="button" class="btn btn-outline-primary" onclick="preencherValores('vazios')">
                                                        <i class="bi bi-input-cursor me-1"></i> Só vazios
                                                    </button>
                                                </div>
                                            </div>
                                            <div class="col">
                                                <p class="text-muted small mb-0 mt-2">
                                                    Preenche todos com o mesmo valor. Edite individualmente as linhas que forem diferentes antes de salvar.
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="table-responsive">
                                <table class="table table-bordered table-sm align-middle" id="tabelaLeituras">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width:50px">#</th>
                                            <th>Data/Hora <small class="text-muted fw-normal">(dd/mm/aaaa hh:mm)</small></th>
                                            <th style="width:160px">Temperatura (°C)</th>
                                            <th style="width:160px">Umidade (%)</th>
                                            <th style="width:50px"></th>
                                        </tr>
                                    </thead>
                                    <tbody id="corpoTabela">
                                        <?php
                                        $qtd = max(10, count($_POST['linhas'] ?? []));
                                        for ($i = 0; $i < $qtd; $i++):
                                            $l = $_POST['linhas'][$i] ?? [];
                                        ?>
                                        <tr class="linha-leitura">
                                            <td class="text-center text-muted small num-linha"><?php echo $i + 1; ?></td>
                                            <td>
                                                <input type="text" class="form-control form-control-sm campo-data"
                                                    name="linhas[<?php echo $i; ?>][data_hora]"
                                                    value="<?php echo htmlspecialchars($l['data_hora'] ?? ''); ?>"
                                                    placeholder="05/05/2026 12:25">
                                            </td>
                                            <td>
                                                <input type="number" step="0.1" class="form-control form-control-sm"
                                                    name="linhas[<?php echo $i; ?>][temperatura]"
                                                    value="<?php echo htmlspecialchars($l['temperatura'] ?? ''); ?>"
                                                    placeholder="19.5">
                                            </td>
                                            <td>
                                                <input type="number" step="0.1" class="form-control form-control-sm"
                                                    name="linhas[<?php echo $i; ?>][umidade]"
                                                    value="<?php echo htmlspecialchars($l['umidade'] ?? ''); ?>"
                                                    placeholder="45.0">
                                            </td>
                                            <td class="text-center">
                                                <button type="button" class="btn btn-sm btn-outline-danger py-0" onclick="removerLinha(this)" title="Remover">
                                                    <i class="bi bi-x"></i>
                                                </button>
                                            </td>
                                        </tr>
                                        <?php endfor; ?>
                                    </tbody>
                                </table>
                            </div>

                            <div class="d-flex gap-2 mt-3">
                                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="adicionarLinhas(5)">
                                    <i class="bi bi-plus-lg me-1"></i>+ 5 linhas
                                </button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="adicionarLinhas(10)">
                                    <i class="bi bi-plus-lg me-1"></i>+ 10 linhas
                                </button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="adicionarLinhas(50)">
                                    <i class="bi bi-plus-lg me-1"></i>+ 50 linhas
                                </button>
                                <button type="button" class="btn btn-outline-danger btn-sm ms-auto" onclick="limparTabela()">
                                    <i class="bi bi-trash me-1"></i>Limpar tudo
                                </button>
                            </div>

                            <hr>
                            <div class="d-flex justify-content-end">
                                <button type="submit" class="btn btn-primary px-5 fw-bold">
                                    <i class="bi bi-save me-2"></i>Salvar Leituras
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    let totalLinhas = <?php echo $qtd; ?>;

    function adicionarLinhas(qtd) {
        const corpo = document.getElementById('corpoTabela');
        for (let i = 0; i < qtd; i++) {
            const idx = totalLinhas++;
            const tr = document.createElement('tr');
            tr.className = 'linha-leitura';
            tr.innerHTML = `
                <td class="text-center text-muted small num-linha">${totalLinhas}</td>
                <td><input type="text" class="form-control form-control-sm campo-data" name="linhas[${idx}][data_hora]" placeholder="05/05/2026 12:25" maxlength="16" inputmode="numeric"></td>
                <td><input type="number" step="0.1" class="form-control form-control-sm" name="linhas[${idx}][temperatura]" placeholder="19.5"></td>
                <td><input type="number" step="0.1" class="form-control form-control-sm" name="linhas[${idx}][umidade]" placeholder="45.0"></td>
                <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger py-0" onclick="removerLinha(this)"><i class="bi bi-x"></i></button></td>`;
            corpo.appendChild(tr);
            // aplica máscara no campo de data recém-criado
            aplicarMascara(tr.querySelector('.campo-data'));
        }
        renumerar();
    }

    function removerLinha(btn) {
        btn.closest('tr').remove();
        renumerar();
    }

    function limparTabela() {
        if (!confirm('Limpar todas as leituras da tabela?')) return;
        document.getElementById('corpoTabela').innerHTML = '';
        totalLinhas = 0;
        adicionarLinhas(10);
    }

    function renumerar() {
        document.querySelectorAll('.num-linha').forEach((el, i) => el.textContent = i + 1);
    }

    function preencherValores(modo) {
        const temp = document.getElementById('tempPadrao').value.trim();
        const umid = document.getElementById('umidPadrao').value.trim();

        if (temp === '' && umid === '') {
            alert('Informe ao menos a temperatura ou a umidade para preencher.');
            return;
        }

        const linhas = document.querySelectorAll('#corpoTabela tr.linha-leitura');
        let alteradas = 0;

        linhas.forEach(tr => {
            const inTemp = tr.querySelector('input[name$="[temperatura]"]');
            const inUmid = tr.querySelector('input[name$="[umidade]"]');

            if (temp !== '') {
                if (modo === 'todos' || (modo === 'vazios' && inTemp.value.trim() === '')) {
                    inTemp.value = temp;
                    inTemp.style.background = '#fffbe6';
                    alteradas++;
                }
            }
            if (umid !== '') {
                if (modo === 'todos' || (modo === 'vazios' && inUmid.value.trim() === '')) {
                    inUmid.value = umid;
                    inUmid.style.background = '#fffbe6';
                }
            }
        });

        // Remove destaque visual após 2 segundos
        setTimeout(() => {
            document.querySelectorAll('#corpoTabela input').forEach(el => el.style.background = '');
        }, 2000);
    }

    // Máscara dd/mm/aaaa hh:mm — aplicada em qualquer input .campo-data
    function mascaraDataHora(e) {
        const input = e.target;
        let v = input.value.replace(/\D/g, '').substring(0, 12); // só dígitos, máx 12
        let r = '';
        if (v.length > 0)  r += v.substring(0, 2);
        if (v.length >= 3) r += '/' + v.substring(2, 4);
        if (v.length >= 5) r += '/' + v.substring(4, 8);
        if (v.length >= 9) r += ' ' + v.substring(8, 10);
        if (v.length >= 11) r += ':' + v.substring(10, 12);
        input.value = r;
    }

    function aplicarMascara(input) {
        input.addEventListener('input', mascaraDataHora);
        input.setAttribute('maxlength', '16');
        input.setAttribute('placeholder', '05/05/2026 12:25');
        input.setAttribute('inputmode', 'numeric');
    }

    // Aplica nas linhas já existentes na carga da página
    document.querySelectorAll('.campo-data').forEach(aplicarMascara);

    // Aplica também no campo da data base do preenchimento automático
    const dtBaseEl = document.getElementById('dtBase');
    if (dtBaseEl) aplicarMascara(dtBaseEl);

    function preencherDatas() {
        const base = document.getElementById('dtBase').value.trim();
        const intervalo = parseInt(document.getElementById('intervaloSeg').value) || 30;

        if (!base) { alert('Informe a data/hora inicial.'); return; }

        // Parse dd/mm/aaaa hh:mm
        const m = base.match(/^(\d{2})\/(\d{2})\/(\d{4})\s(\d{2}):(\d{2})$/);
        if (!m) { alert('Use o formato dd/mm/aaaa hh:mm'); return; }

        let ts = new Date(`${m[3]}-${m[2]}-${m[1]}T${m[4]}:${m[5]}:00`);

        document.querySelectorAll('.campo-data').forEach(input => {
            const dd   = String(ts.getDate()).padStart(2,'0');
            const mm   = String(ts.getMonth()+1).padStart(2,'0');
            const yyyy = ts.getFullYear();
            const hh   = String(ts.getHours()).padStart(2,'0');
            const min  = String(ts.getMinutes()).padStart(2,'0');
            input.value = `${dd}/${mm}/${yyyy} ${hh}:${min}`;
            ts = new Date(ts.getTime() + intervalo * 1000);
        });
    }
    </script>
</body>
</html>
