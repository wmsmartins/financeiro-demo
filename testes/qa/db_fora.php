<?php

/*
 * financeiro-demo | QA - erro genérico com o BANCO INDISPONÍVEL e log de erros
 * em app.error_log (fora da raiz web).
 * Rodar depois de desligar a MariaDB de QA, com o php -S ainda no ar.
 */

declare(strict_types=1);

require __DIR__ . '/lib.php';

$BASE = getenv('QA_BASE_URL') ?: 'http://127.0.0.1:8199';
$TMP = getenv('QA_TMP') ?: sys_get_temp_dir();
$LOG = getenv('QA_PHP_ERROR_LOG') ?: '';

secao('P. Banco indisponível e log de erros');
$sid = trim((string) @file_get_contents($TMP . DIRECTORY_SEPARATOR . 'qa_cookie_logado.txt'));
$c = new Cliente($BASE);
$c->cookies['financeiro_sid'] = $sid;
$r = $c->get('_qa_protegida.php');
verificar('P01', 'página interna com banco fora -> 500 genérico, sem SQLSTATE/caminho/host/porta',
    $r->status === 500 && str_contains($r->body, 'Não foi possível concluir a operação') && !tem_vazamento($r->body) && !str_contains($r->body, '3398'),
    "status {$r->status}");
$anon = new Cliente($BASE);
$r = $anon->get('login.php');
verificar('P02', 'GET login.php continua abrindo sem banco (não consulta o banco)', $r->status === 200);
$t = (string) extrair_csrf($r->body);
$r = $anon->post('login.php', ['csrf' => $t, 'email' => 'demo@example.com', 'senha' => 'demo123456']);
verificar('P03', 'login com banco fora -> 500 genérico, sem vazamento', $r->status === 500 && !tem_vazamento($r->body), "status {$r->status}");
verificar('P04', 'cabeçalhos de segurança presentes também na página de erro',
    str_contains((string) $r->header('content-security-policy'), "default-src 'self'") && $r->header('cache-control') === 'no-store');

if ($LOG !== '' && is_file($LOG)) {
    $log = (string) file_get_contents($LOG);
    verificar('P05', 'app.error_log (fora da raiz web) registrou a falha técnica', str_contains($log, '[financeiro-demo] PDOException'));
    verificar('P06', 'log sem senhas usadas nos testes', !preg_match('/demo123456|senhaerrada|Doce#Caixa|Nova#Senha/', $log));
    verificar('P07', 'log sem tokens CSRF/ids de sessão', !preg_match('/[0-9a-f]{64}/', $log) && ($sid === '' || !str_contains($log, $sid)));
    verificar('P08', 'log sem host/usuário do banco na mensagem do PDO', !str_contains($log, 'mysql:host') && !preg_match("/user '?root'?/i", $log));
} else {
    verificar('P05', 'app.error_log existe', false, "arquivo ausente: {$LOG}");
}
resumo_e_sair();
