<?php
namespace Config;

class Config {
    public static $app_name = 'Sistema IoT - Detecção de Anomalias';
    public static $app_version = '1.0.0';
    public static $debug = false;

    // Chave de Segurança da API do ESP32 (do .env)
    public static $api_key_esp32 = '';

    // Configurações de detecção de anomalias
    public static $anomalia_z_score_limite = 3;
    public static $anomalia_historico_limite = 100;

    // Configurações de conformidade
    public static $conformidade_temp_min = 2;
    public static $conformidade_temp_max = 8;
    public static $conformidade_umid_min = 30;
    public static $conformidade_umid_max = 60;

    // Configurações de email (do .env)
    public static $email_alerta = false;
    public static $email_smtp = '';
    public static $email_usuario = '';
    public static $email_senha = '';
    public static $email_destino = '';

    // Configurações de WhatsApp (CallMeBot) (do .env)
    public static $whatsapp_alerta = false;
    public static $whatsapp_telefone = '';
    public static $whatsapp_apikey = '';

    // Tokens de cron (do .env)
    public static $cron_watchdog_token = '';
    public static $cron_preditivo_token = '';

    public static function carregarConfiguracoes() {
        // 1. Tenta carregar do .env raiz (suporte para execuções locais sem Docker)
        $envFile = __DIR__ . '/../.env';
        if (file_exists($envFile)) {
            $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            foreach ($lines as $line) {
                if (strpos(trim($line), '#') === 0) continue;
                $parts = explode('=', $line, 2);
                if (count($parts) === 2) {
                    $name = trim($parts[0]);
                    $value = trim($parts[1]);
                    if (!array_key_exists($name, $_SERVER) && !array_key_exists($name, $_ENV)) {
                        putenv(sprintf('%s=%s', $name, $value));
                        $_ENV[$name] = $value;
                        $_SERVER[$name] = $value;
                    }
                }
            }
        }

        // 2. Carrega configurações de Sistema Base
        self::$debug = getenv('APP_DEBUG') === 'true';
        
        // 3. Integra as configurações salvas pelo Painel (settings.json) com as do .env
        $settingsFile = __DIR__ . '/settings.json';
        $settings = file_exists($settingsFile) ? json_decode(file_get_contents($settingsFile), true) : [];
        
        self::$api_key_esp32 = !empty($settings['api_key_esp32']) ? $settings['api_key_esp32'] : (getenv('API_KEY_ESP32') ?: '');
        
        self::$email_alerta = !empty($settings['email_usuario']) || getenv('EMAIL_ALERTA') === 'true';
        self::$email_smtp = !empty($settings['email_smtp']) ? $settings['email_smtp'] : (getenv('EMAIL_SMTP') ?: '');
        self::$email_usuario = !empty($settings['email_usuario']) ? $settings['email_usuario'] : (getenv('EMAIL_USUARIO') ?: '');
        self::$email_senha = !empty($settings['email_senha']) ? $settings['email_senha'] : (getenv('EMAIL_SENHA') ?: '');
        self::$email_destino = !empty($settings['email_destino']) ? $settings['email_destino'] : (getenv('EMAIL_DESTINO') ?: '');
        
        self::$whatsapp_alerta = !empty($settings['whatsapp_alerta']) || getenv('WHATSAPP_ALERTA') === 'true';
        self::$whatsapp_telefone = !empty($settings['whatsapp_telefone']) ? $settings['whatsapp_telefone'] : (getenv('WHATSAPP_TELEFONE') ?: '');
        self::$whatsapp_apikey = !empty($settings['whatsapp_apikey']) ? $settings['whatsapp_apikey'] : (getenv('WHATSAPP_APIKEY') ?: '');

        self::$cron_watchdog_token = getenv('CRON_WATCHDOG_TOKEN') ?: 'iot_seguro_2026';
        self::$cron_preditivo_token = getenv('CRON_PREDITIVO_TOKEN') ?: 'iot_preditivo_2026';
        
        if (empty(self::$api_key_esp32)) {
            // Removido o throw exception para permitir que o usuário consiga entrar na página e configurar a chave!
        }
    }
}

try {
    Config::carregarConfiguracoes();
} catch (\Exception $e) {
    die('❌ Erro na configuração: ' . $e->getMessage());
}
?>