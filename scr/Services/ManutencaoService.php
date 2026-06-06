<?php
namespace App\Services;

use App\Models\EstatisticaMensal;
use App\Models\Leitura;

class ManutencaoService {
    private \mysqli $conn;
    private string $arquivoControle;
    private string $arquivoConsolidacao;

    public function __construct(\mysqli $conn) {
        $this->conn = $conn;
        $this->arquivoControle = __DIR__ . '/../../config/ultima_limpeza.txt';
        $this->arquivoConsolidacao = __DIR__ . '/../../config/ultima_consolidacao.txt';
    }

    public function executar(bool $forcar = false): array {
        $hoje = date('Y-m-d');
        $mesAtual = date('Y-m');
        $resultado = [
            'executou' => false,
            'consolidacao' => false,
            'limpeza' => false,
            'registros_removidos' => 0,
        ];

        if (!$forcar && file_exists($this->arquivoControle) && file_get_contents($this->arquivoControle) === $hoje) {
            return $resultado;
        }

        file_put_contents($this->arquivoControle, $hoje, LOCK_EX);
        $resultado['executou'] = true;

        if ($forcar || !file_exists($this->arquivoConsolidacao) || file_get_contents($this->arquivoConsolidacao) !== $mesAtual) {
            $mesPassado = (int)date('m', strtotime('-1 month'));
            $anoMesPassado = (int)date('Y', strtotime('-1 month'));

            $estatisticaModel = new EstatisticaMensal($this->conn);
            $estatisticaModel->criarTabela();
            $estatisticaModel->consolidarMes($mesPassado, $anoMesPassado);

            file_put_contents($this->arquivoConsolidacao, $mesAtual, LOCK_EX);
            $resultado['consolidacao'] = true;
        }

        $leituraModel = new Leitura($this->conn);
        $resultado['registros_removidos'] = $leituraModel->limparAntigas(60);
        $resultado['limpeza'] = true;

        return $resultado;
    }
}
