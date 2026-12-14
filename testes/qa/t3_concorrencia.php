<?php

/*
 * financeiro-demo | QA T3 - limite de tentativas sob rajada simultânea.
 * 15 processos tentam a senha errada no mesmo instante (mesmo IP e e-mail):
 * no máximo login.max_tentativas (5) podem chegar à verificação da senha.
 *
 * Roda: php testes/qa/t3_concorrencia.php
 */

declare(strict_types=1);

require __DIR__. '/lib.php';

$APP = getenv('QA_APP') ?: '';
$PHP = getenv('PHP_BIN_QA') ?: PHP_BINARY;

secao('Q. Rajada simultânea de login');
limpar_tentativas();
$inicio = microtime(true) + 3.0;
$procs = [];
for ($i = 0; $i < 15; $i++) {
    $p = proc_open([$PHP, __DIR__. '/login_worker.php', $APP, (string) $inicio, 'demo@example.com', 'senhaerrada'. $i],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    fclose($pipes[0]);
    $procs[] = [$p, $pipes];
}
$res = [];
foreach ($procs as [$p, $pipes]) {
    $res[] = trim((string) stream_get_contents($pipes[1]));
    stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($p);
}
$cont = array_count_values($res);
$inval = $cont['invalido'] ?? 0;
$bloq = $cont['bloqueado'] ?? 0;
echo '  resultados: ', json_encode($cont), PHP_EOL;
verificar('Q01', 'nenhum erro nos 15 processos', !isset($cont['erro']) && count($res) === 15);
verificar('Q02', 'no máximo 5 chegaram a verificar a senha (invalido <= 5)', $inval <= 5 && $inval + $bloq === 15, "invalido={$inval} bloqueado={$bloq}");
verificar('Q03', 'falhas gravadas = verificadas (bloqueadas não contam)',
    (int) db_valor("SELECT COUNT(*) FROM tentativas_login WHERE ip = '127.0.0.9'") === $inval);
limpar_tentativas();
resumo_e_sair();
