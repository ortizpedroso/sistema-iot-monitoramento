<?php
namespace App\Models;

class Usuario {
    private \mysqli $conn;

    public function __construct(\mysqli $conn) {
        $this->conn = $conn;
    }

    public function criarTabela() {
        $sql = "CREATE TABLE IF NOT EXISTS usuarios (
            id INT AUTO_INCREMENT PRIMARY KEY,
            nome VARCHAR(100) NOT NULL,
            usuario VARCHAR(50) NOT NULL UNIQUE,
            senha VARCHAR(255) NOT NULL,
            nivel_acesso VARCHAR(20) DEFAULT 'OPERADOR',
            data_criacao TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )";
        $this->conn->query($sql);

        // Se a tabela estiver vazia, criar usuários padrão
        $resultado = $this->conn->query("SELECT COUNT(*) as total FROM usuarios");
        $row = $resultado->fetch_assoc();
        if ($row['total'] == 0) {
            $senha_admin = password_hash('admin123', PASSWORD_DEFAULT);
            $senha_op = password_hash('operador123', PASSWORD_DEFAULT);
            
            $this->conn->query("INSERT INTO usuarios (nome, usuario, senha, nivel_acesso) VALUES ('Administrador Chefe', 'admin', '{$senha_admin}', 'ADMIN')");
            $this->conn->query("INSERT INTO usuarios (nome, usuario, senha, nivel_acesso) VALUES ('Operador da Planta', 'operador', '{$senha_op}', 'OPERADOR')");
        }
    }

    public function autenticar(string $usuario, string $senha) {
        $stmt = $this->conn->prepare("SELECT * FROM usuarios WHERE usuario = ?");
        $stmt->bind_param('s', $usuario);
        $stmt->execute();
        $resultado = $stmt->get_result();
        if ($row = $resultado->fetch_assoc()) {
            if (password_verify($senha, $row['senha'])) {
                return $row;
            }
        }
        return false;
    }
}
?>