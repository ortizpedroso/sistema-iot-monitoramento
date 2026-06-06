/**
 * =============================================================================
 * FIRMWARE ESP32 + DHT11 — CAMADA DE PERCEPÇÃO (IoT)
 * =============================================================================
 * TCC: Plataforma IoT de Monitoramento Ambiental com Detecção de Anomalias
 * Especialização em Computação Aplicada à Indústria 4.0 — UFRR, 2026
 * Autor: Pedro Ortiz
 * Repositório: https://github.com/ortizpedroso/sistema-iot-monitoramento
 * -----------------------------------------------------------------------------
 * FUNÇÃO DESTE MÓDULO (Seção 4.1 do TCC):
 *   Implementa a camada de percepção da arquitetura IoT de três camadas.
 *   O microcontrolador ESP32 lê temperatura e umidade pelo sensor DHT11,
 *   calcula a média de 3 amostras (mitigação de ruído de quantização) e
 *   envia os dados via HTTP POST autenticado por API Key para o backend PHP.
 *
 * IDENTIFICAÇÃO DO DISPOSITIVO (Seção 4.2 do TCC):
 *   O ID do dispositivo é gerado automaticamente a partir do endereço MAC
 *   da interface Wi-Fi no formato "ESP32_XXXXXXXXXXXX", garantindo unicidade
 *   sem necessidade de configuração manual por ambiente.
 *
 * SENSOR DHT11 (Seção 3.3 do TCC):
 *   Precisão: ±2 °C | ±5 % UR
 *   Resolução: 1 °C | 1 % UR
 *   Para mitigar o ruído de quantização, o firmware calcula a média de
 *   3 leituras consecutivas antes de cada envio (função lerMediaDHT).
 *
 * PINAGEM: VCC → 3V3 | GND → GND | DATA → GPIO 2
 *
 * BIBLIOTECAS NECESSÁRIAS (Arduino IDE → Gerenciador de Bibliotecas):
 *   - "DHT sensor library" (Adafruit)
 *   - "Adafruit Unified Sensor"
 * =============================================================================
 */

#include <WiFi.h>
#include <HTTPClient.h>
#include "DHT.h"

// Pino de dados do sensor DHT11 (camada de percepção)
#define DHTPIN 2
#define DHTTYPE DHT11

DHT dht(DHTPIN, DHTTYPE);

// ========== PARÂMETROS DE CONFIGURAÇÃO ==========
// Ajuste conforme o ambiente de implantação

const char* WIFI_SSID     = "Iphone";       // SSID da rede Wi-Fi local
const char* WIFI_PASSWORD = "12345678";     // Senha da rede Wi-Fi

// Endereço do backend PHP (camada de aplicação)
const char* SERVER_HOST   = "172.20.10.6";
const uint16_t SERVER_PORT = 9092;
const char* SERVER_PATH   = "/recebe_dados.php";

// Chave de autenticação — deve coincidir com o configurado em config_notificacoes.php
// (Seção 4.3 do TCC — Segurança por API Key)
const char* API_KEY       = "IoT_Secret_BOEVPMFixuyFwoub";

// Intervalo entre envios: 30 segundos (Seção 4.1 do TCC)
const unsigned long INTERVALO_ENVIO_MS = 30000;
const int MAX_TENTATIVAS_WIFI = 30;
// ================================================

// ID único desta placa — cadastre o mesmo código em Ambientes no sistema web
String dispositivoId;

/**
 * Gera ID único do dispositivo a partir do endereço MAC da interface Wi-Fi.
 * Formato: ESP32_XXXXXXXXXXXX (sem separadores).
 * Referência TCC Seção 4.2: Identificação automática por MAC Address.
 */
String obterIdDispositivo() {
  WiFi.mode(WIFI_STA);
  String mac = WiFi.macAddress();
  mac.replace(":", "");
  return "ESP32_" + mac;
}

/**
 * Monta a URL completa do endpoint de recepção de dados do backend.
 */
String montarUrlServidor() {
  return String("http://") + SERVER_HOST + ":" + String(SERVER_PORT) + SERVER_PATH;
}

/**
 * Conecta ao Wi-Fi com tentativas limitadas.
 * A reconexão automática é verificada a cada ciclo do loop principal.
 */
void conectarWiFi() {
  Serial.println("\n🔌 Conectando ao WiFi...");
  WiFi.mode(WIFI_STA);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);

  int tentativas = 0;
  while (WiFi.status() != WL_CONNECTED && tentativas < MAX_TENTATIVAS_WIFI) {
    delay(500);
    Serial.print(".");
    tentativas++;
  }
  Serial.println();

  if (WiFi.status() == WL_CONNECTED) {
    Serial.println("\n╔════════════════════════════════════════╗");
    Serial.println("║      ✅ WiFi CONECTADO COM SUCESSO!     ║");
    Serial.println("╚════════════════════════════════════════╝");
    Serial.print("📍 IP do ESP32: ");
    Serial.println(WiFi.localIP());
    Serial.print("📡 Força do sinal: ");
    Serial.print(WiFi.RSSI());
    Serial.println(" dBm");
    Serial.print("🌐 Servidor: ");
    Serial.println(montarUrlServidor());
  } else {
    Serial.println("\n╔════════════════════════════════════════╗");
    Serial.println("║   ❌ FALHA AO CONECTAR AO WiFi!        ║");
    Serial.println("╚════════════════════════════════════════╝");
    Serial.println("\n🔍 DIAGNÓSTICO:");
    Serial.print("   1. WiFi '");
    Serial.print(WIFI_SSID);
    Serial.println("' está ligado?");
    Serial.println("   2. Verifique a senha configurada no código");
    Serial.println("   3. ESP32 perto do roteador/hotspot");
    Serial.println("   4. PC e ESP32 na mesma rede");
    Serial.println("\n   Tentando novamente em 10 segundos...");
    delay(10000);
  }
}

/**
 * Envia os dados coletados ao backend via HTTP POST.
 * Parâmetros enviados: api_key, temperatura, umidade, dispositivo.
 * Protocolo: HTTP (TCC Seção 4.3 — HTTPS como trabalho futuro em produção).
 * O backend responde em JSON com resultado da detecção de anomalias.
 */
void enviarDados(float temp, float umid) {
  HTTPClient http;
  String url = montarUrlServidor();

  Serial.println("\n📤 Enviando dados para servidor via POST...");
  Serial.print("   URL: ");
  Serial.println(url);

  if (!http.begin(url)) {
    Serial.println("   ❌ Erro ao enviar: URL inválida");
    return;
  }

  http.setConnectTimeout(10000);
  http.setTimeout(15000);
  http.addHeader("Content-Type", "application/x-www-form-urlencoded");

  // Corpo da requisição POST com dados do sensor e identificação do dispositivo
  String postData = String("api_key=") + API_KEY;
  postData += "&temperatura=" + String(temp, 2);
  postData += "&umidade=" + String(umid, 2);
  postData += "&dispositivo=" + dispositivoId;

  int httpCode = http.POST(postData);
  String resposta = http.getString();

  if (httpCode == HTTP_CODE_OK) {
    Serial.print("   Código HTTP: ");
    Serial.println(httpCode);
    Serial.println("   Resposta: " + resposta);
    // Aviso caso o dispositivo ainda não esteja cadastrado em nenhum ambiente
    if (resposta.indexOf("\"ambiente_cadastrado\":false") >= 0 ||
        resposta.indexOf("\"ambiente_cadastrado\": false") >= 0) {
      Serial.println("   ⚠️ Cadastre este ID em Ambientes no sistema web!");
    } else if (resposta.indexOf("\"ambiente_nome\"") >= 0) {
      Serial.println("   ✅ Ambiente reconhecido pelo sistema.");
    }
    Serial.println("   ✅ Dados enviados com sucesso!");
  } else if (httpCode > 0) {
    Serial.print("   ⚠️ Erro HTTP: ");
    Serial.println(httpCode);
    Serial.println("   Detalhe: " + resposta);
  } else {
    Serial.print("   ❌ Erro ao enviar: ");
    Serial.println(http.errorToString(httpCode));
    if (httpCode == HTTPC_ERROR_CONNECTION_REFUSED) {
      Serial.println("   → Servidor off, IP/porta errados ou firewall bloqueando.");
      Serial.println("   → Confira SERVER_HOST e se Docker está na porta 9092.");
    }
  }

  http.end();
}

/**
 * Inicialização do dispositivo:
 * 1. Configura comunicação serial para monitoramento
 * 2. Inicializa o sensor DHT11 (camada de percepção)
 * 3. Obtém o ID único baseado no MAC Address
 * 4. Conecta à rede Wi-Fi (camada de rede)
 */
void setup() {
  Serial.begin(115200);
  delay(1000);

  Serial.println("\n\n╔════════════════════════════════════════╗");
  Serial.println("║   SISTEMA IOT - DETECÇÃO DE ANOMALIAS   ║");
  Serial.println("╚════════════════════════════════════════╝");

  Serial.println("\n📡 Inicializando DHT11...");
  dht.begin();
  Serial.println("✅ DHT11 configurado no GPIO 2");

  dispositivoId = obterIdDispositivo();
  Serial.println("\n🔑 ID desta placa (cadastre em Ambientes no sistema):");
  Serial.println("   " + dispositivoId);

  delay(2000);

  Serial.println("\n🔍 Verificando WiFi...");
  Serial.print("   SSID: ");
  Serial.println(WIFI_SSID);

  conectarWiFi();
}

/**
 * Coleta N amostras do sensor DHT11 e retorna a média aritmética.
 * Esta estratégia mitiga o ruído de quantização do sensor (resolução 1 °C / 1 %).
 * Referência TCC Seção 3.3: Limitações do DHT11 e estratégias de mitigação.
 *
 * @param tempMedia  Referência para armazenar a temperatura média calculada
 * @param umidMedia  Referência para armazenar a umidade média calculada
 * @param amostras   Número de leituras a coletar (padrão: 3)
 * @param intervaloMs Intervalo em ms entre amostras (padrão: 2000 ms)
 * @return true se ao menos uma leitura válida foi obtida; false caso contrário
 */
bool lerMediaDHT(float &tempMedia, float &umidMedia, int amostras = 3, int intervaloMs = 2000) {
  float somaTemp = 0, somaUmid = 0;
  int validas = 0;
  for (int i = 0; i < amostras; i++) {
    if (i > 0) delay(intervaloMs);
    float t = dht.readTemperature();
    float u = dht.readHumidity();
    if (!isnan(t) && !isnan(u)) {
      somaTemp += t;
      somaUmid += u;
      validas++;
    }
  }
  if (validas == 0) return false;
  tempMedia = somaTemp / validas;
  umidMedia = somaUmid / validas;
  return true;
}

/**
 * Loop principal de coleta e transmissão:
 * 1. Verifica conectividade Wi-Fi (reconecta se necessário)
 * 2. Coleta média de 3 amostras do sensor DHT11
 * 3. Exibe leituras no Serial Monitor
 * 4. Envia dados ao backend via HTTP POST
 * 5. Aguarda INTERVALO_ENVIO_MS (30 segundos) antes do próximo ciclo
 */
void loop() {
  // Verifica e restabelece conexão Wi-Fi se necessário
  if (WiFi.status() != WL_CONNECTED) {
    Serial.println("\n⚠️ WiFi desconectado! Tentando reconectar...");
    conectarWiFi();
    return;
  }

  float umidade, temperatura;
  if (!lerMediaDHT(temperatura, umidade)) {
    Serial.println("❌ Falha ao ler do DHT11! Verifique VCC, GND e DATA no GPIO 2.");
    delay(5000);
    return;
  }

  Serial.println("\n╔════════════════════════════════════════╗");
  Serial.println("║          📊 LEITURA DOS SENSORES        ║");
  Serial.println("╚════════════════════════════════════════╝");
  Serial.print("🌡️  Temperatura: ");
  Serial.print(temperatura);
  Serial.println(" °C");
  Serial.print("💧 Umidade: ");
  Serial.print(umidade);
  Serial.println(" %");
  Serial.print("📦 Dispositivo: ");
  Serial.println(dispositivoId);

  Serial.println("\n✅ WiFi conectado!");
  Serial.print("📍 IP: ");
  Serial.println(WiFi.localIP());

  // Transmite os dados ao backend (camada de rede → camada de aplicação)
  enviarDados(temperatura, umidade);

  // Aguarda o próximo ciclo de coleta (30 segundos)
  delay(INTERVALO_ENVIO_MS);
}
