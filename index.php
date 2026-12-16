<?php
declare(strict_types=1);

// Front controller — rode com: php -S 0.0.0.0:8080 index.php
require_once __DIR__ . '/src/Loja.php';

function responder_json(int $status, mixed $dados): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
}

function responder_csv(string $csv, string $nomeArquivo = 'itens.csv'): void
{
    http_response_code(200);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $nomeArquivo . '"');
    echo $csv;
}

function ler_corpo_json(): array
{
    $bruto = file_get_contents('php://input');
    if ($bruto === false || trim($bruto) === '') {
        return [];
    }
    $dados = json_decode($bruto, true);
    if (!is_array($dados)) {
        throw new RegraException('JSON inválido no corpo da requisição.');
    }
    return $dados;
}

$caminhoDados = getenv('DADOS_CAMINHO') ?: __DIR__ . '/dados.json';
$loja = new Loja($caminhoDados);

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$caminho = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

try {
    if ($caminho === '/saude' && $metodo === 'GET') {
        responder_json(200, ['status' => 'ok', 'servico' => 'php-api-m1000', 'linguagem' => 'PHP']);
    } elseif ($caminho === '/resumo' && $metodo === 'GET') {
        responder_json(200, $loja->resumir());
    } elseif ($caminho === '/itens' && $metodo === 'GET') {
        $itens = $loja->listar(
            (string)($_GET['categoria'] ?? ''),
            (string)($_GET['busca'] ?? '')
        );
        responder_json(200, ['itens' => $itens, 'total' => count($itens)]);
    } elseif ($caminho === '/itens/exportar.csv' && $metodo === 'GET') {
        $csv = $loja->exportarCsv(
            (string)($_GET['categoria'] ?? ''),
            (string)($_GET['busca'] ?? '')
        );
        responder_csv($csv);
    } elseif ($caminho === '/itens/exportar.csv') {
        responder_json(405, ['erro' => 'Método não permitido.']);
    } elseif ($caminho === '/itens' && $metodo === 'POST') {
        $item = $loja->criar(ler_corpo_json());
        responder_json(201, $item);
    } elseif (preg_match('#^/itens/(\d+)$#', $caminho, $matches) === 1) {
        $id = (int)$matches[1];
        if ($metodo === 'GET') {
            $item = $loja->buscar($id);
            if ($item === null) {
                responder_json(404, ['erro' => 'Item não encontrado.']);
            } else {
                responder_json(200, $item);
            }
        } elseif ($metodo === 'PUT') {
            responder_json(200, $loja->atualizar($id, ler_corpo_json()));
        } elseif ($metodo === 'DELETE') {
            if ($loja->remover($id)) {
                http_response_code(204);
            } else {
                responder_json(404, ['erro' => 'Item não encontrado.']);
            }
        } else {
            responder_json(405, ['erro' => 'Método não permitido.']);
        }
    } else {
        responder_json(404, ['erro' => 'Rota não encontrada.']);
    }
} catch (RegraException $e) {
    responder_json($e->status, ['erro' => $e->getMessage()]);
}
