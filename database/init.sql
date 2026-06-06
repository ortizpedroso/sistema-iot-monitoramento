-- Schema alinhado com os models PHP (Ambiente, Leitura, Alerta)
-- Tabelas complementares (usuarios, estatisticas_mensais) são criadas pelo PHP em runtime.

CREATE TABLE IF NOT EXISTS ambientes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    codigo_dispositivo VARCHAR(50) NOT NULL UNIQUE,
    nome VARCHAR(100) NOT NULL,
    localizacao VARCHAR(100) DEFAULT NULL,
    temp_min FLOAT NOT NULL,
    temp_max FLOAT NOT NULL,
    umid_min FLOAT NOT NULL,
    umid_max FLOAT NOT NULL,
    prioridade VARCHAR(20) NOT NULL DEFAULT 'BAIXA',
    normas VARCHAR(100) NOT NULL DEFAULT '',
    em_manutencao TINYINT(1) DEFAULT 0,
    CONSTRAINT chk_temp_range CHECK (temp_min < temp_max),
    CONSTRAINT chk_umid_range CHECK (umid_min < umid_max)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS leituras (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS alertas (
    id INT AUTO_INCREMENT PRIMARY KEY,
    leitura_id INT NOT NULL,
    tipo VARCHAR(50) NOT NULL,
    severidade VARCHAR(20) NOT NULL,
    mensagem TEXT NOT NULL,
    data_hora TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    resolvido VARCHAR(1) DEFAULT '0',
    INDEX idx_severidade (severidade),
    INDEX idx_resolvido (resolvido),
    INDEX idx_data (data_hora)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
