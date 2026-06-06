<?php
namespace App\Models;

class Alerta {
    private \mysqli $conn;
    private string $table = 'alertas';

    public ?int $id = null;
    public ?int $leitura_id = null;
    public ?string $tipo = null;
    public ?string $severidade = null;
    public ?string $mensagem = null;
    public ?string $data_hora = null;
    public ?string $resolvido = null;

    public function __construct(\mysqli $conn) {
        $this->conn = $conn;
    }

    public function criar() {
        $sql = "INSERT INTO {$this->table} 
                (leitura_id, tipo, severidade, mensagem, data_hora, resolvido)
                VALUES (?, ?, ?, ?, NOW(), '0')";

        $stmt = $this->conn->prepare($sql);

        $stmt->bind_param(
            'isss',
            $this->leitura_id,
            $this->tipo,
            $this->severidade,
            $this->mensagem
        );

        if (!$stmt->execute()) {
            throw new \Exception("Erro ao criar alerta: " . $stmt->error);
        }

        $this->id = $this->conn->insert_id;
        $stmt->close();

        return $this->id;
    }

    public function obterTodos($limite = 50) {
        $sql = "SELECT * FROM {$this->table} 
                ORDER BY data_hora DESC 
                LIMIT ?";

        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('i', $limite);
        $stmt->execute();

        $resultado = $stmt->get_result();
        $alertas = [];

        while ($row = $resultado->fetch_assoc()) {
            $alertas[] = $row;
        }

        $stmt->close();
        return $alertas;
    }

    public function obterNaoResolvidos(?string $ambiente = null) {
        if ($ambiente) {
            $sql = "SELECT a.* FROM {$this->table} a
                    INNER JOIN leituras l ON l.id = a.leitura_id
                    WHERE a.resolvido = '0' AND l.dispositivo = ?
                    ORDER BY a.data_hora DESC";
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param('s', $ambiente);
        } else {
            $sql = "SELECT * FROM {$this->table} 
                    WHERE resolvido = '0'
                    ORDER BY data_hora DESC";
            $stmt = $this->conn->prepare($sql);
        }

        $stmt->execute();
        $resultado = $stmt->get_result();
        $alertas = [];

        while ($row = $resultado->fetch_assoc()) {
            $alertas[] = $row;
        }

        $stmt->close();
        return $alertas;
    }

    public function resolver(int $id) {
        $sql = "UPDATE {$this->table} 
                SET resolvido = '1' 
                WHERE id = ?";

        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('i', $id);

        return $stmt->execute();
    }

    public function criarTabela() {
        $sql = "CREATE TABLE IF NOT EXISTS {$this->table} (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    leitura_id INT NOT NULL,
                    tipo VARCHAR(50) NOT NULL,
                    severidade VARCHAR(20) NOT NULL,
                    mensagem TEXT NOT NULL,
                    data_hora TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    resolvido VARCHAR(1) DEFAULT '0',
                    INDEX idx_leitura (leitura_id),
                    INDEX idx_severidade (severidade),
                    INDEX idx_resolvido (resolvido),
                    INDEX idx_data (data_hora)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

        if (!$this->conn->query($sql)) {
            throw new \Exception("Erro ao criar tabela alertas: " . $this->conn->error);
        }

        return true;
    }
}
?>