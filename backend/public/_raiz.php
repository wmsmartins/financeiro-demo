<?php

/*
 * Pasta da aplicação (a que contém src/, views/, config/ e bin/).
 *
 * É o ÚNICO arquivo que muda na instalação:
 *
 * - Layout A (raiz web apontando para backend/public): não mude nada.
 * - Layout B (raiz web fixa, ex.: public_html/): copie o CONTEÚDO de
 *   backend/public/ para public_html/, deixe o restante de backend/ fora da
 *   raiz web (ex.: /home/<conta>/financeiro) e troque a linha do define por:
 *
 *       define('APP_RAIZ', '/home/<conta>/financeiro');
 *
 * Toda página de public/ começa com:
 *
 *     require __DIR__ . '/_raiz.php';
 *     require APP_RAIZ . '/src/bootstrap.php';
 */

declare(strict_types=1);

// Só pode ser incluído; acesso direto pela web não faz nada.
if (count(get_included_files()) === 1) {
    http_response_code(404);
    exit;
}

define('APP_RAIZ', dirname(__DIR__));
