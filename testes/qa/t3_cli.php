<?php

/*
 * financeiro-demo | QA T3 - scripts de linha de comando (criar-admin e
 * redefinir-senha), contra a cópia do backend em QA_APP e a MariaDB de QA.
 *
 * A senha vai pela entrada padrão redirecionada (pipe), nunca por argumento.
 * O modo interativo sem eco (terminal real) não é automatizável aqui: fica
 * como verificação manual (ver run_t3.sh / relatório).
 *
 * Rodar DEPOIS de t3_http.php: este script apaga e recria o usuário demo.
 * Roda: php testes/qa/t3_cli.php   (código de saída 0 = tudo passou)
 */

declare(strict_types=1);

require __DIR__. '/lib.php';

$APP = getenv('QA_APP') ?: '';
$BASE = getenv('QA_BASE_URL') ?: 'http://127.0.0.1:8199';
$PHP = getenv('PHP_BIN_QA') ?: PHP_BINARY;
$LOG = getenv('QA_PHP_ERROR_LOG') ?: '';
if ($APP === '' || !is_file($APP. '/bin/criar-admin.php')) {
    fwrite(STDERR, "QA_APP inválido\n");
    exit(2);
}

/**
 * @param list<string> $args
 * @return array{codigo: int, saida: string, erro: string}
 */
function cli(string $script, array $args, ?string $entrada): array
{
    global $APP, $PHP;
    $cmd = array_merge([$PHP, $APP. '/bin/'. $script], $args);
    $p = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if ($entrada !== null) {
        fwrite($pipes[0], $entrada);
    }
    fclose($pipes[0]);
    $saida = (string) stream_get_contents($pipes[1]);
    $erro = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return ['codigo' => proc_close($p), 'saida' => $saida, 'erro' => $erro];
}

function hash_de(string $email): string
{
    return (string) db_valor('SELECT senha_hash FROM usuarios WHERE email = ?', [$email]);
}

function marca_de(string $email): ?string
{
    $v = db_valor('SELECT senha_alterada_em FROM usuarios WHERE email = ?', [$email]);
    return $v === null || $v === false ? null: (string) $v;
}

$demo = pdo_qa()->query("SELECT * FROM usuarios WHERE email = 'demo@example.com'")->fetch();

// =============================================================================
secao('M. criar-admin.php');
// =============================================================================
$r = cli('criar-admin.php', [], null);
verificar('M01', 'sem argumentos -> código 2 e mensagem de uso', $r['codigo'] === 2 && str_contains($r['erro'], 'Uso:'));
$r = cli('criar-admin.php', ['--nome=Admin', '--email=admin@empresa.test', '--senha=Segura#2026x'], "Segura#2026x\n");
verificar('M02', '--senha como argumento é recusada (opção desconhecida) -> 2', $r['codigo'] === 2);
$r = cli('criar-admin.php', ['--nome=Admin', '--email=admin@empresa.test', 'Segura#2026x'], "Segura#2026x\n");
verificar('M03', 'argumento solto (senha posicional) recusado -> 2', $r['codigo'] === 2);
$r = cli('criar-admin.php', ['--nome=Admin', '--email=admin@empresa.test'], "Segura#2026x\n");
verificar('M04', 'com o usuário demo existente -> código 3 (já existe administrador), nada gravado',
    $r['codigo'] === 3 && str_contains($r['erro'], 'Já existe') && contagem('usuarios') === 1);

db_exec('DELETE FROM usuarios');
verificar('M05', 'preparação: tabela usuarios vazia', contagem('usuarios') === 0);

$casos = [
    'M06' => [['--nome=Admin', '--email=nao-e-email'], "Segura#2026x\n", 'e-mail inválido'],
    'M07' => [['--nome=', '--email=admin@empresa.test'], "Segura#2026x\n", 'nome vazio'],
    'M08' => [['--nome='. str_repeat('n', 101), '--email=admin@empresa.test'], "Segura#2026x\n", 'nome com 101 caracteres'],
    'M09' => [['--nome=Admin', '--email=demo@example.com'], "Segura#2026x\n", 'e-mail do usuário demo'],
    'M10' => [['--nome=Admin', '--email=admin@empresa.test'], "curta123\n", 'senha com menos de 10 caracteres'],
    'M11' => [['--nome=Admin', '--email=admin@empresa.test'], "admin@empresa.test\n", 'senha igual ao e-mail'],
    'M12' => [['--nome=Admin', '--email=admin@empresa.test'], "demo123456\n", 'senha pública do demo'],
    'M13' => [['--nome=Admin', '--email=admin@empresa.test'], str_repeat('a', 72). "b\n", 'senha com 73 bytes'],
    'M14' => [['--nome=Admin', '--email=admin@empresa.test'], '', 'sem senha na entrada'],
];
foreach ($casos as $id => [$args, $entrada, $desc]) {
    $r = cli('criar-admin.php', $args, $entrada);
    verificar($id, "recusa {$desc} -> código 2, nada gravado", $r['codigo'] === 2 && contagem('usuarios') === 0, trim($r['erro']));
}

$senha1 = 'Doce#Caixa 2026';
$r = cli('criar-admin.php', ['--nome=Maria Gestora', '--email=Admin@Empresa.TEST'], $senha1. "\n");
verificar('M20', 'criação válida -> código 0', $r['codigo'] === 0, trim($r['erro']. $r['saida']));
verificar('M21', 'saída informa o banco de destino e não mostra a senha',
    str_contains($r['saida'], 'Banco de destino: financeiro_demo') && !str_contains($r['saida']. $r['erro'], $senha1));
verificar('M22', 'e-mail gravado normalizado (minúsculas), nome preservado',
    (int) db_valor("SELECT COUNT(*) FROM usuarios WHERE email = 'admin@empresa.test' AND nome = 'Maria Gestora'") === 1);
verificar('M23', 'hash Argon2id com os parâmetros definidos', str_starts_with(hash_de('admin@empresa.test'), '$argon2id$v=19$m=19456,t=2,p=1$'));
verificar('M24', 'senha_alterada_em começa NULL', marca_de('admin@empresa.test') === null);
$r = (new Cliente($BASE))->login('admin@empresa.test', $senha1);
verificar('M25', 'administrador criado consegue entrar pela web (senha com espaço preservada)', $r->status === 302 && $r->header('location') === 'painel.php');
$r = cli('criar-admin.php', ['--nome=Outro', '--email=outro@empresa.test'], "Outra#Senha2026\n");
verificar('M26', 'segundo administrador recusado -> código 3', $r['codigo'] === 3 && contagem('usuarios') === 1);

// Acentos no nome pelo argumento (UTF-8).
db_exec('DELETE FROM usuarios');
$r = cli('criar-admin.php', ['--nome=José Ação', '--email=jose@empresa.test'], "Senha#Forte2026\n");
$nomeGravado = (string) db_valor("SELECT nome FROM usuarios WHERE email = 'jose@empresa.test'");
verificar('M27', 'nome com acentos gravado corretamente', $r['codigo'] === 0 && $nomeGravado === 'José Ação',
    'código '. $r['codigo']. ' nome '. bin2hex($nomeGravado). ' '. trim($r['erro']));

// Concorrência: duas execuções simultâneas com a tabela vazia.
db_exec('DELETE FROM usuarios');
$procs = [];
foreach (['a1@empresa.test', 'a2@empresa.test', 'a3@empresa.test', 'a4@empresa.test'] as $email) {
    $p = proc_open([$PHP, $APP. '/bin/criar-admin.php', '--nome=Concorrente', '--email='. $email],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $procs[] = [$p, $pipes];
}
foreach ($procs as [$p, $pipes]) {
    fwrite($pipes[0], "Senha#Forte2026\n");
    fclose($pipes[0]);
}
$codigos = [];
foreach ($procs as [$p, $pipes]) {
    stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $codigos[] = proc_close($p);
}
sort($codigos);
verificar('M28', '4 execuções simultâneas com tabela vazia -> exatamente 1 administrador',
    contagem('usuarios') === 1 && $codigos === [0, 3, 3, 3], 'códigos '. implode(',', $codigos). ' usuários '. contagem('usuarios'));

// =============================================================================
secao('N. redefinir-senha.php');
// =============================================================================
db_exec('DELETE FROM usuarios');
$st = pdo_qa()->prepare('INSERT INTO usuarios (id, nome, email, senha_hash, criado_em, senha_alterada_em) VALUES (?, ?, ?, ?, ?, ?)');
$st->execute([$demo['id'], $demo['nome'], $demo['email'], $demo['senha_hash'], $demo['criado_em'], $demo['senha_alterada_em']]);
verificar('N00', 'usuário demo restaurado', contagem('usuarios') === 1);

$r = cli('redefinir-senha.php', [], null);
verificar('N01', 'sem --email -> código 2', $r['codigo'] === 2);
$r = cli('redefinir-senha.php', ['--email=naoexiste@empresa.test'], "Nova#Senha2026\n");
verificar('N02', 'e-mail inexistente -> código 3', $r['codigo'] === 3);
$hashAntes = hash_de('demo@example.com');
$r = cli('redefinir-senha.php', ['--email=demo@example.com'], "curta\n");
verificar('N03', 'senha fraca -> código 2, hash inalterado', $r['codigo'] === 2 && hash_de('demo@example.com') === $hashAntes);
$r = cli('redefinir-senha.php', ['--email=demo@example.com', '--senha=Nova#Senha2026'], null);
verificar('N04', 'senha por argumento recusada -> código 2', $r['codigo'] === 2);

limpar_tentativas();
$web = new Cliente($BASE);
$web->login();
$sessaoAberta = new Cliente($BASE);
$sessaoAberta->cookies = $web->cookies;
verificar('N05', 'sessão web aberta antes da redefinição', $sessaoAberta->get('_qa_protegida.php')->status === 200);
db_exec("INSERT INTO tentativas_login (email, ip) VALUES ('demo@example.com','10.7.7.1'),('demo@example.com','10.7.7.2'),('demo@example.com','10.7.7.3'),('demo@example.com','10.7.7.4'),('demo@example.com','10.7.7.5'),('outro@example.com','10.7.7.6')");

$novaSenha = 'Nova#Senha 2026';
$r = cli('redefinir-senha.php', ['--email=DEMO@example.com'], $novaSenha. "\n");
verificar('N06', 'redefinição válida -> código 0, sem a senha na saída',
    $r['codigo'] === 0 && !str_contains($r['saida']. $r['erro'], $novaSenha), trim($r['erro']));
verificar('N07', 'hash trocado para Argon2id', hash_de('demo@example.com') !== $hashAntes && str_starts_with(hash_de('demo@example.com'), '$argon2id$'));
$marca1 = marca_de('demo@example.com');
verificar('N08', 'senha_alterada_em preenchida', $marca1 !== null);
verificar('N09', 'tentativas do e-mail apagadas (login desbloqueado); outras preservadas',
    (int) db_valor("SELECT COUNT(*) FROM tentativas_login WHERE email = 'demo@example.com'") === 0
    && (int) db_valor("SELECT COUNT(*) FROM tentativas_login WHERE email = 'outro@example.com'") === 1);
$r = $sessaoAberta->get('_qa_protegida.php');
verificar('N10', 'sessão aberta antes foi encerrada', $r->status === 302 && $r->header('location') === 'login.php');
limpar_tentativas();
verificar('N11', 'senha antiga não entra mais', (new Cliente($BASE))->login('demo@example.com', 'demo123456')->status === 422);
$c = new Cliente($BASE);
verificar('N12', 'senha nova entra', $c->login('demo@example.com', $novaSenha)->status === 302);
verificar('N13', 'sessão nova válida nas requisições seguintes', $c->get('_qa_protegida.php')->status === 200);

$r = cli('redefinir-senha.php', ['--email=demo@example.com'], "Terceira#Senha2026\n");
$marca2 = marca_de('demo@example.com');
verificar('N14', 'segunda redefinição no mesmo segundo gera marca diferente (revoga a sessão aberta entre elas)',
    $r['codigo'] === 0 && $marca2 !== null && $marca2 !== $marca1, "{$marca1} -> {$marca2}");
verificar('N15', 'a sessão aberta entre as duas redefinições foi encerrada', $c->get('_qa_protegida.php')->status === 302);

// Restaura o demo com a senha pública (para as próximas suítes).
$r = cli('redefinir-senha.php', ['--email=demo@example.com'], "Restaura#Demo2026\n");
db_exec("UPDATE usuarios SET senha_hash = ? WHERE email = 'demo@example.com'", [$demo['senha_hash']]);
limpar_tentativas();
$final = new Cliente($BASE);
verificar('N16', 'usuário demo restaurado com a senha pública', $final->login()->status === 302 && $final->get('_qa_protegida.php')->status === 200);
// Sessão válida usada por db_fora.php (com o banco desligado).
file_put_contents((getenv('QA_TMP') ?: sys_get_temp_dir()). DIRECTORY_SEPARATOR. 'qa_cookie_logado.txt', (string) $final->sid());

// =============================================================================
secao('O. Configuração inválida e execução fora do CLI');
// =============================================================================
$cfgArq = $APP. '/config/config.php';
$cfgOriginal = (string) file_get_contents($cfgArq);
file_put_contents($cfgArq, str_replace("'America/Sao_Paulo'", "'Marte/Olympus'", $cfgOriginal));
$r = cli('redefinir-senha.php', ['--email=demo@example.com'], "Qualquer#Senha2026\n");
verificar('O01', 'config inválida -> código 1 com "Erro de configuração: ... app.fuso", sem valores da config',
    $r['codigo'] === 1 && str_contains($r['erro'], 'Erro de configuração') && str_contains($r['erro'], 'app.fuso')
    && !str_contains($r['erro'], 'Marte'), trim($r['erro']));
file_put_contents($cfgArq, $cfgOriginal);
verificar('O02', 'config restaurada', (string) file_get_contents($cfgArq) === $cfgOriginal);
$fontes = (string) file_get_contents($APP. '/bin/criar-admin.php'). file_get_contents($APP. '/bin/redefinir-senha.php');
$boot = (string) file_get_contents($APP. '/src/bootstrap_cli.php');
verificar('O03', 'bin/ usa bootstrap_cli.php, que recusa SAPI diferente de cli (inspeção)',
    substr_count($fontes, "require __DIR__. '/../src/bootstrap_cli.php';") === 2 && str_contains($boot, "if (PHP_SAPI !== 'cli')"));
verificar('O04', 'scripts nunca leem senha de $argv (inspeção: só cli_ler_senha_nova)',
    substr_count($fontes, 'cli_ler_senha_nova()') === 2 && !preg_match("/cli_opcoes\\([^;]*'senha/", $fontes));

if ($LOG !== '' && is_file($LOG)) {
    $log = (string) file_get_contents($LOG);
    verificar('O05', 'log de erros sem as senhas usadas nos testes',
        !preg_match('/Doce#Caixa|Nova#Senha|Terceira#Senha|Segura#2026|demo123456|Senha#Forte/', $log));
}

resumo_e_sair();
