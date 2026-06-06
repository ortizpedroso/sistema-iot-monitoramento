<?php
/**
 * =============================================================================
 * SERVIÇO DE DETECÇÃO DE ANOMALIAS — ALGORITMO EM TRÊS CAMADAS
 * =============================================================================
 * TCC: Plataforma IoT de Monitoramento Ambiental com Detecção de Anomalias
 * Especialização em Computação Aplicada à Indústria 4.0 — UFRR, 2026
 * Autor: Pedro Ortiz
 * Repositório: https://github.com/ortizpedroso/sistema-iot-monitoramento
 * -----------------------------------------------------------------------------
 * FUNÇÃO DESTE MÓDULO (Seção 4.4 do TCC):
 *   Implementa o algoritmo de detecção de anomalias em três camadas,
 *   executado a cada leitura recebida do ESP32.
 *
 * CAMADA 1 — LIMITES ABSOLUTOS (Detecção Reativa):
 *   Compara temperatura e umidade contra limites mínimo e máximo
 *   parametrizáveis por ambiente. Baseia-se em normas regulatórias:
 *   - ASHRAE Standard 55: Datacenters (18–27 °C | 20–60 % UR)
 *   - ANVISA RDC-216: Almoxarifados de medicamentos (15–30 °C | 40–60 % UR)
 *   Classifica como ALTA ou CRÍTICA conforme severidade configurada.
 *
 * CAMADA 2 — Z-SCORE (Detecção Comportamental/Preditiva):
 *   Detecta desvios estatísticos em relação à média das últimas 100 leituras
 *   do mesmo dispositivo. Classifica como DESVIO quando |Z| > 3σ.
 *   Fórmula: Z = (X - μ) / σ
 *   onde X = leitura atual, μ = média histórica, σ = desvio padrão.
 *   Limiar Z > 3: padrão estatístico que delimita eventos raros
 *   (apenas 0,27% das leituras normais superam esse valor).
 *   Filtro mínimo de 1,0 °C e 2,0 % evita falsos positivos causados
 *   pela resolução de 1 °C / 1 % do sensor DHT11.
 *
 * CAMADA 3 — MÉDIA MÓVEL SIMPLES (Análise de Tendência):
 *   Implementada sobre consolidado mensal (EstatisticaMensal.php) para
 *   suporte à manutenção preditiva baseada em condição. Não gera alertas
 *   em tempo real — utilizada em relatórios e análise histórica.
 * =============================================================================
 */

namespace App\Services;

class DeteccaoAnomaliaService {
    private \mysqli $conn;

    /**
     * Limiar do Z-Score para classificação de desvio comportamental.
     * Z > 3σ: probabilidade de ocorrência natural < 0,27% (Seção 4.4.2 do TCC).
     */
    private float $z_score_limite = 3.0;

    /**
     * Desvio absoluto mínimo para acionar o Z-Score.
     * Abaixo desses valores, a diferença pode ser apenas ruído de quantização
     * do DHT11 (resolução 1 °C / 1 %) — evita falsos positivos (Seção 3.3 do TCC).
     */
    private float $desvio_minimo_temp = 1.0; // °C — resolução do DHT11
    private float $desvio_minimo_umid = 2.0; // % UR — tolerância para umidade

    /**
     * Carrega as regras de todos os ambientes cadastrados (limites, norma, prioridade).
     * Indexado pelo código do dispositivo para acesso O(1) na detecção.
     */
    public static function obterRegras(\mysqli $conn): array {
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

    /**
     * Ponto de entrada principal do algoritmo de detecção.
     * Executa as Camadas 1 e 2 em sequência para cada leitura recebida.
     *
     * @param float       $temperatura  Temperatura lida pelo ESP32 (°C)
     * @param float       $umidade      Umidade lida pelo ESP32 (% UR)
     * @param string|null $dispositivo  ID do dispositivo (ESP32_<MAC>)
     * @return array Resultado com: eh_anomalia, severidade, motivo, Z-Scores e estatísticas
     */
    public function detectarAnomalia(float $temperatura, float $umidade, ?string $dispositivo = null): array {
        try {
            $eh_anomalia = false;
            $severidade  = null;
            $motivos     = [];

            // ─── CAMADA 1: LIMITES ABSOLUTOS ─────────────────────────────────────
            // Verifica conformidade com os limites parametrizados por ambiente.
            // Cada ambiente pode ter limites distintos conforme sua norma regulatória.
            $regras = self::obterRegras($this->conn);
            if ($dispositivo && isset($regras[$dispositivo])) {
                $regra = $regras[$dispositivo];

                if ($temperatura < $regra['temp_min'] || $temperatura > $regra['temp_max']) {
                    $eh_anomalia = true;
                    $severidade  = $regra['prioridade'];
                    $motivos[]   = "Temp. fora da norma ({$regra['temp_min']} a {$regra['temp_max']}°C)";
                }

                if ($umidade < $regra['umid_min'] || $umidade > $regra['umid_max']) {
                    $eh_anomalia = true;
                    // Não rebaixa severidade já definida como CRÍTICA
                    if ($severidade !== 'CRÍTICA') $severidade = $regra['prioridade'];
                    $motivos[] = "Umid. fora da norma ({$regra['umid_min']} a {$regra['umid_max']}%)";
                }
            }

            // ─── CAMADA 2: Z-SCORE (DESVIO COMPORTAMENTAL) ───────────────────────
            // Cache de 5 minutos evita recálculo a cada leitura (30s de intervalo).
            // Quando o cache expira, busca as últimas 100 leituras do banco.
            $cache_file = __DIR__ . '/../../config/zscore_cache.json';
            $cache_data = file_exists($cache_file) ? json_decode(file_get_contents($cache_file), true) : [];
            $agora      = time();
            $tempo_cache = 300; // 5 minutos

            if ($dispositivo && isset($cache_data[$dispositivo])
                && ($agora - $cache_data[$dispositivo]['timestamp'] < $tempo_cache)) {
                // Reutiliza estatísticas em cache — evita gargalo no banco de dados
                $media_temp  = $cache_data[$dispositivo]['media_temp'];
                $media_umid  = $cache_data[$dispositivo]['media_umid'];
                $desvio_temp = $cache_data[$dispositivo]['desvio_temp'];
                $desvio_umid = $cache_data[$dispositivo]['desvio_umid'];
            } else {
                // Busca as últimas 100 leituras para recalcular μ e σ
                // Janela de 100 leituras = ~50 minutos de histórico (30s de intervalo)
                $leituraModel = new \App\Models\Leitura($this->conn);
                $leituras     = $leituraModel->obterTodas(100, $dispositivo);

                // Mínimo de 10 leituras para que o Z-Score seja estatisticamente válido
                if (count($leituras) < 10) {
                    return [
                        'eh_anomalia' => $eh_anomalia,
                        'severidade'  => $severidade,
                        'motivo'      => $eh_anomalia
                            ? implode(' | ', $motivos)
                            : 'Dados insuficientes para análise estatística (mínimo 10 leituras)'
                    ];
                }

                // Calcula média (μ) e desvio padrão (σ) da janela histórica
                $temps = array_column($leituras, 'temperatura');
                $umids = array_column($leituras, 'umidade');

                $media_temp  = array_sum($temps) / count($temps);
                $media_umid  = array_sum($umids) / count($umids);
                $desvio_temp = $this->calcularDesvio($temps, $media_temp);
                $desvio_umid = $this->calcularDesvio($umids, $media_umid);

                // Persiste estatísticas no cache para os próximos 5 minutos
                if ($dispositivo) {
                    $cache_data[$dispositivo] = [
                        'timestamp'   => $agora,
                        'media_temp'  => $media_temp,
                        'media_umid'  => $media_umid,
                        'desvio_temp' => $desvio_temp,
                        'desvio_umid' => $desvio_umid,
                    ];
                    file_put_contents($cache_file, json_encode($cache_data), LOCK_EX);
                }
            }

            // Cálculo do Z-Score para temperatura e umidade
            // Z = (X - μ) / σ  — mede quantos desvios padrão X está da média
            $diff_temp = abs($temperatura - $media_temp);
            $diff_umid = abs($umidade - $media_umid);

            // +0.001 evita divisão por zero quando σ ≈ 0 (ambiente totalmente estável)
            $z_score_temp = $diff_temp / ($desvio_temp + 0.001);
            $z_score_umid = $diff_umid / ($desvio_umid + 0.001);

            // Aciona DESVIO somente se Z > 3σ E desvio absoluto supera a
            // resolução do sensor (filtro anti-ruído do DHT11)
            $zscore_temp_ativo = $diff_temp >= $this->desvio_minimo_temp && $z_score_temp > $this->z_score_limite;
            $zscore_umid_ativo = $diff_umid >= $this->desvio_minimo_umid && $z_score_umid > $this->z_score_limite;

            if ($zscore_temp_ativo || $zscore_umid_ativo) {
                $eh_anomalia   = true;
                $nova_severidade = $this->calcularSeveridade($z_score_temp, $z_score_umid);

                // Z-Score não rebaixa severidade já elevada pela Camada 1
                if ($this->getPesoSeveridade($nova_severidade) > $this->getPesoSeveridade($severidade)) {
                    $severidade = $nova_severidade;
                }
                $motivos[] = 'Desvio estatístico detectado (Z-Score > ' . $this->z_score_limite . 'σ)';
            }

            return [
                'eh_anomalia'  => $eh_anomalia,
                'z_score_temp' => round($z_score_temp, 2),
                'z_score_umid' => round($z_score_umid, 2),
                'media_temp'   => round($media_temp, 2),
                'media_umid'   => round($media_umid, 2),
                'desvio_temp'  => round($desvio_temp, 2),
                'desvio_umid'  => round($desvio_umid, 2),
                'severidade'   => $severidade,
                'motivo'       => implode(' | ', $motivos)
            ];

        } catch (\Exception $e) {
            return ['eh_anomalia' => false, 'erro' => $e->getMessage()];
        }
    }

    /**
     * Calcula o desvio padrão populacional de um conjunto de valores.
     * σ = √( Σ(xi - μ)² / N )
     *
     * @param array $dados  Vetor de valores numéricos
     * @param float $media  Média aritmética do vetor
     * @return float Desvio padrão
     */
    private function calcularDesvio(array $dados, float $media): float {
        $soma = 0;
        foreach ($dados as $valor) {
            $soma += pow($valor - $media, 2);
        }
        return sqrt($soma / count($dados));
    }

    /**
     * Converte o Z-Score máximo em classificação de severidade.
     * Escala proporcional à magnitude do desvio detectado.
     *
     * @param float $z_temp  Z-Score da temperatura
     * @param float $z_umid  Z-Score da umidade
     * @return string Classificação: BAIXA | MÉDIA | ALTA | CRÍTICA
     */
    private function calcularSeveridade(float $z_temp, float $z_umid): string {
        $z_max = max($z_temp, $z_umid);
        if ($z_max > 5) return 'CRÍTICA';
        if ($z_max > 4) return 'ALTA';
        if ($z_max > 3) return 'MÉDIA';
        return 'BAIXA';
    }

    /**
     * Retorna peso numérico de uma severidade para comparação entre camadas.
     * Garante que a Camada 1 nunca seja rebaixada pela Camada 2.
     */
    private function getPesoSeveridade(?string $sev): int {
        if ($sev === null) return 0;
        $pesos = ['BAIXA' => 1, 'MÉDIA' => 2, 'ALTA' => 3, 'CRÍTICA' => 4];
        return $pesos[$sev] ?? 0;
    }
}
