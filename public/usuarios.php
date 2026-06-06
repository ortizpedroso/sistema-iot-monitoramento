<?php
session_start();
if (empty($_SESSION['logado'])) {
    header('Location: login.php?restrito=1');
    exit;
}
if (($_SESSION['usuario_nivel'] ?? '') !== 'ADMIN') {
    die('Acesso negado. Apenas administradores podem gerenciar usuários.');
}

require_once '../config/Autoload.php';

use Config\Database;

$db = new Database();
$conn = $db->connect();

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

    if ($acao === 'adicionar') {
        $nome = $_POST['nome'] ?? '';
        $usuario = $_POST['usuario'] ?? '';
        $senha = $_POST['senha'] ?? '';
        $nivel_acesso = $_POST['nivel_acesso'] ?? 'OPERADOR';

        $senha_hash = password_hash($senha, PASSWORD_DEFAULT);

        $stmt = $conn->prepare("INSERT INTO usuarios (nome, usuario, senha, nivel_acesso) VALUES (?, ?, ?, ?)");
        $stmt->bind_param('ssss', $nome, $usuario, $senha_hash, $nivel_acesso);
        if ($stmt->execute()) {
            $mensagem = "Usuário cadastrado com sucesso!";
        } else {
            $erro = "Erro ao cadastrar (O nome de usuário já existe?): " . $conn->error;
        }
        $stmt->close();

    } elseif ($acao === 'editar') {
        $id = intval($_POST['id']);
        $nome = $_POST['nome'] ?? '';
        $usuario = $_POST['usuario'] ?? '';
        $nivel_acesso = $_POST['nivel_acesso'] ?? 'OPERADOR';
        $senha = $_POST['senha'] ?? '';

        if (!empty($senha)) {
            $senha_hash = password_hash($senha, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE usuarios SET nome=?, usuario=?, senha=?, nivel_acesso=? WHERE id=?");
            $stmt->bind_param('ssssi', $nome, $usuario, $senha_hash, $nivel_acesso, $id);
        } else {
            $stmt = $conn->prepare("UPDATE usuarios SET nome=?, usuario=?, nivel_acesso=? WHERE id=?");
            $stmt->bind_param('sssi', $nome, $usuario, $nivel_acesso, $id);
        }

        if ($stmt->execute()) {
            $mensagem = "Usuário atualizado com sucesso!";
            // Se o usuário editou a si mesmo, atualiza a sessão imediatamente
            if ($id === ($_SESSION['usuario_id'] ?? 0)) {
                $_SESSION['usuario_nome'] = $nome;
                $_SESSION['usuario_nivel'] = $nivel_acesso;
                $_SESSION['usuario_login'] = $usuario;
            }
        } else {
            $erro = "Erro ao atualizar: " . $conn->error;
        }
        $stmt->close();

    } elseif ($acao === 'excluir') {
        $id = intval($_POST['id']);
        
        // Trava de Segurança: Não deixar o usuário logado se deletar
        if ($id === ($_SESSION['usuario_id'] ?? 0)) {
            $erro = "Ação bloqueada! Você não pode excluir a sua própria conta enquanto estiver logado.";
        } else {
            $stmt = $conn->prepare("DELETE FROM usuarios WHERE id=?");
            $stmt->bind_param('i', $id);
            if ($stmt->execute()) {
                $mensagem = "Usuário excluído do sistema!";
            } else {
                $erro = "Erro ao excluir: " . $conn->error;
            }
            $stmt->close();
        }
    }
}

// Buscar todos os usuários
$usuarios = [];
$resultado = $conn->query("SELECT id, nome, usuario, nivel_acesso, data_criacao FROM usuarios ORDER BY id ASC");
if ($resultado) {
    while ($row = $resultado->fetch_assoc()) {
        $usuarios[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestão de Usuários - Sistema IoT</title>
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
                    <h4 class="fw-bold text-primary mb-0"><i class="bi bi-people-fill me-2"></i>Gestão de Usuários</h4>
                    <button class="btn btn-primary fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#modalUsuario" onclick="novoUsuario()">
                        <i class="bi bi-person-plus-fill me-1"></i> Novo Usuário
                    </button>
                </div>

        <?php if ($mensagem): ?>
            <div class="alert alert-success shadow-sm"><i class="bi bi-check-circle-fill me-2"></i> <?php echo htmlspecialchars($mensagem); ?></div>
        <?php endif; ?>
        <?php if ($erro): ?>
            <div class="alert alert-danger shadow-sm"><i class="bi bi-exclamation-triangle-fill me-2"></i> <?php echo htmlspecialchars($erro); ?></div>
        <?php endif; ?>

        <div class="card shadow-sm border-0 mb-5">
            <div class="card-body p-0 table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-light text-secondary small text-uppercase">
                        <tr>
                            <th class="px-4 border-0">ID</th>
                            <th class="border-0">Nome Completo</th>
                            <th class="border-0">Usuário (Login)</th>
                            <th class="border-0">Nível de Acesso</th>
                            <th class="border-0">Cadastrado em</th>
                            <th class="border-0 text-end px-4">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($usuarios as $usr): ?>
                        <tr>
                            <td class="px-4"><strong>#<?php echo $usr['id']; ?></strong></td>
                            <td class="fw-bold text-dark"><?php echo htmlspecialchars($usr['nome']); ?></td>
                            <td class="text-secondary"><?php echo htmlspecialchars($usr['usuario']); ?></td>
                            <td>
                                <span class="badge bg-<?php echo $usr['nivel_acesso'] == 'ADMIN' ? 'primary' : 'secondary'; ?>">
                                    <?php echo htmlspecialchars($usr['nivel_acesso']); ?>
                                </span>
                            </td>
                            <td class="text-muted small"><?php echo date('d/m/Y H:i', strtotime($usr['data_criacao'])); ?></td>
                            <td class="text-end px-4">
                                <button class="btn btn-sm btn-outline-primary me-1" onclick='editarUsuario(<?php echo json_encode($usr); ?>)'>
                                    <i class="bi bi-pencil-square"></i>
                                </button>
                                <form method="POST" class="d-inline" onsubmit="return confirm('Tem certeza que deseja excluir o usuário <?php echo htmlspecialchars($usr['nome']); ?>?');">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                    <input type="hidden" name="acao" value="excluir">
                                    <input type="hidden" name="id" value="<?php echo $usr['id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" <?php echo ($usr['id'] == $_SESSION['usuario_id']) ? 'disabled title="Você não pode excluir a si mesmo"' : ''; ?>><i class="bi bi-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
            </div>
        </div>
    </div>

    <!-- Modal Adicionar/Editar Usuário -->
    <div class="modal fade" id="modalUsuario" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content border-0 shadow">
                <div class="modal-header text-white" style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);">
                    <h5 class="modal-title" id="modalTitulo"><i class="bi bi-person-plus me-2"></i>Cadastrar Usuário</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <form method="POST" action="usuarios.php">
                    <div class="modal-body p-4">
                        <input type="hidden" name="acao" id="acaoForm" value="adicionar">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                        <input type="hidden" name="id" id="id" value="">

                        <div class="mb-3">
                            <label class="form-label fw-bold small text-secondary">Nome Completo</label>
                            <input type="text" class="form-control" name="nome" id="nome" required placeholder="Ex: João da Silva">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold small text-secondary">Usuário (Login)</label>
                            <input type="text" class="form-control" name="usuario" id="usuario" required placeholder="Ex: joao.silva">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold small text-secondary">Senha de Acesso</label>
                            <input type="password" class="form-control" name="senha" id="senha" required>
                            <div class="form-text" id="senhaHelp">Atenção: Na edição, se não quiser alterar a senha, deixe este campo em branco.</div>
                        </div>
                        <div class="mb-4">
                            <label class="form-label fw-bold small text-secondary">Nível de Acesso (Permissões)</label>
                            <select class="form-select border-primary bg-light" name="nivel_acesso" id="nivel_acesso" required>
                                <option value="OPERADOR">OPERADOR (Pode visualizar Relatórios e Dashboard)</option>
                                <option value="ADMIN">ADMINISTRADOR (Acesso total ao sistema)</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer bg-light border-top-0">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-1"></i> Salvar</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function novoUsuario() {
            document.getElementById('acaoForm').value = 'adicionar';
            document.getElementById('modalTitulo').innerHTML = '<i class="bi bi-person-plus me-2"></i>Cadastrar Novo Usuário';
            document.getElementById('id').value = '';
            document.getElementById('nome').value = '';
            document.getElementById('usuario').value = '';
            document.getElementById('senha').value = '';
            document.getElementById('nivel_acesso').value = 'OPERADOR';
            
            // Senha é obrigatória no cadastro novo
            document.getElementById('senha').setAttribute('required', 'required');
        }

        function editarUsuario(user) {
            document.getElementById('acaoForm').value = 'editar';
            document.getElementById('modalTitulo').innerHTML = '<i class="bi bi-pencil-square me-2"></i>Editar Usuário';
            
            document.getElementById('id').value = user.id;
            document.getElementById('nome').value = user.nome;
            document.getElementById('usuario').value = user.usuario;
            document.getElementById('nivel_acesso').value = user.nivel_acesso;
            document.getElementById('senha').value = ''; // Sempre limpo por segurança
            
            // Senha NÃO é obrigatória na edição (Se deixar em branco, não muda no banco)
            document.getElementById('senha').removeAttribute('required');
            
            new bootstrap.Modal(document.getElementById('modalUsuario')).show();
        }
    </script>
</body>
</html>