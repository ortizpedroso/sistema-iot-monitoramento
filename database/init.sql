-- =============================================================================
-- SCHEMA DO BANCO DE DADOS — SISTEMA IoT DE MONITORAMENTO AMBIENTAL
-- =============================================================================
-- TCC: Plataforma IoT de Monitoramento Ambiental com Detecção de Anomalias
-- Especialização em Computação Aplicada à Indústria 4.0 — UFRR, 2026
-- Autor: Pedro Ortiz
-- Repositório: https://github.com/ortizpedroso/sistema-iot-monitoramento
-- -----------------------------------------------------------------------------
-- OBSERVAÇÕES:
--   - As tabelas 'usuarios' e 'estatisticas_mensais' são criadas pelo PHP
--     em runtime (bootstrap.php) na primeira inicialização do sistema.
--   - Todas as tabelas usam utf8mb4_unicode_ci para suporte completo a UTF-8
--     e compatibilidade em operações de JOIN entre tabelas.
--   - Índices compostos otimizam as consultas mais frequentes do dashboard
--     (filtragem por dispositivo + ordenação por data_hora).
-- =============================================================================

-- -----------------------------------------------------------------------------
-- TABELA: ambientes
-- Armazena a configuração de cada ambiente monitorado.
-- Cada ambiente vincula um dispositivo (ESP32) a um conjunto de limites
-- regulatórios (ASHRAE, RDC-216 ou customizado) e metadados de operação.
-- Referência TCC Seção 4.2: Gestão de Ambientes e Perfis Regulatórios.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ambientes (
    id                 INT AUTO_INCREMENT PRIMARY KEY,
    codigo_dispositivo VARCHAR(50)  NOT NULL UNIQUE,   -- ID do ESP32 (ESP32_<MAC>)
    nome               VARCHAR(100) NOT NULL,          -- Nome do ambiente (ex: Servidor_Rack)
    localizacao        VARCHAR(100) DEFAULT NULL,      -- Localização física
    temp_min           FLOAT        NOT NULL,          -- Limite mínimo de temperatura (°C)
    temp_max           FLOAT        NOT NULL,          -- Limite máximo de temperatura (°C)
    umid_min           FLOAT        NOT NULL,          -- Limite mínimo de umidade (% UR)
    umid_max           FLOAT        NOT NULL,          -- Limite máximo de umidade (% UR)
    prioridade         VARCHAR(20)  NOT NULL DEFAULT 'BAIXA', -- Severidade padrão ao violar limites
    normas             VARCHAR(100) NOT NULL DEFAULT '',      -- Norma aplicável (ASHRAE, RDC-216, etc.)
    em_manutencao      TINYINT(1)   DEFAULT 0,         -- Suprime alertas durante manutenção
    CONSTRAINT chk_temp_range CHECK (temp_min < temp_max),
    CONSTRAINT chk_umid_range CHECK (umid_min < umid_max)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- TABELA: leituras
-- Registra cada leitura enviada pelo ESP32 com resultado da detecção.
-- É a tabela central do sistema — alimentada a cada 30 segundos por dispositivo.
-- Referência TCC Seção 4.4: Algoritmo de Detecção e Persistência de Dados.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS leituras (
    id                 INT PRIMARY KEY AUTO_INCREMENT,
    temperatura        FLOAT       NOT NULL,           -- Temperatura coletada (°C)
    umidade            FLOAT       NOT NULL,           -- Umidade relativa coletada (% UR)
    dispositivo        VARCHAR(50) NOT NULL,           -- ID do ESP32 (ESP32_<MAC>)
    eh_anomalia        VARCHAR(1)  DEFAULT '0',        -- '1' se anomalia detectada, '0' se normal
    severidade_anomalia VARCHAR(20),                   -- BAIXA | MÉDIA | ALTA | CRÍTICA | DESVIO
    data_hora          TIMESTAMP   DEFAULT CURRENT_TIMESTAMP,
    -- Índices para otimização das consultas do dashboard e Z-Score
    INDEX idx_data              (data_hora),
    INDEX idx_dispositivo       (dispositivo),
    INDEX idx_anomalia          (eh_anomalia),
    INDEX idx_dispositivo_data  (dispositivo, data_hora DESC)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------
-- TABELA: alertas
-- Histórico de alertas gerados pelo sistema de notificações.
-- Vinculado a uma leitura específica via leitura_id.
-- Referência TCC Seção 4.5: Notificações Multicanal (E-mail e WhatsApp).
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS alertas (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    leitura_id INT         NOT NULL,    -- FK para leituras.id (leitura que gerou o alerta)
    tipo       VARCHAR(50) NOT NULL,    -- Tipo do alerta (ex: ANOMALIA)
    severidade VARCHAR(20) NOT NULL,    -- Severidade: BAIXA | MÉDIA | ALTA | CRÍTICA
    mensagem   TEXT        NOT NULL,    -- Descrição do alerta com ambiente e valores
    data_hora  TIMESTAMP   DEFAULT CURRENT_TIMESTAMP,
    resolvido  VARCHAR(1)  DEFAULT '0', -- '0' = pendente | '1' = resolvido
    INDEX idx_severidade (severidade),
    INDEX idx_resolvido  (resolvido),
    INDEX idx_data       (data_hora)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
