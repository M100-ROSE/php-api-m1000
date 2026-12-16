<?php
declare(strict_types=1);

// Testes da camada de negócio — rode com: php tests/test_loja.php
require_once dirname(__DIR__) . '/src/Loja.php';

$total = 0;
$falhas = 0;

function checar(bool $condicao, string $nome): void
{
    global $total, $falhas;
    $total++;
    if ($condicao) {
        echo "ok: {$nome}\n";
    } else {
        $falhas++;
        echo "FALHOU: {$nome}\n";
    }
}

$caminho = sys_get_temp_dir() . '/php-api-teste-' . getmypid() . '.json';
@unlink($caminho);
$loja = new Loja($caminho);

$item = $loja->criar(['nome' => 'Teclado', 'categoria' => 'perifericos', 'precoCentavos' => 34990, 'estoque' => 3]);
checar($item['id'] === 1, 'criar atribui id 1');
checar($item['nome'] === 'Teclado', 'criar guarda o nome');

$loja->criar(['nome' => 'Mouse', 'categoria' => 'perifericos', 'precoCentavos' => 12990, 'estoque' => 5]);
$loja->criar(['nome' => 'SSD 1TB', 'categoria' => 'componentes', 'precoCentavos' => 44990, 'estoque' => 2]);

$resumo = $loja->resumir();
checar($resumo['totalItens'] === 3, 'resumo conta os itens');
checar($resumo['valorEstoqueCentavos'] === 34990 * 3 + 12990 * 5 + 44990 * 2, 'resumo soma o valor em estoque');
// perifericos: 34990*3 + 12990*5 = 169920 > componentes: 44990*2 = 89980
checar($resumo['porCategoria'][0]['categoria'] === 'perifericos', 'resumo ordena categorias por valor');

checar(count($loja->listar('perifericos')) === 2, 'listar filtra por categoria');
checar(count($loja->listar('', 'ssd')) === 1, 'listar busca por nome (sem diferenciar caixa)');
checar($loja->buscar(2)['nome'] === 'Mouse', 'buscar por id');
checar($loja->buscar(999) === null, 'buscar inexistente retorna null');

$atualizado = $loja->atualizar(1, ['nome' => 'Teclado Pro', 'categoria' => 'perifericos', 'precoCentavos' => 39990, 'estoque' => 2]);
checar($atualizado['nome'] === 'Teclado Pro' && $atualizado['precoCentavos'] === 39990, 'atualizar troca os dados');

try {
    $loja->criar(['nome' => '', 'precoCentavos' => 100, 'estoque' => 1]);
    checar(false, 'nome vazio deveria lançar exceção');
} catch (RegraException $e) {
    checar($e->status === 400, 'nome vazio lança RegraException 400');
}

try {
    $loja->atualizar(999, ['nome' => 'X', 'precoCentavos' => 100, 'estoque' => 1]);
    checar(false, 'atualizar inexistente deveria lançar exceção');
} catch (RegraException $e) {
    checar($e->status === 404, 'atualizar inexistente lança 404');
}

// persistência: nova instância lê o mesmo arquivo
$recarregada = new Loja($caminho);
checar(count($recarregada->listar()) === 3, 'persistência em JSON entre instâncias');

checar($loja->remover(3) === true, 'remover existente');
checar($loja->remover(3) === false, 'remover de novo retorna false');
checar(count($loja->listar()) === 2, 'estoque diminui após remover');

/** @return array<int, string> linhas do CSV sem o BOM UTF-8 e sem a linha vazia final */
function linhasCsv(string $csv): array
{
    $semBom = $csv;
    if (substr($csv, 0, 3) === "\xEF\xBB\xBF") {
        $resto = substr($csv, 3);
        $semBom = $resto === false ? '' : $resto;
    }
    $linhas = explode("\n", $semBom);
    $linhas = array_map(fn($l) => rtrim($l, "\r"), $linhas);
    while ($linhas !== [] && end($linhas) === '') {
        array_pop($linhas);
    }
    return $linhas;
}

$cabecalhoCsv = 'id,nome,categoria,precoCentavos,estoque,criadoEm';

// exportação CSV: loja isolada para não interferir nas contagens acima
$caminhoCsv = sys_get_temp_dir() . '/php-api-teste-csv-' . getmypid() . '.json';
@unlink($caminhoCsv);
$lojaCsv = new Loja($caminhoCsv);
$lojaCsv->criar(['nome' => 'Teclado, mecânico', 'categoria' => 'perifericos', 'precoCentavos' => 34990, 'estoque' => 3]);
$lojaCsv->criar(['nome' => 'Mouse "Pro"', 'categoria' => 'perifericos', 'precoCentavos' => 12990, 'estoque' => 5]);
$lojaCsv->criar(['nome' => 'SSD 1TB', 'categoria' => 'componentes', 'precoCentavos' => 44990, 'estoque' => 2]);

$csv = $lojaCsv->exportarCsv();
checar(substr($csv, 0, 3) === "\xEF\xBB\xBF", 'csv começa com BOM UTF-8 para Excel pt-BR');
$linhas = linhasCsv($csv);
checar(($linhas[0] ?? '') === $cabecalhoCsv, 'csv tem cabeçalho estável');
checar(count($linhas) === 4, 'csv exporta cabeçalho + 3 itens');
checar(strpos($csv, '"Teclado, mecânico"') !== false, 'csv protege campo com vírgula entre aspas');

$idsCsv = array_map(fn($l) => (int)(str_getcsv($l)[0] ?? 0), array_slice($linhas, 1, 3));
checar($idsCsv === [1, 2, 3], 'csv ordena por id crescente');

$mouse = str_getcsv($linhas[2] ?? '');
checar(($mouse[1] ?? '') === 'Mouse "Pro"', 'csv escapa aspas internas do campo (round-trip via str_getcsv)');
checar(($mouse[3] ?? '') === '12990', 'csv mantém precoCentavos em centavos inteiros');

$linhasCat = linhasCsv($lojaCsv->exportarCsv('componentes'));
checar(count($linhasCat) === 2, 'csv filtra por categoria');
checar(strpos(implode("\n", $linhasCat), 'SSD 1TB') !== false, 'csv filtrado contém o item da categoria');

$linhasBusca = linhasCsv($lojaCsv->exportarCsv('', 'mouse'));
checar(count($linhasBusca) === 2, 'csv filtra por busca no nome (sem diferenciar caixa)');

// quebra de linha dentro do campo: o fputcsv envolve o campo em aspas
$lojaCsv->criar(['nome' => "Cabo\nUSB", 'categoria' => 'componentes', 'precoCentavos' => 1990, 'estoque' => 10]);
checar(strpos($lojaCsv->exportarCsv('', 'cabo'), "\"Cabo\nUSB\"") !== false, 'csv protege campo com quebra de linha entre aspas');

$caminhoVazio = sys_get_temp_dir() . '/php-api-teste-vazio-' . getmypid() . '.json';
@unlink($caminhoVazio);
$linhasVazias = linhasCsv((new Loja($caminhoVazio))->exportarCsv());
checar(count($linhasVazias) === 1 && ($linhasVazias[0] ?? '') === $cabecalhoCsv, 'csv de lista vazia tem só o cabeçalho');

@unlink($caminhoVazio);
@unlink($caminhoCsv);

@unlink($caminho);
echo "\n" . ($total - $falhas) . "/{$total} testes passaram.\n";
exit($falhas === 0 ? 0 : 1);
