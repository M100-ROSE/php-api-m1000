<?php
declare(strict_types=1);

class RegraException extends Exception
{
    public int $status;

    public function __construct(string $mensagem, int $status = 400)
    {
        parent::__construct($mensagem);
        $this->status = $status;
    }
}

/**
 * Loja de itens de estoque com persistência em JSON.
 * Valores monetários em centavos inteiros.
 */
class Loja
{
    private string $caminho;
    /** @var array<int, array<string, mixed>> */
    private array $itens = [];

    public function __construct(string $caminho)
    {
        $this->caminho = $caminho;
        if (is_file($caminho)) {
            $conteudo = file_get_contents($caminho);
            if ($conteudo !== false && trim($conteudo) !== '') {
                $dados = json_decode($conteudo, true);
                if (is_array($dados)) {
                    $this->itens = array_values($dados);
                }
            }
        }
    }

    private function salvar(): void
    {
        $diretorio = dirname($this->caminho);
        if (!is_dir($diretorio)) {
            mkdir($diretorio, 0777, true);
        }
        file_put_contents(
            $this->caminho,
            json_encode($this->itens, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );
    }

    /** @return array<string, mixed> dados validados e normalizados */
    private function validar(array $dados): array
    {
        $nome = trim((string)($dados['nome'] ?? ''));
        if ($nome === '') {
            throw new RegraException('O nome é obrigatório.');
        }
        $precoBruto = $dados['precoCentavos'] ?? null;
        if (!is_numeric($precoBruto) || (int)$precoBruto <= 0) {
            throw new RegraException('precoCentavos deve ser um inteiro maior que zero.');
        }
        $estoqueBruto = $dados['estoque'] ?? 0;
        if (!is_numeric($estoqueBruto) || (int)$estoqueBruto < 0) {
            throw new RegraException('estoque não pode ser negativo.');
        }
        $categoria = trim((string)($dados['categoria'] ?? ''));
        if ($categoria === '') {
            $categoria = 'geral';
        }
        return [
            'nome' => $nome,
            'categoria' => $categoria,
            'precoCentavos' => (int)$precoBruto,
            'estoque' => (int)$estoqueBruto,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function listar(string $categoria = '', string $busca = ''): array
    {
        $resultado = [];
        foreach ($this->itens as $item) {
            if ($categoria !== '' && $item['categoria'] !== $categoria) {
                continue;
            }
            if ($busca !== '' && stripos((string)$item['nome'], $busca) === false) {
                continue;
            }
            $resultado[] = $item;
        }
        usort($resultado, fn($a, $b) => $a['id'] <=> $b['id']);
        return $resultado;
    }

    /**
     * Exporta os itens filtrados como CSV (mesmos filtros e ordenação de listar()).
     *
     * Formato estável: delimitador vírgula, cabeçalho
     * id,nome,categoria,precoCentavos,estoque,criadoEm, valores monetários
     * em centavos inteiros (precoCentavos, como no restante da API) e BOM
     * UTF-8 inicial para o Excel pt-BR reconhecer os acentos.
     * Lista vazia gera apenas BOM + cabeçalho.
     *
     * @return string conteúdo CSV completo, já com BOM e quebras de linha
     */
    public function exportarCsv(string $categoria = '', string $busca = ''): string
    {
        $itens = $this->listar($categoria, $busca);
        $fluxo = fopen('php://temp', 'r+b');
        if ($fluxo === false) {
            throw new RegraException('Não foi possível gerar o CSV.', 500);
        }
        try {
            fwrite($fluxo, "\xEF\xBB\xBF");
            fputcsv($fluxo, ['id', 'nome', 'categoria', 'precoCentavos', 'estoque', 'criadoEm'], ',', '"');
            foreach ($itens as $item) {
                fputcsv($fluxo, [
                    (string)(int)($item['id'] ?? 0),
                    (string)($item['nome'] ?? ''),
                    (string)($item['categoria'] ?? ''),
                    (string)(int)($item['precoCentavos'] ?? 0),
                    (string)(int)($item['estoque'] ?? 0),
                    (string)($item['criadoEm'] ?? ''),
                ], ',', '"');
            }
            rewind($fluxo);
            $csv = stream_get_contents($fluxo);
            return $csv === false ? '' : $csv;
        } finally {
            fclose($fluxo);
        }
    }

    public function buscar(int $id): ?array
    {
        foreach ($this->itens as $item) {
            if ((int)$item['id'] === $id) {
                return $item;
            }
        }
        return null;
    }

    public function criar(array $dados): array
    {
        $validados = $this->validar($dados);
        $maior = 0;
        foreach ($this->itens as $item) {
            $maior = max($maior, (int)$item['id']);
        }
        $item = $validados + [
            'id' => $maior + 1,
            'criadoEm' => gmdate('c'),
        ];
        // ordena chaves para uma saída legível: id primeiro
        $item = [
            'id' => $item['id'],
            'nome' => $item['nome'],
            'categoria' => $item['categoria'],
            'precoCentavos' => $item['precoCentavos'],
            'estoque' => $item['estoque'],
            'criadoEm' => $item['criadoEm'],
        ];
        $this->itens[] = $item;
        $this->salvar();
        return $item;
    }

  /**
     * @return array<string, mixed>
     */
    public function atualizar(int $id, array $dados): array
    {
        $validados = $this->validar($dados);
        foreach ($this->itens as $i => $item) {
            if ((int)$item['id'] === $id) {
                $atualizado = [
                    'id' => $id,
                    'nome' => $validados['nome'],
                    'categoria' => $validados['categoria'],
                    'precoCentavos' => $validados['precoCentavos'],
                    'estoque' => $validados['estoque'],
                    'criadoEm' => $item['criadoEm'],
                ];
                $this->itens[$i] = $atualizado;
                $this->salvar();
                return $atualizado;
            }
        }
        throw new RegraException('Item não encontrado.', 404);
    }

    public function remover(int $id): bool
    {
        foreach ($this->itens as $i => $item) {
            if ((int)$item['id'] === $id) {
                array_splice($this->itens, $i, 1);
                $this->salvar();
                return true;
            }
        }
        return false;
    }

    public function resumir(): array
    {
        $porCategoria = [];
        $totalValor = 0;
        foreach ($this->itens as $item) {
            $valor = (int)$item['precoCentavos'] * (int)$item['estoque'];
            $totalValor += $valor;
            $categoria = (string)$item['categoria'];
            if (!isset($porCategoria[$categoria])) {
                $porCategoria[$categoria] = ['categoria' => $categoria, 'itens' => 0, 'valorCentavos' => 0];
            }
            $porCategoria[$categoria]['itens']++;
            $porCategoria[$categoria]['valorCentavos'] += $valor;
        }
        $lista = array_values($porCategoria);
        usort($lista, function ($a, $b) {
            if ($a['valorCentavos'] !== $b['valorCentavos']) {
                return $b['valorCentavos'] <=> $a['valorCentavos'];
            }
            return strcmp($a['categoria'], $b['categoria']);
        });
        return [
            'totalItens' => count($this->itens),
            'valorEstoqueCentavos' => $totalValor,
            'porCategoria' => $lista,
        ];
    }
}
