# PHP puro (sem Composer): testes rodam na construção da imagem.
FROM php:8.3-cli-alpine
WORKDIR /srv
COPY . .
RUN php tests/test_loja.php
ENV DADOS_CAMINHO=/dados/itens.json
EXPOSE 8080
CMD ["php", "-S", "0.0.0.0:8080", "index.php"]
