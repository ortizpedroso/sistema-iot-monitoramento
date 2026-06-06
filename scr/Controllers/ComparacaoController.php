<?php
namespace App\Controllers;

use App\Models\Leitura;
use App\Services\DeteccaoAnomaliaService;

class ComparacaoController {
    private Leitura $leituraModel;
    private array $ambientes;

    public function __construct(\mysqli $conn) {
        $this->leituraModel = new Leitura($conn);
        $this->ambientes = DeteccaoAnomaliaService::obterRegras($conn);
    }

    public function obterAmbientes(): array {
        return $this->ambientes;
    }

    public function comparar(string $prototipo, string $local, string $inicio, string $fim): array {
        $codigos = array_keys($this->ambientes);
        $erro = null;

        if (!in_array($prototipo, $codigos, true)) {
            $erro = 'Equipamento protótipo inválido.';
        } elseif (!in_array($local, $codigos, true)) {
            $erro = 'Equipamento local inválido.';
        } elseif ($prototipo === $local) {
            $erro = 'Selecione equipamentos diferentes para comparar (protótipo e local).';
        } elseif (strtotime($inicio) > strtotime($fim)) {
            $erro = 'A data inicial deve ser anterior ou igual à data final.';
        }

        if ($erro) {
            return ['erro' => $erro];
        }

        $leiturasPrototipo = $this->leituraModel->obterPorPeriodo($prototipo, $inicio, $fim);
        $leiturasLocal = $this->leituraModel->obterPorPeriodo($local, $inicio, $fim);
        $statsPrototipo = $this->leituraModel->obterEstatisticasPorPeriodo($prototipo, $inicio, $fim);
        $statsLocal = $this->leituraModel->obterEstatisticasPorPeriodo($local, $inicio, $fim);

        $totalPrototipo = $this->leituraModel->contarPorPeriodo($prototipo, $inicio, $fim);
        $totalLocal = $this->leituraModel->contarPorPeriodo($local, $inicio, $fim);

        $deltaTemp = null;
        $deltaUmid = null;
        if ($statsPrototipo && $statsLocal
            && ($statsPrototipo['total_leituras'] ?? 0) > 0
            && ($statsLocal['total_leituras'] ?? 0) > 0) {
            $deltaTemp = round($statsLocal['temp_media'] - $statsPrototipo['temp_media'], 2);
            $deltaUmid = round($statsLocal['umidade_media'] - $statsPrototipo['umidade_media'], 2);
        }

        return [
            'prototipo' => [
                'codigo' => $prototipo,
                'nome' => $this->nomeAmbiente($prototipo),
                'localizacao' => $this->ambientes[$prototipo]['localizacao'] ?? null,
                'leituras' => $leiturasPrototipo,
                'stats' => $statsPrototipo,
                'total_no_periodo' => $totalPrototipo,
                'truncado' => $totalPrototipo > Leitura::LIMITE_PERIODO,
            ],
            'local' => [
                'codigo' => $local,
                'nome' => $this->nomeAmbiente($local),
                'localizacao' => $this->ambientes[$local]['localizacao'] ?? null,
                'leituras' => $leiturasLocal,
                'stats' => $statsLocal,
                'total_no_periodo' => $totalLocal,
                'truncado' => $totalLocal > Leitura::LIMITE_PERIODO,
            ],
            'delta' => [
                'temperatura' => $deltaTemp,
                'umidade' => $deltaUmid,
            ],
            'limite_exibido' => Leitura::LIMITE_PERIODO,
        ];
    }

    public function obterJSON(): void {
        header('Content-Type: application/json; charset=utf-8');

        $prototipo = $_GET['prototipo'] ?? '';
        $local = $_GET['local'] ?? '';
        $inicio = $_GET['data_inicio'] ?? date('Y-m-d', strtotime('-7 days'));
        $fim = $_GET['data_fim'] ?? date('Y-m-d');

        $resultado = $this->comparar($prototipo, $local, $inicio, $fim);

        if (isset($resultado['erro'])) {
            http_response_code(400);
            echo json_encode(['status' => 'erro', 'mensagem' => $resultado['erro']]);
            exit;
        }

        echo json_encode(['status' => 'sucesso', 'dados' => $resultado], JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function nomeAmbiente(string $codigo): string {
        return $this->ambientes[$codigo]['nome'] ?? str_replace('_', ' ', $codigo);
    }
}
