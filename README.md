# Sistema IoT de Monitoramento Ambiental

Plataforma de monitoramento ambiental em tempo real desenvolvida como Trabalho de Conclusão de Curso (TCC) da Especialização em Computação Aplicada à Indústria 4.0 — Universidade Federal de Roraima (UFRR).

O sistema coleta dados de temperatura e umidade via ESP32 + DHT11, transmite por HTTP autenticado e os processa em um backend PHP/MySQL com algoritmo de detecção de anomalias em três camadas.

---

## Arquitetura

```
┌─────────────────┐        HTTP POST         ┌──────────────────────┐
│  ESP32 + DHT11  │ ──── /recebe_dados.php ──► │  Backend PHP/MySQL   │
│  (Firmware C++) │        + API Key           │  (Apache + Docker)   │
└─────────────────┘                            └──────────────────────┘
                                                         │
                        ┌────────────────────────────────┤
                        │                                │
               ┌────────▼────────┐             ┌────────▼────────┐
               │  Dashboard Web  │             │ Notificações    │
               │  (Chart.js)     │             │ E-mail/WhatsApp │
               └─────────────────┘             └─────────────────┘
```

**Camadas da arquitetura IoT:**
- **Percepção:** Sensor DHT11 acoplado ao microcontrolador ESP32
- **Rede:** Wi-Fi com transmissão HTTP e autenticação por API Key
- **Aplicação:** Backend PHP com MySQL, dashboard web e algoritmo de detecção

---

## Funcionalidades

### Monitoramento
- Leitura de temperatura e umidade a cada 30 segundos
- Identificação automática do dispositivo por endereço MAC (`ESP32_<MAC>`)
- Dashboard em tempo real com gráficos (Chart.js) e atualização por polling
- Filtro por ambiente/dispositivo
- Histórico de leituras com paginação

### Detecção de Anomalias — 3 Camadas

#### Camada 1 — Limites Absolutos (Reativa)
Compara cada leitura contra limites mínimo e máximo parametrizáveis por ambiente. Classifica como **ALTA** ou **CRÍTICA** conforme severidade.

#### Camada 2 — Z-Score (Comportamental)
Detecta desvios estatísticos em relação à média das últimas 100 leituras do mesmo dispositivo. Classifica como **DESVIO** quando Z > 3. Filtro mínimo de 1,0 °C (temperatura) e 2,0 % (umidade) mitiga ruído do DHT11.

```
Z = (X - μ) / σ
onde: X = leitura atual, μ = média das últimas 100 leituras, σ = desvio padrão
```

#### Camada 3 — Média Móvel Simples (Tendência)
Análise de tendência histórica sobre consolidado mensal para suporte à manutenção preditiva baseada em condição.

### Ambientes e Regulamentações
- Suporte a múltiplos perfis regulatórios por ambiente
- **ASHRAE:** Datacenters (18–27 °C | 20–60 % UR)
- **RDC-216/ANVISA:** Almoxarifados de medicamentos (15–30 °C | 40–60 % UR)
- Parametrização individualizada de limites por ambiente

### Notificações
- Alertas multicanal: **E-mail** (SMTP) e **WhatsApp** (API)
- Regras de cooldown para evitar spam de alertas
- Histórico de alertas com status de resolução

### Gestão de Dispositivos
- Cadastro e aprovação de novos dispositivos via interface web
- Suporte a dispensar dispositivos pendentes
- Vinculação de dispositivo a ambiente regulatório

### Inserção Manual de Dados
- Formulário para registrar leituras de equipamentos de referência
- Utilizado para pareamento com instrumentos calibrados

### Relatórios
- Relatório mensal com estatísticas por ambiente
- Relatório anual consolidado
- Exportação de histórico

---

## Stack Tecnológica

| Componente | Tecnologia |
|---|---|
| Firmware | C++ (Arduino Framework) — ESP32 + DHT11 |
| Backend | PHP 8.x (sem framework) |
| Banco de Dados | MySQL 8.x |
| Frontend | Bootstrap 5.3 + Chart.js + Bootstrap Icons |
| Infraestrutura | Docker + Docker Compose + Apache |
| Notificações | PHPMailer (SMTP) + CallMeBot API (WhatsApp) |
| Autenticação | Session PHP + API Key para ESP32 |

---

## Estrutura do Projeto

```
projeto-iot/
├── config/
│   ├── Autoload.php          # Autoload de classes PSR-4
│   ├── bootstrap.php         # Inicialização do banco (executado uma vez)
│   ├── Config.php            # Carregamento de variáveis de ambiente
│   └── Database.php          # Conexão singleton com MySQL
├── database/
│   └── init.sql              # Script de criação das tabelas
├── firmware/
│   └── esp32_dht11_iot/
│       └── esp32_dht11_iot.ino  # Firmware do ESP32
├── public/                   # Páginas web acessíveis
│   ├── index.php             # Dashboard principal
│   ├── login.php             # Autenticação
│   ├── ambientes.php         # Gestão de ambientes e dispositivos
│   ├── recebe_dados.php      # Endpoint de recepção de dados do ESP32
│   ├── inserir_manual.php    # Inserção manual de leituras
│   ├── relatorios.php        # Relatórios mensais
│   ├── relatorio_anual.php   # Relatório anual
│   ├── configuracoes.php     # Configurações gerais
│   ├── config_notificacoes.php  # Configuração de alertas
│   ├── manutencao.php        # Manutenção do sistema
│   ├── simular_dados.php     # Simulação de dados (desenvolvimento)
│   └── css/style.css         # Estilos customizados
├── scr/
│   ├── Controllers/
│   │   ├── DashboardController.php
│   │   ├── LeituraController.php
│   │   └── ComparacaoController.php
│   ├── Models/
│   │   ├── Leitura.php       # Model principal de leituras
│   │   ├── Ambiente.php      # Model de ambientes
│   │   ├── Alerta.php        # Model de alertas
│   │   ├── Usuario.php       # Model de usuários
│   │   └── EstatisticaMensal.php
│   └── Services/
│       ├── DeteccaoAnomaliaService.php  # Algoritmo de 3 camadas
│       ├── NotificacaoService.php       # E-mail e WhatsApp
│       └── ManutencaoService.php
├── views/
│   └── dashboard/
│       ├── index.php         # View do dashboard
│       ├── navbar.php        # Barra de navegação
│       └── sidebar_config.php
├── .env.example              # Variáveis de ambiente (modelo)
├── docker-compose.yml        # Orquestração dos containers
└── Dockerfile                # Imagem PHP + Apache
```

---

## Pré-requisitos

- [Docker Desktop](https://www.docker.com/products/docker-desktop/)
- [Arduino IDE](https://www.arduino.cc/en/software) com suporte ESP32
- Hardware: ESP32 DevKit + Sensor DHT11

---

## Instalação e Execução

### 1. Clonar o repositório

```bash
git clone https://github.com/ortizpedroso/sistema-iot-monitoramento.git
cd sistema-iot-monitoramento
```

### 2. Configurar variáveis de ambiente

```bash
cp .env.example .env
```

Edite o `.env` com suas credenciais:

```env
MYSQL_DATABASE=iot_db
MYSQL_USER=iot_user
MYSQL_PASSWORD=sua_senha_aqui
MYSQL_ROOT_PASSWORD=sua_senha_root_aqui
```

### 3. Subir os containers

```bash
docker-compose up -d
```

O sistema estará disponível em: `http://localhost:9092`

### 4. Credenciais padrão

| Usuário | Senha | Perfil |
|---|---|---|
| `admin` | `admin123` | Administrador |
| `operador` | `operador123` | Operador |

> ⚠️ Altere as senhas padrão após o primeiro acesso.

---

## Configuração do Firmware ESP32

Abra `firmware/esp32_dht11_iot/esp32_dht11_iot.ino` e ajuste:

```cpp
// Rede Wi-Fi
const char* WIFI_SSID     = "SUA_REDE_WIFI";
const char* WIFI_PASSWORD = "SUA_SENHA_WIFI";

// Servidor backend
const char* SERVER_HOST = "192.168.x.x";  // IP local do servidor
const int   SERVER_PORT = 9092;

// Autenticação
const char* API_KEY = "sua-api-key-aqui";  // Configurada em config_notificacoes.php
```

**Bibliotecas necessárias** (Arduino IDE → Gerenciador de Bibliotecas):
- `DHT sensor library` — Adafruit
- `Adafruit Unified Sensor`

O dispositivo se identifica automaticamente pelo endereço MAC: `ESP32_XXXXXXXXXXXX`.

---

## Algoritmo de Detecção de Anomalias

### Fluxo de processamento

```
Leitura recebida
       │
       ▼
┌─────────────────────────────────┐
│  Camada 1: Limites Absolutos    │──► ALTA / CRÍTICA
│  temp < min || temp > max       │
│  umid < min || umid > max       │
└─────────────────────────────────┘
       │
       ▼
┌─────────────────────────────────┐
│  Camada 2: Z-Score              │──► DESVIO
│  Z = (X - μ100) / σ100         │
│  |Z| > 3 E |X - μ| > limiar    │
└─────────────────────────────────┘
       │
       ▼
┌─────────────────────────────────┐
│  Camada 3: Média Móvel (MMS)    │──► Suporte preditivo
│  Consolidado mensal             │
└─────────────────────────────────┘
```

### Por que Z-Score > 3?
O limiar Z > 3 é o padrão estatístico que define um evento como "raro" — em uma distribuição normal, apenas 0,27% das leituras ultrapassam esse valor por variação aleatória. Isso garante alta especificidade na detecção, minimizando falsos positivos.

### Mitigação do ruído do DHT11
O DHT11 possui resolução de 1 °C e precisão de ±2 °C. Para evitar falsos positivos causados pelo arredondamento do sensor, o sistema aplica um **filtro de desvio mínimo**: apenas aciona DESVIO se o valor absoluto da diferença entre a leitura e a média superar 1,0 °C (temperatura) ou 2,0 % (umidade).

---

## Banco de Dados

### Tabelas principais

| Tabela | Descrição |
|---|---|
| `leituras` | Registros de temperatura, umidade, dispositivo, status de anomalia |
| `ambientes` | Configurações de cada ambiente (limites, nome, dispositivo vinculado) |
| `alertas` | Histórico de alertas gerados com status de resolução |
| `usuarios` | Usuários do sistema com controle de acesso (ADMIN/OPERADOR) |
| `estatisticas_mensais` | Consolidado mensal por dispositivo para análise de tendência |

---

## Endpoints da API

### Recepção de dados do ESP32

```
POST /recebe_dados.php
Content-Type: application/json
x-api-key: {api_key}

{
  "dispositivo": "ESP32_AABBCCDDEEFF",
  "temperatura": 23.5,
  "umidade": 58.0
}
```

**Resposta de sucesso:**
```json
{ "status": "sucesso", "mensagem": "Leitura registrada com sucesso" }
```

---

## Requisitos Regulatórios Suportados

| Norma | Aplicação | Temperatura | Umidade |
|---|---|---|---|
| ASHRAE Standard 55 | Datacenters | 18–27 °C | 20–60 % |
| ANVISA RDC-216 | Almoxarifados de medicamentos | 15–30 °C | 40–60 % |
| Parametrizável | Qualquer ambiente | Configurável | Configurável |

---

## Segurança

- Autenticação por sessão PHP para o painel web
- API Key obrigatória para recepção de dados do ESP32
- CSRF token em formulários administrativos
- Prepared statements em todas as queries SQL
- Sanitização de entradas com `htmlspecialchars` e `filter_var`

> ⚠️ **Produção:** recomenda-se adotar TLS/HTTPS para proteger a transmissão dos dados do ESP32.

---

## Trabalhos Futuros

- Implementação de TLS/HTTPS para transmissão segura em produção
- Substituição do DHT11 pelo DHT22 (resolução 0,1 °C, precisão ±0,5 °C)
- Janela deslizante de Z-Score em tempo real (atualmente sobre últimas 100 leituras fixas)
- Expansão do módulo de tendência histórica com análise preditiva contínua

---

## Autor

**Pedro Ortiz**  
Especialização em Computação Aplicada à Indústria 4.0  
Universidade Federal de Roraima — UFRR  
2026

---

## Licença

Este projeto foi desenvolvido para fins acadêmicos. Todos os direitos reservados ao autor.
