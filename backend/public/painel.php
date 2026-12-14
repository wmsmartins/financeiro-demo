<?php

declare(strict_types=1);

require __DIR__ . '/_raiz.php';
require APP_RAIZ . '/src/bootstrap.php';

exigir_metodo(['GET', 'HEAD']);
exigir_login();

render('painel', [
    'titulo'     => 'Painel',
    'menu_ativo' => 'painel',
    'scripts'    => ['grafico.js'],
    'p'          => painel_dados(),
]);
