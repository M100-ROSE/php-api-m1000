<?php
declare(strict_types=1);

// Teste HTTP da exportação CSV — rode com: php tests/test_exportacao_http.php
// Sobe o servidor embutido do PHP em 127.0.0.1 (porta fixa pouco comum),
// exercita GET /itens/exportar.csv e derruba o servidor ao final.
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

/** @return array{0: string, 1: array<int, string>} corpo e linhas de cabeçalho da resposta */
function requisicao(string $url, ?string $metodo = null, ?string $corpo = null): array
{
    global $http_response_header;
    $opcoes = ['http' => ['ignore_errors' => true, 'timeout' => 5]];
    if ($metodo !== null) {
        $opcoes['http']['method'] = $metodo;
        $opcoes['http']['header'] = "Content-Type: application/json\r\n";
    }
    if ($corpo !== null) {
        $opcoes['http']['content'] = $corpo;
    }
    $contexto = stream_context_create($opcoes);
    $resposta = @file_get_contents($url, false, $contexto);
    $cabecalhos = [];
    if (isset($http_response_header) && is_array($http_response_header)) {
        $cabecalhos = $http_response_header;
    }
    if ($cabecalhos === []) {
        $reserva = @get_headers($url, false, $contexto);
        if (is_array($reserva)) {
            foreach ($reserva as $valor) {
                if (is_string($valor)) {
                    $cabecalhos[] = $valor;
                }
            }
        }
    }
    return [$resposta === false ? '' : $resposta, $cabecalhos];
}

$raiz = dirname(__DIR__);
$porta = 18923;
$urlBase = 'http://127.0.0.1:' . $porta;
$caminhoDados = sys_get_temp_dir() . '/php-api-http-teste-' . getmypid() . '.json';
@unlink($caminhoDados);

$itensSeed = [
    ['id' => 1, 'nome' => 'Teclado, mecânico', 'categoria' => 'perifericos', 'precoCentavos' => 34990, 'estoque' => 3, 'criadoEm' => '2026-01-01T00:00:00+00:00'],
    ['id' => 2, 'nome' => 'SSD 1TB', 'categoria' => 'componentes', 'precoCentavos' => 44990, 'estoque' => 2, 'criadoEm' => '2026-01-01T00:00:00+00:00'],
];
file_put_contents($caminhoDados, json_encode($itensSeed));

$ambiente = getenv();
if (!is_array($ambiente)) {
    $ambiente = [];
}
$ambiente['DADOS_CAMINHO'] = $caminhoDados;

$pipes = [];
$processo = proc_open(
    [PHP_BINARY, '-S', '127.0.0.1:' . $porta, $raiz . '/index.php'],
    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
    $pipes,
    $raiz,
    $ambiente
);

$servidorNoAr = false;
if (is_resource($processo)) {
    for ($i = 0; $i < 50; $i++) {
        [$corpoSaude] = requisicao($urlBase . '/saude');
        if (strpos($corpoSaude, '"status"') !== false) {
            $servidorNoAr = true;
            break;
        }
        usleep(200000);
    }
}
checar($servidorNoAr, 'servidor auxiliar sobe para o teste HTTP');

if ($servidorNoAr) {
    [$corpoCsv, $cabecalhosCsv] = requisicao($urlBase . '/itens/exportar.csv');
    $textoCabecalhos = implode("\n", $cabecalhosCsv);
    checar(strpos($cabecalhosCsv[0] ?? '', '200') !== false, 'GET exportar.csv retorna 200');
    checar(stripos($textoCabecalhos, 'text/csv') !== false && stripos($textoCabecalhos, 'charset=UTF-8') !== false, 'GET exportar.csv retorna Content-Type text/csv');
    checar(stripos($textoCabecalhos, 'attachment; filename="itens.csv"') !== false, 'GET exportar.csv retorna Content-Disposition de anexo');
    checar(substr($corpoCsv, 0, 3) === "\xEF\xBB\xBF", 'GET exportar.csv começa com BOM UTF-8');
    checar(strpos($corpoCsv, 'id,nome,categoria,precoCentavos,estoque,criadoEm') !== false, 'GET exportar.csv tem o cabeçalho esperado');
    checar(strpos($corpoCsv, '"Teclado, mecânico"') !== false, 'GET exportar.csv protege campo com vírgula');

    [$corpoFiltro] = requisicao($urlBase . '/itens/exportar.csv?categoria=componentes');
    checar(strpos($corpoFiltro, 'SSD 1TB') !== false && strpos($corpoFiltro, 'Teclado') === false, 'GET exportar.csv respeita o filtro categoria');

    [, $cabecalhosPost] = requisicao($urlBase . '/itens/exportar.csv', 'POST', '{}');
    checar(strpos($cabecalhosPost[0] ?? '', '405') !== false, 'POST em exportar.csv retorna 405');

    [$corpoResumo] = requisicao($urlBase . '/resumo');
    checar(strpos($corpoResumo, '"totalItens"') !== false, 'GET /resumo continua funcionando após a novidade');
}

if (is_resource($processo)) {
    proc_terminate($processo);
    foreach ($pipes as $pipe) {
        if (is_resource($pipe)) {
            fclose($pipe);
        }
    }
    proc_close($processo);
}
@unlink($caminhoDados);

echo "\n" . ($total - $falhas) . "/{$total} testes passaram.\n";
exit($falhas === 0 ? 0 : 1);
