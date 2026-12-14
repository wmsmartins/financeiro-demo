<?php

/*
 * financeiro-demo | QA T3 - núcleo, login, sessão, CSRF, cabeçalhos, HTTPS e
 * layout B, por HTTP + conferência no banco e nos arquivos de sessão.
 *
 * Pré-condições (o run_t3.sh prepara tudo):
 *   - MariaDB de QA com migration + seed demo recém-importados;
 *   - cópia do backend em QA_APP (config de QA, sessao.pasta = QA_SESSION_DIR,
 *     app.error_log = QA_PHP_ERROR_LOG) servida em QA_BASE_URL;
 *   - página de sonda _qa_protegida.php (só na cópia) que chama exigir_login();
 *   - layout B em QA_BASE_URL_B; HTTPS exigido sem proxy confiável em
 *     QA_BASE_URL_HTTPS1 e com 127.0.0.1 como proxy confiável em QA_BASE_URL_HTTPS2.
 *
 * Roda: php testes/qa/t3_http.php   (código de saída 0 = tudo passou)
 */

declare(strict_types=1);

require __DIR__. '/lib.php';

$BASE = getenv('QA_BASE_URL') ?: 'http://127.0.0.1:8199';
$BASE_B = getenv('QA_BASE_URL_B') ?: '';
$BASE_H1 = getenv('QA_BASE_URL_HTTPS1') ?: '';
$BASE_H2 = getenv('QA_BASE_URL_HTTPS2') ?: '';
$SESS = getenv('QA_SESSION_DIR') ?: '';
$TMP = getenv('QA_TMP') ?: sys_get_temp_dir();
$APP = getenv('QA_APP') ?: '';
$SONDA = '_qa_protegida.php';

const SENHA_DEMO = 'demo123456';
const CSP_ESPERADA = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; "
. "object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'";

function novo(string $base = ''): Cliente
{
    global $BASE;
    return new Cliente($base !== '' ? $base: $BASE);
}

function logado(string $email = 'demo@example.com', string $senha = SENHA_DEMO): Cliente
{
    limpar_tentativas();
    $c = novo();
    $r = $c->login($email, $senha);
    if ($r->status !== 302 || $r->header('location') !== 'painel.php') {
        throw new RuntimeException('Login falhou (status '. $r->status. ').');
    }
    return $c;
}

function arquivo_sessao(string $sid): string
{
    global $SESS;
    return $SESS. DIRECTORY_SEPARATOR. 'sess_'. $sid;
}

/** Altera um inteiro gravado na sessão (formato do handler "php"). */
function mexer_sessao(string $sid, string $chave, int $valor): bool
{
    $arq = arquivo_sessao($sid);
    $dados = (string) @file_get_contents($arq);
    $novo = preg_replace('/(^|;|})'. preg_quote($chave, '/'). '\|i:-?\d+;/', '${1}'. $chave. '|i:'. $valor. ';', $dados, 1, $n);
    if ($n !== 1) {
        return false;
    }
    return file_put_contents($arq, $novo) !== false;
}

function senha_hash_demo(): string
{
    return (string) db_valor("SELECT senha_hash FROM usuarios WHERE email = 'demo@example.com'");
}

// =============================================================================
secao('A. Banco e estado inicial');
// =============================================================================
verificar('A01', 'seed demo: 1 usuário (demo@example.com, bcrypt)', contagem('usuarios') === 1 && str_starts_with(senha_hash_demo(), '$2y$10$'));
verificar('A02', 'senha_alterada_em do demo é NULL', db_valor("SELECT senha_alterada_em IS NULL FROM usuarios WHERE id = 1") == 1);
verificar('A03', 'tentativas_login vazia', contagem('tentativas_login') === 0);

// =============================================================================
secao('B. Superfície: só public/ é servido; arquivos internos inacessíveis');
// =============================================================================
$c = novo();
$caminhos = [
    '../config/config.php', '..%2Fconfig%2Fconfig.php', '%2e%2e/config/config.php', 'config/config.php',
    '../src/bootstrap.php', 'src/db.php', '../views/layout.php', '../bin/criar-admin.php', 'bin/criar-admin.php',
    '../../db/migrations/0001_criar_schema.sql', '../config/config.example.php', 'assets/../../config/config.php',
];
foreach ($caminhos as $i => $caminho) {
    $r = $c->get($caminho);
    $semConteudo = !str_contains($r->body, "'db'") && !str_contains($r->body, 'declare(strict_types')
        && !str_contains($r->body, 'Index of') && !str_contains($r->body, '$2y$') && !str_contains($r->body, 'CREATE TABLE');
    verificar(sprintf('B%02d', $i + 1), "GET /{$caminho} não expõe conteúdo (status {$r->status})",
        in_array($r->status, [404, 403], true) && $semConteudo);
}
$r = $c->get('_raiz.php');
verificar('B20', '_raiz.php acessado direto -> 404 sem conteúdo', $r->status === 404 && trim($r->body) === '');

// =============================================================================
secao('C. Cabeçalhos de segurança e HTML');
// =============================================================================
$r = $c->get('login.php');
verificar('C01', 'CSP exatamente a esperada (sem unsafe-inline/eval)', $r->header('content-security-policy') === CSP_ESPERADA,
    (string) $r->header('content-security-policy'));
verificar('C02', 'nosniff, Referrer-Policy same-origin, X-Frame-Options DENY',
    $r->header('x-content-type-options') === 'nosniff' && $r->header('referrer-policy') === 'same-origin' && $r->header('x-frame-options') === 'DENY');
verificar('C03', 'Permissions-Policy camera/microphone/geolocation', $r->header('permissions-policy') === 'camera=(), microphone=(), geolocation=()');
verificar('C04', 'Cache-Control no-store', $r->header('cache-control') === 'no-store');
verificar('C05', 'sem X-Powered-By', $r->header('x-powered-by') === null);
verificar('C06', 'sem HSTS em http local (https.exigir=false)', $r->header('strict-transport-security') === null);
verificar('C07', 'Content-Type text/html; charset=utf-8 e lang pt-BR',
    stripos((string) $r->header('content-type'), 'charset=utf-8') !== false && str_contains($r->body, '<html lang="pt-BR">'));
verificar('C08', 'nenhum recurso externo, script/estilo inline ou atributo on*/style no HTML',
    !preg_match('#(src|href)="(https?:)?//#i', $r->body) && !preg_match('#<script(?![^>]*\bsrc=)[^>]*>#i', $r->body)
    && !preg_match('#<style#i', $r->body) && !preg_match('#\s(on[a-z]+|style)=#i', $r->body));
verificar('C09', 'labels associados aos campos de login',
    str_contains($r->body, '<label for="email">') && str_contains($r->body, 'id="email"') && str_contains($r->body, '<label for="senha">'));
$r = $c->req('PUT', 'login.php', '');
verificar('C10', 'método não suportado em login.php -> 405 com Allow', $r->status === 405 && $r->header('allow') === 'GET, POST');
$r = $c->get('logout.php');
verificar('C11', 'GET logout.php -> 405 (logout só por POST)', $r->status === 405);
$r = $c->get('pagina-que-nao-existe.php');
verificar('C12', 'página inexistente -> 404', $r->status === 404);

// =============================================================================
secao('D. Acesso sem sessão');
// =============================================================================
$anon = novo();
$r = $anon->get('index.php');
verificar('D01', 'index.php sem sessão -> 302 login.php', $r->status === 302 && $r->header('location') === 'login.php');
$r = $anon->get('');
verificar('D02', '/ (DirectoryIndex) sem sessão -> 302 login.php', $r->status === 302 && $r->header('location') === 'login.php');
$r = $anon->get($SONDA);
verificar('D03', 'página interna (sonda exigir_login) sem sessão -> 302 login.php, sem conteúdo',
    $r->status === 302 && $r->header('location') === 'login.php' && !str_contains($r->body, 'PROTEGIDA-OK'));
$r = $anon->post('logout.php', ['csrf' => str_repeat('a', 64)]);
verificar('D04', 'POST logout.php sem sessão e token falso -> 403', $r->status === 403);
$forj = novo();
$forj->cookies['financeiro_sid'] = 'atacanteescolheu0123456789abcdef';
$forj->get('login.php');
verificar('D05', 'id de sessão forjado é recusado (strict mode: servidor emite outro id)',
    $forj->sid() !== null && $forj->sid() !== 'atacanteescolheu0123456789abcdef');

// =============================================================================
secao('E. Login: CSRF, mensagem genérica, sessão');
// =============================================================================
limpar_tentativas();
$c = novo();
$r = $c->get('login.php');
$tokenAntes = extrair_csrf($r->body);
$sidAntes = $c->sid();
$sc = implode(' | ', $r->headersTodos('set-cookie'));
verificar('E01', 'GET login.php 200 com token CSRF de 64 hex', $r->status === 200 && $tokenAntes !== null);
verificar('E02', 'cookie financeiro_sid: HttpOnly, SameSite=Lax, Path=/, sem Domain, sem Secure em http',
    str_contains($sc, 'financeiro_sid=') && stripos($sc, 'httponly') !== false && stripos($sc, 'samesite=lax') !== false
    && stripos($sc, 'path=/') !== false && stripos($sc, 'domain=') === false && stripos($sc, 'secure') === false, $sc);
verificar('E03', 'nome de sessão não é PHPSESSID', stripos($sc, 'PHPSESSID') === false);

$r = $c->post('login.php', ['email' => 'demo@example.com', 'senha' => SENHA_DEMO]);
verificar('E04', 'login sem CSRF -> 403, não autentica, não grava tentativa',
    $r->status === 403 && $r->header('location') === null && contagem('tentativas_login') === 0);
$r = $c->post('login.php', ['csrf' => str_repeat('0', 64), 'email' => 'demo@example.com', 'senha' => SENHA_DEMO]);
verificar('E05', 'login com CSRF errado -> 403 genérico, sem vazamento', $r->status === 403 && !tem_vazamento($r->body));
$r = $c->post('login.php', ['csrf' => [$tokenAntes], 'email' => 'demo@example.com', 'senha' => SENHA_DEMO]);
verificar('E06', 'csrf como array -> 403 (sem erro 500)', $r->status === 403);
$outro = novo();
$r = $outro->post('login.php', ['csrf' => $tokenAntes, 'email' => 'demo@example.com', 'senha' => SENHA_DEMO]);
verificar('E07', 'token de outra sessão -> 403', $r->status === 403);

$r = $c->post('login.php', ['csrf' => $tokenAntes, 'email' => 'demo@example.com', 'senha' => 'senhaerrada1']);
$msgSenha = mensagens($r->body);
verificar('E08', 'senha errada -> 422 "E-mail ou senha inválidos."', $r->status === 422 && $msgSenha === 'E-mail ou senha inválidos.', $msgSenha);
$r = $c->post('login.php', ['csrf' => $tokenAntes, 'email' => 'naoexiste@example.com', 'senha' => 'senhaerrada1']);
verificar('E09', 'e-mail inexistente -> mesma resposta da senha errada', $r->status === 422 && mensagens($r->body) === $msgSenha);
$r = $c->post('login.php', ['csrf' => $tokenAntes, 'email' => 'nao-e-email', 'senha' => 'x']);
verificar('E10', 'e-mail malformado -> mesma resposta genérica', $r->status === 422 && mensagens($r->body) === $msgSenha);
$r = $c->post('login.php', ['csrf' => $tokenAntes, 'email' => '"><script>alert(1)</script>@x.com', 'senha' => 'x']);
verificar('E11', 'e-mail digitado é reexibido escapado (sem XSS)',
    !str_contains($r->body, '<script>alert(1)') && str_contains($r->body, '&quot;&gt;&lt;script&gt;'));
$r = $c->post('login.php', ['csrf' => $tokenAntes, 'email' => 'demo@example.com', 'senha' => SENHA_DEMO. str_repeat('x', 100)]);
verificar('E12', 'senha acima de 72 bytes não autentica nem quebra', $r->status === 422);
$r = $c->post('login.php', ['csrf' => $tokenAntes, 'email' => ['a'], 'senha' => ['b']]);
verificar('E13a', 'com 5 falhas do mesmo IP, a 6ª tentativa já é bloqueada (429)', $r->status === 429);
db_exec("DELETE FROM tentativas_login WHERE email <> 'demo@example.com'");
$r = $c->post('login.php', ['csrf' => $tokenAntes, 'email' => ['a'], 'senha' => ['b']]);
verificar('E13', 'campos como array -> 422 genérico, sem 500', $r->status === 422 && !tem_vazamento($r->body), "status {$r->status}");
verificar('E14', 'falhas gravadas com e-mail normalizado e IP 127.0.0.1',
    (int) db_valor("SELECT COUNT(*) FROM tentativas_login WHERE email = 'demo@example.com' AND ip = '127.0.0.1'") === 2);

// As 6 falhas acima vieram do mesmo IP: o limite por IP já bloquearia o
// login correto (comportamento esperado). Zera para testar o sucesso.
limpar_tentativas();
db_exec("INSERT INTO tentativas_login (email, ip) VALUES ('demo@example.com', '127.0.0.1')");
$r = $c->post('login.php', ['csrf' => $tokenAntes, 'email' => '  DEMO@Example.COM ', 'senha' => SENHA_DEMO]);
verificar('E15', 'login correto (e-mail com espaços/maiúsculas) -> 302 painel.php', $r->status === 302 && $r->header('location') === 'painel.php');
verificar('E16', 'id de sessão trocado no login', $c->sid() !== null && $c->sid() !== $sidAntes);
verificar('E17', 'sessão antiga não existe mais no servidor', !is_file(arquivo_sessao((string) $sidAntes)));
verificar('E18', 'arquivo de sessão gravado em sessao.pasta (fora da raiz web)', is_file(arquivo_sessao((string) $c->sid())));
$r = $c->get('login.php');
verificar('E19', 'login.php com sessão -> 302 painel.php', $r->status === 302 && $r->header('location') === 'painel.php');
$r = $c->get($SONDA);
verificar('E20', 'página interna com sessão -> 200', $r->status === 200 && str_contains($r->body, 'PROTEGIDA-OK'));
$tokenDepois = extrair_csrf($r->body);
verificar('E21', 'token CSRF renovado no login', $tokenDepois !== null && $tokenDepois !== $tokenAntes);
$r = $c->get('index.php');
verificar('E22', 'index.php com sessão -> 302 painel.php', $r->status === 302 && $r->header('location') === 'painel.php');
verificar('E23', 'falhas do e-mail naquele IP apagadas após sucesso',
    (int) db_valor("SELECT COUNT(*) FROM tentativas_login WHERE email = 'demo@example.com'") === 0);
$hash = senha_hash_demo();
verificar('E24', 'hash bcrypt do seed atualizado para Argon2id no login (password_needs_rehash)',
    str_starts_with($hash, '$argon2id$v=19$m=19456,t=2,p=1$'), substr($hash, 0, 32));
verificar('E25', 'rehash NÃO mexe em senha_alterada_em (não derruba sessões)',
    db_valor("SELECT senha_alterada_em IS NULL FROM usuarios WHERE id = 1") == 1);
$r = $c->get($SONDA);
verificar('E26', 'sessão continua válida após o rehash', $r->status === 200);
$r = novo()->login('demo@example.com', SENHA_DEMO);
verificar('E27', 'login com o hash Argon2id novo funciona', $r->status === 302);
file_put_contents($TMP. DIRECTORY_SEPARATOR. 'qa_cookie_logado.txt', (string) $c->sid());

// =============================================================================
secao('F. Logout');
// =============================================================================
$c = logado();
$sid = (string) $c->sid();
$t = extrair_csrf($c->get($SONDA)->body);
$r = $c->post('logout.php', ['csrf' => str_repeat('b', 64)]);
verificar('F01', 'logout com CSRF errado -> 403 e sessão continua', $r->status === 403 && $c->get($SONDA)->status === 200);
$r = $c->post('logout.php', ['csrf' => (string) $t]);
$sc = implode(' | ', $r->headersTodos('set-cookie'));
// O PHP substitui o Set-Cookie de expiração pelo da sessão nova e limpa
// (só para levar a mensagem): o navegador fica com um id novo, sem login.
verificar('F02', 'logout -> 302 login.php e o navegador recebe outro id de sessão', $r->status === 302 && $r->header('location') === 'login.php'
    && $c->sid() !== null && $c->sid() !== $sid && !str_contains($sc, $sid), $sc);
verificar('F03', 'arquivo da sessão antiga apagado no servidor', !is_file(arquivo_sessao($sid)));
$r = $c->get('login.php');
verificar('F04', 'mensagem "Você saiu do sistema." na tela de login', str_contains(mensagens($r->body), 'Você saiu do sistema.'));
$velho = novo();
$velho->cookies['financeiro_sid'] = $sid;
$r = $velho->get($SONDA);
verificar('F05', 'reusar o id da sessão encerrada -> 302 login.php', $r->status === 302 && $r->header('location') === 'login.php');

// =============================================================================
secao('G. Expiração por inatividade e absoluta');
// =============================================================================
$c = logado();
$sid = (string) $c->sid();
verificar('G01', 'manipula ultimo_acesso para 31 min atrás', mexer_sessao($sid, 'ultimo_acesso', time() - 31 * 60));
$r = $c->get($SONDA);
verificar('G02', 'inatividade > 30 min -> 302 login.php', $r->status === 302 && $r->header('location') === 'login.php');
$r = $c->get('login.php');
verificar('G03', 'mensagem de expiração por inatividade', str_contains(mensagens($r->body), 'expirou por inatividade'));
verificar('G04', 'sessão expirada foi destruída (id antigo sem arquivo)', !is_file(arquivo_sessao($sid)));

$c = logado();
$sid = (string) $c->sid();
verificar('G05', 'manipula ultimo_acesso para 29 min atrás', mexer_sessao($sid, 'ultimo_acesso', time() - 29 * 60));
verificar('G06', 'inatividade < 30 min -> continua logado', $c->get($SONDA)->status === 200);

$c = logado();
$sid = (string) $c->sid();
verificar('G07', 'manipula inicio_sessao para 8 h + 1 min atrás (com atividade recente)', mexer_sessao($sid, 'inicio_sessao', time() - 8 * 3600 - 60));
$r = $c->get($SONDA);
verificar('G08', 'duração absoluta > 8 h -> 302 login.php mesmo com atividade', $r->status === 302 && $r->header('location') === 'login.php');
verificar('G09', 'mensagem de tempo máximo', str_contains(mensagens($c->get('login.php')->body), 'tempo máximo'));

$c = logado();
$sid = (string) $c->sid();
mexer_sessao($sid, 'inicio_sessao', time() - 8 * 3600 + 120);
verificar('G10', 'duração 7h58 -> continua logado', $c->get($SONDA)->status === 200);

// =============================================================================
secao('H. Limite de tentativas');
// =============================================================================
limpar_tentativas();
$c = novo();
$t = $c->csrf('login.php');
$st = [];
for ($i = 0; $i < 5; $i++) {
    $st[] = $c->post('login.php', ['csrf' => $t, 'email' => 'demo@example.com', 'senha' => 'senhaerrada'. $i])->status;
}
verificar('H01', '5 falhas -> 422 em todas', $st === [422, 422, 422, 422, 422], implode(',', $st));
$r = $c->post('login.php', ['csrf' => $t, 'email' => 'demo@example.com', 'senha' => SENHA_DEMO]);
verificar('H02', '6ª tentativa, mesmo com a senha certa -> 429 bloqueado', $r->status === 429 && str_contains(mensagens($r->body), 'Aguarde 15 minutos'));
verificar('H03', 'tentativa bloqueada não grava nova linha (continua 5)', contagem('tentativas_login') === 5);
$r = $c->post('login.php', ['csrf' => $t, 'email' => 'naoexiste@example.com', 'senha' => 'x']);
verificar('H04', 'bloqueio por IP também vale para outro e-mail (mesma mensagem)', $r->status === 429);
$msgBloq1 = mensagens($r->body);
db_exec('DELETE FROM tentativas_login');
db_exec("INSERT INTO tentativas_login (email, ip) VALUES ('demo@example.com','10.9.9.1'),('demo@example.com','10.9.9.2'),('demo@example.com','10.9.9.3'),('demo@example.com','10.9.9.4'),('demo@example.com','10.9.9.5')");
$r = $c->post('login.php', ['csrf' => $t, 'email' => 'demo@example.com', 'senha' => SENHA_DEMO]);
verificar('H05', 'bloqueio por e-mail vindo de IPs diferentes', $r->status === 429);
$r = $c->post('login.php', ['csrf' => $t, 'email' => 'outro@example.com', 'senha' => 'x']);
verificar('H06', 'outro e-mail do IP local continua podendo tentar (só 0 falhas no IP)', $r->status === 422);
verificar('H07', 'mensagem de bloqueio igual para e-mail existente e inexistente', $msgBloq1 === mensagens(
    $c->post('login.php', ['csrf' => $t, 'email' => 'demo@example.com', 'senha' => SENHA_DEMO])->body));
db_exec("UPDATE tentativas_login SET criado_em = NOW() - INTERVAL 16 MINUTE WHERE ip LIKE '10.9.9.%'");
$r = $c->post('login.php', ['csrf' => $t, 'email' => 'demo@example.com', 'senha' => SENHA_DEMO]);
verificar('H08', 'falhas com mais de 15 min não contam: login volta a funcionar', $r->status === 302);
limpar_tentativas();
db_exec("INSERT INTO tentativas_login (email, ip, criado_em) VALUES ('velho@example.com','10.8.8.8', NOW() - INTERVAL 20 MINUTE)");
novo()->login('demo@example.com', 'senhaerrada9');
verificar('H09', 'expurgo: falha nova apaga registros mais antigos que a janela',
    (int) db_valor("SELECT COUNT(*) FROM tentativas_login WHERE email = 'velho@example.com'") === 0
    && (int) db_valor("SELECT COUNT(*) FROM tentativas_login WHERE email = 'demo@example.com'") === 1);
limpar_tentativas();

// =============================================================================
secao('I. IP do cliente: X-Forwarded-For ignorado sem proxy confiável');
// =============================================================================
$c = novo();
$t = $c->csrf('login.php');
$c->req('POST', 'login.php', ['csrf' => $t, 'email' => 'xff@example.com', 'senha' => 'x'], ['X-Forwarded-For: 203.0.113.7']);
verificar('I01', 'tentativa registrada com REMOTE_ADDR, não com o X-Forwarded-For forjado',
    db_valor("SELECT ip FROM tentativas_login WHERE email = 'xff@example.com'") === '127.0.0.1');
limpar_tentativas();

// =============================================================================
secao('J. Revogação de sessões quando a senha muda');
// =============================================================================
$a = logado();
$b = logado();
verificar('J01', 'duas sessões abertas', $a->get($SONDA)->status === 200 && $b->get($SONDA)->status === 200);
db_exec("UPDATE usuarios SET senha_alterada_em = NOW() WHERE id = 1");
$r = $a->get($SONDA);
verificar('J02', 'senha_alterada_em mudou no banco -> sessão A encerrada', $r->status === 302 && $r->header('location') === 'login.php');
verificar('J03', 'mensagem "senha foi alterada"', str_contains(mensagens($a->get('login.php')->body), 'senha foi alterada'));
verificar('J04', 'sessão B também encerrada', $b->get($SONDA)->status === 302);
$c = logado();
verificar('J05', 'login novo depois da troca funciona (guarda a marca nova)', $c->get($SONDA)->status === 200);
verificar('J06', 'e continua funcionando nas requisições seguintes', $c->get($SONDA)->status === 200);
db_exec("UPDATE usuarios SET nome = 'Nome <b>Novo</b>' WHERE id = 1");
$r = $c->get($SONDA);
verificar('J07', 'nome do usuário relido do banco e escapado no layout',
    str_contains($r->body, 'Nome &lt;b&gt;Novo&lt;/b&gt;') && !str_contains($r->body, '<b>Novo</b>'));
db_exec("UPDATE usuarios SET nome = 'Usuário Demonstração' WHERE id = 1");

// =============================================================================
secao('K. Layout B: public/ copiado para outra pasta, _raiz.php apontando para a aplicação');
// =============================================================================
if ($BASE_B === '') {
    echo "  [NÃO EXECUTADO] QA_BASE_URL_B não informado.", PHP_EOL;
} else {
    limpar_tentativas();
    $lb = novo($BASE_B);
    $r = $lb->get('login.php');
    verificar('K01', 'layout B: login.php 200 com CSRF', $r->status === 200 && extrair_csrf($r->body) !== null);
    $r = $lb->login();
    verificar('K02', 'layout B: login funciona', $r->status === 302 && $r->header('location') === 'painel.php');
    verificar('K03', 'layout B: página interna com sessão', $lb->get($SONDA)->status === 200);
    foreach (['../config/config.php', 'src/bootstrap.php', '../app/config/config.php', 'bin/criar-admin.php'] as $k => $p) {
        $r = $lb->get($p);
        verificar(sprintf('K%02d', $k + 4), "layout B: GET /{$p} não expõe nada", in_array($r->status, [403, 404], true) && !str_contains($r->body, "'db'"));
    }
}

// =============================================================================
secao('L. HTTPS exigido e proxy confiável');
// =============================================================================
if ($BASE_H1 === '' || $BASE_H2 === '') {
    echo "  [NÃO EXECUTADO] QA_BASE_URL_HTTPS1/2 não informados.", PHP_EOL;
} else {
    $h1 = novo($BASE_H1);
    $r = $h1->get('login.php?x=1');
    verificar('L01', 'https.exigir: HTTP -> 301 para https://<https.host>/login.php?x=1',
        $r->status === 301 && $r->header('location') === 'https://financeiro.exemplo.test/login.php?x=1', (string) $r->header('location'));
    $r = $h1->req('GET', 'login.php', null, ['Host: atacante.example', 'X-Forwarded-Proto: https']);
    verificar('L02', 'Host forjado não muda o destino; X-Forwarded-Proto de cliente não confiável é ignorado',
        $r->status === 301 && str_starts_with((string) $r->header('location'), 'https://financeiro.exemplo.test/'));
    $r = $h1->req('GET', '//login.php?u=//atacante.example', null);
    verificar('L03', 'caminho "//host" não vira redirecionamento aberto',
        $r->status === 301 && str_starts_with((string) $r->header('location'), 'https://financeiro.exemplo.test/'), (string) $r->header('location'));
    verificar('L04', 'redirecionamento HTTP não abre sessão (sem Set-Cookie)', $r->headersTodos('set-cookie') === []);

    limpar_tentativas();
    $h2 = novo($BASE_H2);
    $proxy = ['X-Forwarded-Proto: https', 'X-Forwarded-For: 198.51.100.23'];
    $r = $h2->req('GET', 'login.php', null, $proxy);
    $sc = implode(' | ', $r->headersTodos('set-cookie'));
    verificar('L05', 'via proxy confiável com X-Forwarded-Proto https -> 200 (sem redirecionar)', $r->status === 200);
    verificar('L06', 'HSTS max-age=300 enviado em HTTPS', $r->header('strict-transport-security') === 'max-age=300');
    verificar('L07', 'cookie __Host-financeiro_sid com Secure, HttpOnly, SameSite=Lax, Path=/, sem Domain',
        str_contains($sc, '__Host-financeiro_sid=') && stripos($sc, 'secure') !== false && stripos($sc, 'httponly') !== false
        && stripos($sc, 'samesite=lax') !== false && stripos($sc, 'path=/') !== false && stripos($sc, 'domain=') === false, $sc);
    $t = (string) extrair_csrf($r->body);
    $h2->req('POST', 'login.php', ['csrf' => $t, 'email' => 'proxy@example.com', 'senha' => 'x'], $proxy);
    verificar('L08', 'IP do X-Forwarded-For usado quando vem do proxy confiável',
        db_valor("SELECT ip FROM tentativas_login WHERE email = 'proxy@example.com'") === '198.51.100.23');
    $h2->req('POST', 'login.php', ['csrf' => $t, 'email' => 'proxy2@example.com', 'senha' => 'x'],
        ['X-Forwarded-Proto: https', 'X-Forwarded-For: 1.2.3.4, 198.51.100.24']);
    verificar('L09', 'cadeia X-Forwarded-For: vale o endereço mais à direita (o da esquerda pode ser forjado)',
        db_valor("SELECT ip FROM tentativas_login WHERE email = 'proxy2@example.com'") === '198.51.100.24');
    $r = $h2->req('POST', 'login.php', ['csrf' => $t, 'email' => 'demo@example.com', 'senha' => SENHA_DEMO], $proxy);
    verificar('L10', 'login via proxy confiável funciona', $r->status === 302 && $r->header('location') === 'painel.php');
    limpar_tentativas();
}

resumo_e_sair();
