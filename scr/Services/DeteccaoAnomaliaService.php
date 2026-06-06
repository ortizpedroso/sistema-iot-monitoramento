<?php
namespace App\Services;

class DeteccaoAnomaliaService {
    private \mysqli $conn;
    private float $z_score_limite = 3.0;

    // Desvio absoluto mínimo para acionar Z-Score.
    // Abaixo desse valor, a diferença pode ser apenas ruído de quantização do DHT11 (resolução 1°C / 1%).
    private float $desvio_minimo_temp = 1.0; // °C
    private float $desvio_minimo_umid = 2.0; // %

    public static function obterRegras(\mysqli $conn) {
        $regras = [];
        $resultado = $conn->query("SELECT * FROM ambientes");
        if ($resultado) {
            while ($row = $resultado->fetch_assoc()) {
                $regras[$row['codigo_dispositivo']] = $row;
            }
        }
        return $regras;
    }

    public function __construct(\mysqli $conn) {
        $this->conn = $conn;
    }

    public function detectarAnomalia(float $temperatura, float $umidade, ?string $dispositivo = null) {
        try {
            $eh_anomalia = false;
            $severidade = null;
            $motivos = [];

            // 1. Verificação de Limites Absolutos (Regras de Negócio e Normas)
            $regras = self::obterRegras($this->conn);
            if ($dispositivo && isset($regras[$dispositivo])) {
                $regra = $regras[$dispositivo];
                if ($temperatura < $regra['temp_min'] || $temperatura > $regra['temp_max']) {
                    $eh_anomalia = true;
                    $severidade = $regra['prioridade'];
                    $motivos[] = "Temp. fora da norma ({$regra['temp_min']} a {$regra['temp_max']}°C)";
                }
                if ($umidade < $regra['umid_min'] || $umidade > $regra['umid_max']) {
                    $eh_anomalia = true;
                    if ($severidade !== 'CRÍTICA') $severidade = $regra['prioridade'];
                    $motivos[] = "Umid. fora da norma ({$regra['umid_min']} a {$regra['umid_max']}%)";
                }
            }

            // 2. Sistema de Cache para o Z-Score (Evita gargalo no Banco de Dados)
            $cache_file = __DIR__ . '/../../config/zscore_cache.json';
            $cache_data = file_exists($cache_file) ? json_decode(file_get_contents($cache_file), true) : [];
            $agora = time();
            $tempo_cache = 300; // 5 minutos de validade do cache

            if ($dispositivo && isset($cache_data[$dispositivo]) && ($agora - $cache_data[$dispositivo]['timestamp'] < $tempo_cache)) {
                // Utilizar cálculos estatísticos salvos em memória
                $media_temp = $cache_data[$dispositivo]['media_temp'];
                $media_umid = $cache_data[$dispositivo]['media_umid'];
                $desvio_temp = $cache_data[$dispositivo]['desvio_temp'];
                $desvio_umid = $cache_data[$dispositivo]['desvio_umid'];
            } else {
                // Se o cache expirou, buscar as 100 leituras do banco para recalcular
                $leituraModel = new \App\Models\Leitura($this->conn);
                $leituras = $leituraModel->obterTodas(100, $dispositivo);

                if (count($leituras) < 10) {
                    return [
                        'eh_anomalia' => $eh_anomalia,
                        'severidade' => $severidade,
                        'motivo' => $eh_anomalia ? implode(' | ', $motivos) : 'Dados insuficientes para análise estatística'
                    ];
                }

                // Calcular Novas Estatísticas
                $temps = array_column($leituras, 'temperatura');
                $umids = array_column($leituras, 'umidade');
                
                $media_temp = array_sum($temps) / count($temps);
                $media_umid = array_sum($umids) / count($umids);
                $desvio_temp = $this->calcularDesvio($temps, $media_temp);
                $desvio_umid = $this->calcularDesvio($umids, $media_umid);
                
                // Salvar o novo resultado no Cache para os próximos 5 minutos
                if ($dispositivo) {
                    $cache_data[$dispositivo] = [
                        'timestamp' => $agora,
                        'media_temp' => $media_temp,
                        'media_umid' => $media_umid,
                        'desvio_temp' => $desvio_temp,
                        'desvio_umid' => $desvio_umid
                    ];
                    file_put_contents($cache_file, json_encode($cache_data), LOCK_EX);
                }
            }

            // Z-Score — só aciona se o desvio absoluto superar a resolução do sensor.
            // Isso evita falsos positivos causados pela quantização de 1°C/1% do DHT11.
            $diff_temp = abs($temperatura - $media_temp);
            $diff_umid = abs($umidade - $media_umid);

            $z_score_temp = $diff_temp / ($desvio_temp + 0.001);
            $z_score_umid = $diff_umid / ($desvio_umid + 0.001);

            $zscore_temp_ativo = $diff_temp >= $this->desvio_minimo_temp && $z_score_temp > $this->z_score_limite;
            $zscore_umid_ativo = $diff_umid >= $this->desvio_minimo_umid && $z_score_umid > $this->z_score_limite;

            if ($zscore_temp_ativo || $zscore_umid_ativo) {
                $eh_anomalia = true;
                $nova_severidade = $this->calcularSeveridade($z_score_temp, $z_score_umid);

                // Garante que o Z-Score não rebaixe uma severidade definida por Norma
                if ($this->getPesoSeveridade($nova_severidade) > $this->getPesoSeveridade($severidade)) {
                    $severidade = $nova_severidade;
                }
                $motivos[] = 'Desvio estatístico detectado (Z-Score > ' . $this->z_score_limite . 'σ)';
            }

            return [
                'eh_anomalia' => $eh_anomalia,
                'z_score_temp' => round($z_score_temp, 2),
                'z_score_umid' => round($z_score_umid, 2),
                'media_temp' => round($media_temp, 2),
                'media_umid' => round($media_umid, 2),
                'desvio_temp' => round($desvio_temp, 2),
                'desvio_umid' => round($desvio_umid, 2),
                'severidade' => $severidade,
                'motivo' => implode(' | ', $motivos)
            ];

        } catch (\Exception $e) {
            return [
                'eh_anomalia' => false,
                'erro' => $e->getMessage()
            ];
        }
    }

    private function calcularDesvio(array $dados, float $media) {
        $soma = 0;
        foreach ($dados as $valor) {
            $soma += pow($valor - $media, 2);
        }
        return sqrt($soma / count($dados));
    }

    private function calcularSeveridade(float $z_temp, float $z_umid) {
        $z_max = max($z_temp, $z_umid);

        if ($z_max > 5) return 'CRÍTICA';
        if ($z_max > 4) return 'ALTA';
        if ($z_max > 3) return 'MÉDIA';
        return 'BAIXA';
    }

    private function getPesoSeveridade(?string $sev) {
        if ($sev === null) return 0;
        $pesos = ['BAIXA' => 1, 'MÉDIA' => 2, 'ALTA' => 3, 'CRÍTICA' => 4];
        return $pesos[$sev] ?? 0;
    }
}
?>