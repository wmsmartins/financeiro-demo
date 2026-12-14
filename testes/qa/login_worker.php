<?php

/*
 * financeiro-demo | QA - worker de rajada de login (QA do projeto).
 * Usa o código REAL da aplicação (bootstrap + tentar_login) da cópia do
 * backend indicada, contra a instância de QA configurada no config.php dela.
 *
 * Uso: php login_worker.php <raiz_backend> <inicio_unix_float> <email> <senha>
 * Saída: o resultado (ok | invalido | bloqueado | erro) numa linha.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

[, $raiz, $inicio, $email, $senha] = $argv + [null, '', '0', 'demo@example.com', 'x'];

$_SERVER['REMOTE_ADDR'] = '127.0.0.9';
define('APP_RAIZ', rtrim((string) $raiz, '/' . chr(92)));
require APP_RAIZ . '/src/bootstrap.php';
while (ob_get_level() > 0) {
    ob_end_clean();
}

// Conecta antes do instante combinado, para a rajada ser de fato simultânea.
db();

while (microtime(true) < (float) $inicio) {
    usleep(500);
}

try {
    $r = tentar_login((string) $email, (string) $senha);
    fwrite(STDOUT, $r['resultado'] . PHP_EOL);
} catch (Throwable $e) {
    fwrite(STDOUT, 'erro' . PHP_EOL);
    fwrite(STDERR, get_class($e) . PHP_EOL);
}
