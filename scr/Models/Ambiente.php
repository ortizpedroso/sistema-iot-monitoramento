<?php
namespace App\Models;

class Ambiente {
    private \mysqli $conn;

    public function __construct(\mysqli $conn) {
        $this->conn = $conn;
    }

    public function criarTabela() {
        $sql = "CREATE TABLE IF NOT EXISTS ambientes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            codigo_dispositivo VARCHAR(50) NOT NULL UNIQUE,
            nome VARCHAR(100) NOT NULL,
            temp_min FLOAT NOT NULL,
            temp_max FLOAT NOT NULL,
            umid_min FLOAT NOT NULL,
            umid_max FLOAT NOT NULL,
            prioridade VARCHAR(20) NOT NULL,
            normas VARCHAR(100) NOT NULL,
            em_manutencao TINYINT(1) DEFAULT 0,
            localizacao VARCHAR(100) DEFAULT NULL,
            CONSTRAINT chk_temp CHECK (temp_min < temp_max),
            CONSTRAINT chk_umid CHECK (umid_min < umid_max)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        $this->conn->query($sql);

        $this->sincronizarCollationCodigoDispositivo();
        $check = $this->conn->query("SHOW COLUMNS FROM ambientes LIKE 'em_manutencao'");
        if ($check->num_rows == 0) {
            $this->conn->query("ALTER TABLE ambientes ADD COLUMN em_manutencao TINYINT(1) DEFAULT 0");
        }

        $checkLoc = $this->conn->query("SHOW COLUMNS FROM ambientes LIKE 'localizacao'");
        if ($checkLoc->num_rows == 0) {
            $this->conn->query("ALTER TABLE ambientes ADD COLUMN localizacao VARCHAR(100) DEFAULT NULL");
        }

        // Se a tabela estiver vazia, insere os nossos dados originais automaticamente
        $resultado = $this->conn->query("SELECT COUNT(*) as total FROM ambientes");
        $row = $resultado->fetch_assoc();
        if ($row['total'] == 0) {
            $this->inserirPadroes();
        }
    }

    private function inserirPadroes() {
        $padroes = [
            ['Fábrica_Linha1', 'Linha de produção 1 (Montagem/Maquinário)', 15, 35, 40, 70, 'ALTA', 'NR-12, NR-15'],
            ['Fábrica_Linha2', 'Linha de produção 2 (Envase/Operários)', 15, 35, 40, 70, 'ALTA', 'NR-12, NR-15'],
            ['Servidor_Rack', 'Sala de servidores (Data Center/TI)', 18, 27, 20, 60, 'ALTA', 'ASHRAE TC 9.9'],
            ['Lab_Temperatura', 'Lab. Controle de Temp (Clínico/Medicamentos)', 18, 25, 45, 55, 'CRÍTICA', 'NR-32, RDC-786'],
            ['Lab_Umidade', 'Lab. Controle de Umid (Clínico/Medicamentos)', 18, 25, 45, 55, 'CRÍTICA', 'NR-32, RDC-786'],
            ['Câmara_Fria', 'Armazenamento refrigerado (Alimentício)', -20, 5, 50, 80, 'CRÍTICA', 'RDC-216, NR-15'],
            ['Estufa_Inteligente', 'Estufa Inteligente (Agronegócio)', 15, 40, 70, 95, 'BAIXA', 'NR-31']
        ];

        $stmt = $this->conn->prepare("INSERT INTO ambientes (codigo_dispositivo, nome, temp_min, temp_max, umid_min, umid_max, prioridade, normas, em_manutencao) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)");
        foreach ($padroes as $p) {
            $stmt->bind_param('ssddddss', $p[0], $p[1], $p[2], $p[3], $p[4], $p[5], $p[6], $p[7]);
            $stmt->execute();
        }
        $stmt->close();
    }

    private function sincronizarCollationCodigoDispositivo(): void {
        try {
            $this->conn->query(
                "ALTER TABLE ambientes
                 MODIFY codigo_dispositivo VARCHAR(50)
                 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL"
            );
        } catch (\mysqli_sql_exception $e) {
            // Coluna já alinhada ou tabela ainda não criada — ignora
        }
    }
}
?>