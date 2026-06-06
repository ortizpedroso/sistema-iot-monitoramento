/**
 * ESP32-WROOM-32 + DHT11 → Sistema IoT (projeto-iot)
 * POST → http://IP:9092/recebe_dados.php
 *
 * Pinagem: VCC→3V3 | GND→GND | DATA→GPIO2
 *
 * Biblioteca DHT: a MESMA do seu sketch original (#include "DHT.h").
 * Se já compilava antes, não instale nada novo — só grave este arquivo.
 * Só precisa instalar (Arduino IDE → Gerenciador de bibliotecas) se der erro
 * "DHT.h: No such file": "DHT sensor library" (Adafruit).
 *
 * Ambiente (CGAF, Servidor_Rack, etc.): configure só no sistema web.
 * O ESP32 envia ID automático ESP32_<MAC> — cadastre em Ambientes.
 */

#include <WiFi.h>
#include <HTTPClient.h>
#include "DHT.h"

#define DHTPIN 2
#define DHTTYPE DHT11

DHT dht(DHTPIN, DHTTYPE);

// ========== CONFIGURE AQUI ==========
const char* WIFI_SSID     = "Iphone";
const char* WIFI_PASSWORD = "12345678";

const char* SERVER_HOST   = "172.20.10.6";
const uint16_t SERVER_PORT = 9092;
const char* SERVER_PATH   = "/recebe_dados.php";

const char* API_KEY       = "IoT_Secret_BOEVPMFixuyFwoub";

const unsigned long INTERVALO_ENVIO_MS = 30000;
const int MAX_TENTATIVAS_WIFI = 30;
// ====================================

// ID único desta placa — cadastre o mesmo código em Ambientes no sistema web
String dispositivoId;

String obterIdDispositivo() {
  WiFi.mode(WIFI_STA);
  String mac = WiFi.macAddress();
  mac.replace(":", "");
  return "ESP32_" + mac;
}

String montarUrlServidor() {
  return String("http://") + SERVER_HOST + ":" + String(SERVER_PORT) + SERVER_PATH;
}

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

// Faz N leituras com intervalo e retorna a média — reduz ruído de quantização do DHT11 (±1°C)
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

void loop() {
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

  enviarDados(temperatura, umidade);

  delay(INTERVALO_ENVIO_MS);
}
