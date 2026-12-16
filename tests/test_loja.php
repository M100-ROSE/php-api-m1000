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

@unlink($caminho);
echo "\n" . ($total - $falhas) . "/{$total} testes passaram.\n";
exit($falhas === 0 ? 0 : 1);
