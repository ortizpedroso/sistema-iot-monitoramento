<?php
namespace App\Models;

class EstatisticaMensal {
    private \mysqli $conn;
    private string $table = 'estatisticas_mensais';

    public function __construct(\mysqli $conn) {
        $this->conn = $conn;
    }

    public function criarTabela() {
        $sql = "CREATE TABLE IF NOT EXISTS {$this->table} (
            id INT AUTO_INCREMENT PRIMARY KEY,
            dispositivo VARCHAR(50) NOT NULL,
            mes INT NOT NULL,
            ano INT NOT NULL,
            media_temp FLOAT NOT NULL,
            max_temp FLOAT NOT NULL,
            min_temp FLOAT NOT NULL,
            media_umid FLOAT NOT NULL,
            max_umid FLOAT NOT NULL,
            min_umid FLOAT NOT NULL,
            total_leituras INT NOT NULL,
            data_processamento TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY idx_mes_ano_disp (dispositivo, mes, ano)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        
        $this->conn->query($sql);
    }

    public function consolidarMes(int $mes, int $ano) {
        // Calcula as estatísticas do mês inteiro agrupando por cada dispositivo
        $sql = "SELECT 
                    dispositivo,
                    AVG(temperatura) as media_temp, MAX(temperatura) as max_temp, MIN(temperatura) as min_temp,
                    AVG(umidade) as media_umid, MAX(umidade) as max_umid, MIN(umidade) as min_umid,
                    COUNT(*) as total_leituras
                FROM leituras 
                WHERE MONTH(data_hora) = ? AND YEAR(data_hora) = ?
                GROUP BY dispositivo";
                
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('ii', $mes, $ano);
        $stmt->execute();
        $resultados = $stmt->get_result()->fetch_all(\MYSQLI_ASSOC);
        $stmt->close();

        $inseridos = 0;
        foreach ($resultados as $row) {
            // Insere a estatística. Se por algum motivo o script rodar de novo, ele apenas atualiza os valores (evita duplicação)
            $sqlInsert = "INSERT INTO {$this->table} 
                (dispositivo, mes, ano, media_temp, max_temp, min_temp, media_umid, max_umid, min_umid, total_leituras)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE 
                media_temp=VALUES(media_temp), max_temp=VALUES(max_temp), min_temp=VALUES(min_temp),
                media_umid=VALUES(media_umid), max_umid=VALUES(max_umid), min_umid=VALUES(min_umid),
                total_leituras=VALUES(total_leituras)";
            
            $stmtInsert = $this->conn->prepare($sqlInsert);
            $stmtInsert->bind_param(
                'siiddddddi', 
                $row['dispositivo'], $mes, $ano, 
                $row['media_temp'], $row['max_temp'], $row['min_temp'], 
                $row['media_umid'], $row['max_umid'], $row['min_umid'], 
                $row['total_leituras']
            );
            $stmtInsert->execute();
            $inseridos++;
            $stmtInsert->close();
        }
        
        return $inseridos;
    }

    public function obterHistoricoAnual(string $dispositivo, int $ano) {
        $sql = "SELECT * FROM {$this->table} 
                WHERE dispositivo = ? AND ano = ? 
                ORDER BY mes ASC";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('si', $dispositivo, $ano);
        $stmt->execute();
        $resultado = $stmt->get_result()->fetch_all(\MYSQLI_ASSOC);
        $stmt->close();
        return $resultado;
    }

    public function obterHistoricoCompleto(string $dispositivo) {
        $sql = "SELECT * FROM {$this->table} 
                WHERE dispositivo = ? 
                ORDER BY ano ASC, mes ASC";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('s', $dispositivo);
        $stmt->execute();
        $resultado = $stmt->get_result()->fetch_all(\MYSQLI_ASSOC);
        $stmt->close();
        return $resultado;
    }
}
?>