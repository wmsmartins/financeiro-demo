<?php

declare(strict_types=1);

require __DIR__ . '/_raiz.php';
require APP_RAIZ . '/src/bootstrap.php';

exigir_metodo(['GET', 'HEAD']);

// painel.php é entregue na T4.
redirecionar(usuario_logado() ? 'painel.php' : 'login.php');
