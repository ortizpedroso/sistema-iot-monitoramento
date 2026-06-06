<?php
namespace Config;

class Database {
    private string $host;
    private string $db;
    private string $user;
    private string $password;
    private ?\mysqli $conn = null;

    public function __construct() {
        // ✅ CORRIGIDO: Usa nome do serviço Docker ('mysql') na rede iot_network
        $host_env = $_ENV['MYSQL_HOST'] ?? getenv('MYSQL_HOST') ?? 'mysql';
        
        $this->host = $host_env;
        $this->db = $_ENV['MYSQL_DATABASE'] ?? getenv('MYSQL_DATABASE') ?: 'iot_db';
        $this->user = $_ENV['MYSQL_USER'] ?? getenv('MYSQL_USER') ?: 'iot_user';
        $this->password = $_ENV['MYSQL_PASSWORD'] ?? getenv('MYSQL_PASSWORD') ?: 'iot_pass';
    }

    public function connect() {
        \mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        try {
            // Define o fuso horário padrão do PHP (Brasil)
            date_default_timezone_set('America/Boa_Vista'); // Roraima — UTC-4 (sem horário de verão)

            $this->conn = new \mysqli($this->host, $this->user, $this->password, $this->db);
            $this->conn->set_charset('utf8mb4');
            
            // Define o fuso horário do MySQL para a sessão atual
            $this->conn->query("SET time_zone = '-04:00'"); // Roraima — UTC-4
            
            return $this->conn;
        } catch (\Exception $e) {
            die('❌ Erro na conexão: ' . $e->getMessage());
        }
    }

    public function disconnect() {
        if ($this->conn) {
            $this->conn->close();
        }
    }
}
?>