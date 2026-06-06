<?php
/**
 * =============================================================================
 * ENDPOINT DE RECEPÇÃO DE DADOS DO ESP32
 * =============================================================================
 * TCC: Plataforma IoT de Monitoramento Ambiental com Detecção de Anomalias
 * Especialização em Computação Aplicada à Indústria 4.0 — UFRR, 2026
 * Autor: Pedro Ortiz
 * Repositório: https://github.com/ortizpedroso/sistema-iot-monitoramento
 * -----------------------------------------------------------------------------
 * FUNÇÃO DESTE MÓDULO (Seção 4.3 do TCC — Camada de Rede):
 *   Ponto de entrada HTTP para os dados transmitidos pelo ESP32.
 *   Delega ao LeituraController o processamento completo:
 *   1. Validação da API Key (autenticação do dispositivo)
 *   2. Validação e sanitização dos dados recebidos
 *   3. Execução do algoritmo de detecção de anomalias (3 camadas)
 *   4. Persistência da leitura no banco de dados MySQL
 *   5. Disparo de notificações (e-mail e WhatsApp) se anomalia detectada
 *   6. Retorno de resposta JSON com resultado do processamento
 *
 * SEGURANÇA (Seção 4.3 do TCC):
 *   Autenticação por API Key (campo api_key no corpo da requisição POST).
 *   HTTPS como trabalho futuro para proteção em ambiente de produção.
 *
 * EXEMPLO DE REQUISIÇÃO (ESP32):
 *   POST /recebe_dados.php HTTP/1.1
 *   Content-Type: application/x-www-form-urlencoded
 *   api_key=IoT_Secret_...&temperatura=23.50&umidade=58.00&dispositivo=ESP32_AABBCCDDEEFF
 * =============================================================================
 */

require_once '../config/bootstrap.php';

$conn = bootstrap_conexao();
bootstrap_inicializar_banco($conn);

$controller = new App\Controllers\LeituraController($conn);
$controller->receberDados();
