# PHP puro (sem Composer): testes rodam na construção da imagem.
FROM php:8.3-cli-alpine
WORKDIR /srv
COPY . .
RUN php -l index.php && php -l src/Loja.php && php tests/test_loja.php && php tests/test_exportacao_http.php
ENV DADOS_CAMINHO=/dados/itens.json
EXPOSE 8080
CMD ["php", "-S", "0.0.0.0:8080", "index.php"]
