<?php

declare(strict_types=1);

require __DIR__ . '/_raiz.php';
require APP_RAIZ . '/src/bootstrap.php';

exigir_metodo(['GET', 'HEAD']);
exigir_login();

render('ajuda', [
    'titulo'     => 'Ajuda',
    'menu_ativo' => 'ajuda',
    'atencaoPct' => (int) config('metas.atencao_pct'),
]);
