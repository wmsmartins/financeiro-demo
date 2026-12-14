<?php

declare(strict_types=1);

require __DIR__ . '/_raiz.php';
require APP_RAIZ . '/src/bootstrap.php';

// GET não desloga (evita logout disparado por link ou imagem de terceiros).
exigir_metodo(['POST']);
csrf_validar_post();

fazer_logout();
redirecionar('login.php');
