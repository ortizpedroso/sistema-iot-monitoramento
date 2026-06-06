<?php
namespace App\Services;

use Config\Config;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

class NotificacaoService {

    public static function podeEnviarAlerta(string $identificador, int $minutos_cooldown = 30): bool {
        $arquivo = __DIR__ . '/../../config/cooldowns.json';
        $cooldowns = [];
        if (file_exists($arquivo)) {
            $cooldowns = json_decode(file_get_contents($arquivo), true) ?: [];
        }

        $agora = time();
        if (isset($cooldowns[$identificador])) {
            if (($agora - $cooldowns[$identificador]) < ($minutos_cooldown * 60)) {
                return false; // Ainda em cooldown
            }
        }

        $cooldowns[$identificador] = $agora;
        file_put_contents($arquivo, json_encode($cooldowns), LOCK_EX);
        return true;
    }
    
    public static function enviarWhatsApp(string $mensagem) {
        // Verifica se o envio está ativado nas configurações
        if (!Config::$whatsapp_alerta) {
            return false;
        }

        $telefone = Config::$whatsapp_telefone;
        
        // Mantém ESTRITAMENTE apenas os números, removendo o '+' e espaços (exigência do CallMeBot)
        $telefone = preg_replace('/[^\d]/', '', $telefone);
        
        $apikey = Config::$whatsapp_apikey;
        
        // Formata a mensagem para o padrão de URL (substitui espaços, quebras de linha, etc)
        $mensagem_url = urlencode($mensagem);
        $telefone_url = urlencode($telefone); // Codifica o '+' para '%2B' para a URL não quebrar
        
        // URL oficial da API gratuita do CallMeBot
        $url = "https://api.callmebot.com/whatsapp.php?phone={$telefone_url}&text={$mensagem_url}&apikey={$apikey}";
        
        // Envia a requisição HTTP via cURL (silenciosamente)
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5); // Timeout rápido para não travar o ESP32
        
        // Segurança Crítica: SSL verification SEMPRE ATIVO contra MITM
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

        $resultado = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        
        if ($resultado === false) {
            if (Config::$debug) {
                error_log("Erro cURL no envio do WhatsApp: " . curl_error($ch));
            }
        } elseif ($http_code !== 200) {
            if (Config::$debug) {
                error_log("Erro na API CallMeBot (HTTP {$http_code}): " . $resultado);
            }
            $resultado = false; // Força retorno falso se a API recusar a mensagem
        }
        curl_close($ch);

        return $resultado !== false;
    }

    public static function enviarEmail(string $assunto, string $mensagem_html) {
        // Verifica se o envio está ativado e se existe um e-mail configurado
        if (!Config::$email_alerta || empty(Config::$email_usuario)) {
            return false;
        }

        $para = !empty(Config::$email_destino) ? Config::$email_destino : Config::$email_usuario;
        
        $mail = new PHPMailer(true);

        try {
            // Configurações do Servidor SMTP
            $mail->isSMTP();
            $mail->Host       = Config::$email_smtp;
            $mail->SMTPAuth   = true;
            $mail->Username   = Config::$email_usuario;
            $mail->Password   = Config::$email_senha;
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = 587; // 587 para TLS ou 465 para SSL

            // Segurança Crítica: SSL verification SEMPRE ATIVO contra MITM
            $mail->SMTPOptions = array(
                'ssl' => array(
                    'verify_peer' => true,
                    'verify_peer_name' => true,
                    'allow_self_signed' => false
                )
            );

            // Remetente e Destinatário
            $mail->setFrom(Config::$email_usuario, 'Sistema IoT');
            $mail->addAddress($para);

            // Conteúdo do E-mail
            $mail->isHTML(true);
            $mail->CharSet = 'UTF-8';
            $mail->Subject = $assunto;
            $mail->Body    = $mensagem_html;

            $mail->send();
            return true;
        } catch (Exception $e) {
            if (Config::$debug) {
                error_log("Erro ao enviar e-mail: {$mail->ErrorInfo}");
            }
            return false;
        }
    }
}
?>