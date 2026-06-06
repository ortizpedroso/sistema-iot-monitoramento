<?php
namespace App\Models;

class Leitura {
    public const LIMITE_PERIODO = 500;

    private \mysqli $conn;
    private string $table = 'leituras';

    public ?int $id = null;
    public ?float $temperatura = null;
    public ?float $umidade = null;
    public ?string $dispositivo = null;
    public ?string $data_hora = null;
    public ?string $eh_anomalia = null;
    public ?string $severidade_anomalia = null;

    public function __construct(\mysqli $conn) {
        $this->conn = $conn;
    }

    public function criarTabela() {
        $sql = "CREATE TABLE IF NOT EXISTS {$this->table} (
            id INT PRIMARY KEY AUTO_INCREMENT,
            temperatura FLOAT NOT NULL,
            umidade FLOAT NOT NULL,
            dispositivo VARCHAR(50) NOT NULL,
            eh_anomalia VARCHAR(1) DEFAULT '0',
            severidade_anomalia VARCHAR(20),
            data_hora TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_data (data_hora),
            INDEX idx_dispositivo (dispositivo),
            INDEX idx_anomalia (eh_anomalia),
            INDEX idx_dispositivo_data (dispositivo, data_hora DESC)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

        if (!$this->conn->query($sql)) {
            throw new \Exception("Erro ao criar tabela: " . $this->conn->error);
        }

        $this->sincronizarCollationDispositivo();
        return true;
    }

    /** Alinha collation de dispositivo com ambientes.codigo_dispositivo (evita erro no JOIN). */
    private function sincronizarCollationDispositivo(): void {
        try {
            $this->conn->query(
                "ALTER TABLE {$this->table}
                 MODIFY dispositivo VARCHAR(50)
                 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL"
            );
        } catch (\mysqli_sql_exception $e) {
            // Coluna já alinhada — ignora
        }
    }

    public function salvar() {
        $sql = "INSERT INTO {$this->table} 
                (temperatura, umidade, dispositivo, eh_anomalia, severidade_anomalia) 
                VALUES (?, ?, ?, ?, ?)";

        $stmt = $this->conn->prepare($sql);

        if (!$stmt) {
            throw new \Exception("Erro ao preparar: " . $this->conn->error);
        }

        $stmt->bind_param(
            'ddsss',
            $this->temperatura,
            $this->umidade,
            $this->dispositivo,
            $this->eh_anomalia,
            $this->severidade_anomalia
        );

        if (!$stmt->execute()) {
            throw new \Exception("Erro ao inserir: " . $stmt->error);
        }

        $this->id = $this->conn->insert_id;
        $stmt->close();

        return $this->id;
    }

    public function obterTodas($limite = 100, $ambiente = null) {
        $sql = "SELECT * FROM {$this->table}";

        if ($ambiente) {
            $sql .= " WHERE dispositivo = ?";
        }

        $sql .= " ORDER BY data_hora DESC LIMIT ?";

        $stmt = $this->conn->prepare($sql);

        if ($ambiente) {
            $stmt->bind_param('si', $ambiente, $limite);
        } else {
            $stmt->bind_param('i', $limite);
        }

        $stmt->execute();
        
        $resultado = $stmt->get_result()->fetch_all(\MYSQLI_ASSOC);
        $stmt->close(); // Libera a memória no banco de dados
        
        return $resultado;
    }

    public function obterUltima($ambiente = null) {
        $sql = "SELECT * FROM {$this->table}";

        if ($ambiente) {
            $sql .= " WHERE dispositivo = ?";
        }

        $sql .= " ORDER BY data_hora DESC LIMIT 1";

        $stmt = $this->conn->prepare($sql);

        if ($ambiente) {
            $stmt->bind_param('s', $ambiente);
        }

        $stmt->execute();
        $result = $stmt->get_result();
        $dado = $result->num_rows > 0 ? $result->fetch_assoc() : null;
        
        $stmt->close(); // Libera a memória no banco de dados
        return $dado;
    }

    public function obterEstatisticas($ambiente = null) {
        $sql = "SELECT 
                    AVG(temperatura) as temp_media,
                    MAX(temperatura) as temp_maxima,
                    MIN(temperatura) as temp_minima,
                    AVG(umidade) as umidade_media,
                    COUNT(*) as total_leituras,
                    SUM(CASE WHEN eh_anomalia = '1' THEN 1 ELSE 0 END) as total_anomalias
                FROM {$this->table}";

        if ($ambiente) {
            $sql .= " WHERE dispositivo = ?";
        }

        $stmt = $this->conn->prepare($sql);

        if ($ambiente) {
            $stmt->bind_param('s', $ambiente);
        }

        $stmt->execute();
        $result = $stmt->get_result();
        $dado = $result->num_rows > 0 ? $result->fetch_assoc() : null;
        
        $stmt->close(); // Libera a memória no banco de dados
        return $dado;
    }

    public function obterAnomalias($limite = 50, ?string $ambiente = null) {
        if ($ambiente) {
            $sql = "SELECT * FROM {$this->table} 
                    WHERE eh_anomalia = '1' AND dispositivo = ?
                    ORDER BY data_hora DESC 
                    LIMIT ?";
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param('si', $ambiente, $limite);
        } else {
            $sql = "SELECT * FROM {$this->table} 
                    WHERE eh_anomalia = '1'
                    ORDER BY data_hora DESC 
                    LIMIT ?";
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param('i', $limite);
        }

        $stmt->execute();
        $resultado = $stmt->get_result()->fetch_all(\MYSQLI_ASSOC);
        $stmt->close();
        return $resultado;
    }

    public function obterAmbientes() {
        $sql = "SELECT DISTINCT dispositivo FROM {$this->table} ORDER BY dispositivo";
        $result = $this->conn->query($sql);
        return $result ? $result->fetch_all(\MYSQLI_ASSOC) : [];
    }

    public function criarTabelaIgnorados(): void {
        $this->conn->query(
            "CREATE TABLE IF NOT EXISTS dispositivos_ignorados (
                id INT AUTO_INCREMENT PRIMARY KEY,
                dispositivo VARCHAR(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL UNIQUE,
                dispensado_em TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    public function dispensarDispositivo(string $dispositivo): void {
        $this->criarTabelaIgnorados();
        $stmt = $this->conn->prepare(
            "INSERT IGNORE INTO dispositivos_ignorados (dispositivo) VALUES (?)"
        );
        $stmt->bind_param('s', $dispositivo);
        $stmt->execute();
        $stmt->close();
    }

    public function restaurarDispositivo(string $dispositivo): void {
        $this->criarTabelaIgnorados();
        $stmt = $this->conn->prepare(
            "DELETE FROM dispositivos_ignorados WHERE dispositivo = ?"
        );
        $stmt->bind_param('s', $dispositivo);
        $stmt->execute();
        $stmt->close();
    }

    public function obterDispositivosIgnorados(): array {
        $this->criarTabelaIgnorados();
        $result = $this->conn->query(
            "SELECT dispositivo, dispensado_em FROM dispositivos_ignorados ORDER BY dispensado_em DESC"
        );
        return $result ? $result->fetch_all(\MYSQLI_ASSOC) : [];
    }

    public function obterDispositivosNaoCadastrados(): array {
        $this->criarTabelaIgnorados();
        $sql = "SELECT l.dispositivo,
                       MAX(l.data_hora) AS ultima_leitura,
                       COUNT(*) AS total_leituras
                FROM {$this->table} l
                LEFT JOIN ambientes a ON a.codigo_dispositivo = (l.dispositivo COLLATE utf8mb4_unicode_ci)
                LEFT JOIN dispositivos_ignorados di ON di.dispositivo = (l.dispositivo COLLATE utf8mb4_unicode_ci)
                WHERE a.id IS NULL AND di.id IS NULL
                GROUP BY l.dispositivo
                ORDER BY ultima_leitura DESC";

        $result = $this->conn->query($sql);
        return $result ? $result->fetch_all(\MYSQLI_ASSOC) : [];
    }

    public function obterPorPeriodo(string $dispositivo, string $inicio, string $fim, int $limite = self::LIMITE_PERIODO): array {
        $sql = "SELECT temperatura, umidade, dispositivo, data_hora, eh_anomalia
                FROM {$this->table}
                WHERE dispositivo = ?
                  AND data_hora >= ?
                  AND data_hora <= ?
                ORDER BY data_hora ASC
                LIMIT ?";

        $inicioCompleto = $inicio . ' 00:00:00';
        $fimCompleto = $fim . ' 23:59:59';

        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('sssi', $dispositivo, $inicioCompleto, $fimCompleto, $limite);
        $stmt->execute();

        $resultado = $stmt->get_result()->fetch_all(\MYSQLI_ASSOC);
        $stmt->close();

        return $resultado;
    }

    public function obterEstatisticasPorPeriodo(string $dispositivo, string $inicio, string $fim): ?array {
        $sql = "SELECT
                    AVG(temperatura) as temp_media,
                    MAX(temperatura) as temp_maxima,
                    MIN(temperatura) as temp_minima,
                    AVG(umidade) as umidade_media,
                    MAX(umidade) as umidade_maxima,
                    MIN(umidade) as umidade_minima,
                    COUNT(*) as total_leituras
                FROM {$this->table}
                WHERE dispositivo = ?
                  AND data_hora >= ?
                  AND data_hora <= ?";

        $inicioCompleto = $inicio . ' 00:00:00';
        $fimCompleto = $fim . ' 23:59:59';

        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('sss', $dispositivo, $inicioCompleto, $fimCompleto);
        $stmt->execute();
        $result = $stmt->get_result();
        $dado = $result->num_rows > 0 ? $result->fetch_assoc() : null;
        $stmt->close();

        return $dado;
    }

    public function contarPorPeriodo(string $dispositivo, string $inicio, string $fim): int {
        $sql = "SELECT COUNT(*) as total FROM {$this->table}
                WHERE dispositivo = ?
                  AND data_hora >= ?
                  AND data_hora <= ?";

        $inicioCompleto = $inicio . ' 00:00:00';
        $fimCompleto = $fim . ' 23:59:59';

        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('sss', $dispositivo, $inicioCompleto, $fimCompleto);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return (int)($row['total'] ?? 0);
    }

    public function limparAntigas(int $dias = 30) {
        // Exclui apenas leituras NORMAIS antigas. Mantém as ANOMALIAS salvas para o histórico/auditoria de longo prazo!
        $sql = "DELETE FROM {$this->table} WHERE data_hora < DATE_SUB(NOW(), INTERVAL ? DAY) AND eh_anomalia = '0'";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('i', $dias);
        $stmt->execute();
        $afetados = $stmt->affected_rows;
        $stmt->close();
        return $afetados;
    }

    public function limparTodas() {
        // Desativa a verificação de chaves estrangeiras temporariamente
        $this->conn->query("SET FOREIGN_KEY_CHECKS = 0");
        
        // Tenta limpar a tabela de alertas também (se ela existir)
        try {
            $this->conn->query("TRUNCATE TABLE alertas");
        } catch (\Throwable $e) {}

        $sql = "TRUNCATE TABLE {$this->table}";
        $result = $this->conn->query($sql);
        
        // Reativa a verificação de chaves estrangeiras
        $this->conn->query("SET FOREIGN_KEY_CHECKS = 1");
        
        return $result;
    }
}
?>