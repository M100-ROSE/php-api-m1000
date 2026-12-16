# 🐘 PHP API M-1000 — front controller + Docker

API de estoque em **PHP puro (sem dependências do Composer)**, servida pelo servidor embutido do PHP, com persistência em JSON e testes da camada de negócio.

## Recursos

- CRUD de itens (`nome`, `categoria`, `precoCentavos`, `estoque`) com validação e erros em JSON (`{"erro": ...}`).
- `GET /itens?categoria=&busca=`, `GET /itens/{id}`, `POST`, `PUT`, `DELETE`.
- `GET /resumo`: total de itens, valor em estoque e agrupamento por categoria.
- `GET /saude` para verificação rápida.
- Front controller único (`index.php`) roteando por método e caminho.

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
php -S localhost:8080 index.php
curl localhost:8080/saude
```

## Estrutura

- `index.php` — front controller e rotas HTTP
- `src/Loja.php` — regras de negócio + persistência JSON (`RegraException` com status HTTP)
- `tests/test_loja.php` — testes CLI da loja (CRUD, resumo, validações, persistência)
- `Dockerfile` — imagem oficial `php:8.3-cli-alpine`, testes no build
