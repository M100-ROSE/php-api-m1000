# 🐘 PHP API M-1000 — front controller + Docker

API de estoque em **PHP puro (sem dependências do Composer)**, servida pelo servidor embutido do PHP, com persistência em JSON e testes da camada de negócio.

## Recursos

- CRUD de itens (`nome`, `categoria`, `precoCentavos`, `estoque`) com validação e erros em JSON (`{"erro": ...}`).
- `GET /itens?categoria=&busca=`, `GET /itens/{id}`, `POST`, `PUT`, `DELETE`.
- Exportação CSV dos itens em `GET /itens/exportar.csv` (ver "Novidades" abaixo).
- `GET /resumo`: total de itens, valor em estoque e agrupamento por categoria.
- `GET /saude` para verificação rápida.
- Front controller único (`index.php`) roteando por método e caminho.

## Novidades

### Exportação CSV: `GET /itens/exportar.csv`

Exporta os itens (mesmos filtros do `GET /itens`) em um arquivo CSV para abrir em planilhas:

```bash
curl -OJ "http://localhost:8080/itens/exportar.csv"
curl -OJ "http://localhost:8080/itens/exportar.csv?categoria=perifericos&busca=mouse"
curl -i "http://localhost:8080/itens/exportar.csv" | head -5   # mostra status e headers
```

O `curl -OJ` salva o arquivo usando o nome enviado em `Content-Disposition` (`itens.csv`).

**Resposta**

- Status `200`, `Content-Type: text/csv; charset=UTF-8` e `Content-Disposition: attachment; filename="itens.csv"`.
- Método diferente de `GET` retorna `405` em JSON (`{"erro": "Método não permitido."}`), como nas demais rotas.
- Filtros opcionais idênticos ao `GET /itens`: `categoria` (exata) e `busca` (trecho do `nome`, sem diferenciar caixa). Sem filtros, exporta tudo.
- Ordenação determinística: `id` crescente (a mesma de `Loja::listar()`).
- Lista vazia (ou filtro sem resultado): o arquivo contém somente o BOM UTF-8 e a linha de cabeçalho.

**Formato das colunas** (delimitador `,`, cabeçalho estável, sempre nesta ordem):

| Coluna | Tipo/formato |
| --- | --- |
| `id` | inteiro |
| `nome` | texto |
| `categoria` | texto |
| `precoCentavos` | inteiro em **centavos** (formato interno da API; ex.: `34990` = R$ 349,90) |
| `estoque` | inteiro |
| `criadoEm` | data/hora ISO 8601 em UTC (ex.: `2026-01-01T00:00:00+00:00`) |

**Regras de escape e encoding**

- Campos contendo vírgula, aspas ou quebra de linha são envolvidos em aspas duplas pelo `fputcsv` do PHP; aspas internas são escapadas. Um campo por vez, nunca quebra a coluna.
- O arquivo começa com BOM UTF-8 (`EF BB BF`) para o Excel pt-BR abrir os acentos corretamente; quem for ler programaticamente deve remover esse prefixo da primeira coluna.
- Os endpoints existentes (`/itens`, `/resumo`, `/saude`) não mudaram; a exportação é apenas aditiva.

## Rodar com Docker

```bash
docker build -t php-api-m1000 .      # os testes PHP rodam durante o build
docker run --rm -p 8080:8080 -v php-dados:/dados php-api-m1000
# ou:
docker compose up --build
```

## Rodar sem Docker (com PHP 8 instalado)

```bash
php tests/test_loja.php
php tests/test_exportacao_http.php   # sobe um servidor temporário em 127.0.0.1:18923
php -S localhost:8080 index.php
curl localhost:8080/saude
```

## Estrutura

- `index.php` — front controller e rotas HTTP
- `src/Loja.php` — regras de negócio + persistência JSON (`RegraException` com status HTTP)
- `tests/test_loja.php` — testes CLI da loja (CRUD, resumo, validações, persistência, exportação CSV)
- `tests/test_exportacao_http.php` — integração HTTP da exportação CSV (status, headers, filtro, 405; sobe servidor temporário)
- `Dockerfile` — imagem oficial `php:8.3-cli-alpine`, testes no build
