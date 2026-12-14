<?php

/*
 * financeiro-demo | QA T4 - telas e regras de negócio por
 * HTTP + conferência independente no banco.
 *
 * Pré-condições: as mesmas do t3_http.php (run_t3.sh). Roda DEPOIS do
 * t3_cli.php (que restaura o usuário demo) e ANTES do db_fora.php.
 * Altera dados de teste; os oráculos do seed (seção T) são conferidos antes.
 *
 * Roda: php testes/qa/t4_http.php   (código de saída 0 = tudo passou)
 */

declare(strict_types=1);

require __DIR__. '/lib.php';

date_default_timezone_set('America/Sao_Paulo');

$BASE = getenv('QA_BASE_URL') ?: 'http://127.0.0.1:8199';
$BASE_H2 = getenv('QA_BASE_URL_HTTPS2') ?: '';
const SENHA_DEMO = 'demo123456';

$HOJE = (new DateTimeImmutable('today'))->format('Y-m-d');
$INICIO_MES = (new DateTimeImmutable('first day of this month'))->format('Y-m-d');
$ONTEM_FUTURO = (new DateTimeImmutable('tomorrow'))->format('Y-m-d');

function cli_logado(string $base = ''): Cliente
{
    global $BASE;
    limpar_tentativas();
    $c = new Cliente($base !== '' ? $base: $BASE);
    $r = $c->login('demo@example.com', SENHA_DEMO);
    if ($r->status !== 302) {
        throw new RuntimeException('login falhou: '. $r->status);
    }
    return $c;
}

/** Texto (sem tags, decodificado, espaços normalizados) do primeiro trecho que casa. */
function trecho(string $html, string $regex): string
{
    if (!preg_match($regex, $html, $m)) {
        return '';
    }
    $t = html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim((string) preg_replace('/\s+/u', ' ', $t));
}

function valor_indicador(string $html, string $id): string
{
    return trecho($html, '#id="'. preg_quote($id, '#'). '">.*?<p class="indicador-valor[^"]*">(.*?)</p>#s');
}

function centavos_sql(string $sql, array $p = []): int
{
    $v = (string) (db_valor($sql, $p) ?? '0');
    [$i, $d] = array_pad(explode('.', ltrim($v, '-')), 2, '0');
    $c = (int) $i * 100 + (int) str_pad(substr($d, 0, 2), 2, '0');
    return str_starts_with($v, '-') ? -$c: $c;
}

function reais(int $c): string
{
    $abs = abs($c);
    $int = strrev(implode('.', str_split(strrev((string) intdiv($abs, 100)), 3)));
    return 'R$ '. $int. ','. str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
}

function token(Cliente $c, string $pagina): string
{
    return $c->csrf($pagina);
}

function chave_form(string $html): ?string
{
    return preg_match('/name="chave" value="([0-9a-f]{32})"/', $html, $m) ? $m[1]: null;
}

function ultimo_id(): int
{
    return (int) db_valor('SELECT COALESCE(MAX(id), 0) FROM transacoes');
}

$c = cli_logado();

// =============================================================================
secao('S. Acesso: todas as páginas exigem login antes de qualquer saída');
// =============================================================================
$anon = new Cliente($BASE);
$paginasGet = ['painel.php', 'transacoes.php', 'transacao.php', 'transacao.php?id=1', 'categorias.php', 'relatorios.php',
    'relatorio-csv.php', 'relatorio-csv.php?de=2020-01-01&ate=2030-01-01', 'metas.php', 'configuracoes.php', 'ajuda.php'];
foreach ($paginasGet as $i => $p) {
    $r = $anon->get($p);
    verificar(sprintf('S%02d', $i + 1), "GET {$p} sem sessão -> 302 login.php, sem dados",
        $r->status === 302 && $r->header('location') === 'login.php' && !str_contains($r->body, 'R$') && !str_contains($r->body, 'Data;Tipo'));
}
$antes = [contagem('transacoes'), contagem('categorias'), contagem('metas'), (string) db_valor('SELECT nome_empresa FROM configuracoes')];
$posts = [
    ['transacao.php', ['tipo' => 'entrada', 'data' => $HOJE, 'valor' => '10', 'categoria_id' => '1', 'csrf' => str_repeat('a', 64)]],
    ['transacao-excluir.php', ['id' => '1']],
    ['categorias.php', ['acao' => 'excluir', 'id' => '4']],
    ['metas.php', ['limite' => ['5' => '']]],
    ['configuracoes.php', ['acao' => 'empresa', 'nome_empresa' => 'Hacker']],
];
foreach ($posts as $i => [$p, $campos]) {
    $r = $anon->post($p, $campos);
    verificar(sprintf('S%02d', $i + 20), "POST {$p} sem sessão -> 302 login.php", $r->status === 302 && $r->header('location') === 'login.php');
}
verificar('S30', 'POSTs anônimos não alteraram nada',
    [contagem('transacoes'), contagem('categorias'), contagem('metas'), (string) db_valor('SELECT nome_empresa FROM configuracoes')] === $antes);
foreach ($posts as $i => [$p, $campos]) {
    unset($campos['csrf']);
    $r = $c->post($p, $campos);
    verificar(sprintf('S%02d', $i + 31), "POST {$p} logado sem CSRF -> 403", $r->status === 403);
    $r = $c->post($p, $campos + ['csrf' => str_repeat('f', 64)]);
    verificar(sprintf('S%02d', $i + 41), "POST {$p} logado com CSRF errado -> 403", $r->status === 403);
}
verificar('S50', 'POSTs sem CSRF válido não alteraram nada',
    [contagem('transacoes'), contagem('categorias'), contagem('metas'), (string) db_valor('SELECT nome_empresa FROM configuracoes')] === $antes);
$r = $c->get('transacao-excluir.php');
verificar('S51', 'GET transacao-excluir.php -> 405', $r->status === 405);
foreach (['painel.php', 'transacoes.php', 'categorias.php', 'metas.php', 'configuracoes.php', 'ajuda.php', 'relatorios.php'] as $i => $p) {
    $r = $c->get($p);
    verificar(sprintf('S%02d', $i + 60), "GET {$p} logado -> 200, menu com aria-current, sem vazamento",
        $r->status === 200 && preg_match('#<a href="'. preg_quote($p, '#'). '" aria-current="page">#', $r->body) === 1 && !tem_vazamento($r->body));
}
$r = $c->get('painel.php');
verificar('S70', 'nenhum style= / on*= / <style> / script inline executável nas telas (CSP)',
    !preg_match('#\s(on[a-z]+|style)=#i', $r->body) && !preg_match('#<style#i', $r->body)
    && preg_match_all('#<script(?![^>]*\bsrc=)(?![^>]*type="application/json")[^>]*>#i', $r->body) === 0);

// =============================================================================
secao('T. Painel: oráculo do seed');
// =============================================================================
$painel = $c->get('painel.php')->body;
verificar('T01', 'entradas do mês = R$ 9.848,20 (oráculo do seed)', valor_indicador($painel, 'indicador-entradas') === 'R$ 9.848,20', valor_indicador($painel, 'indicador-entradas'));
verificar('T02', 'despesas do mês = R$ 9.570,00 (oráculo do seed)', valor_indicador($painel, 'indicador-despesas') === 'R$ 9.570,00', valor_indicador($painel, 'indicador-despesas'));
verificar('T03', 'resultado do mês = + R$ 278,20 (oráculo do seed)', valor_indicador($painel, 'indicador-resultado') === '+ R$ 278,20', valor_indicador($painel, 'indicador-resultado'));
$entMesSql = centavos_sql("SELECT SUM(valor) FROM transacoes WHERE tipo='entrada' AND data BETWEEN ? AND ?", [$INICIO_MES, $HOJE]);
verificar('T04', 'oráculo independente (SQL) do mês confere com a tela', reais($entMesSql) === 'R$ 9.848,20');
$cfgSeed = pdo_qa()->query('SELECT saldo_inicial, data_saldo_inicial FROM configuracoes')->fetch();
$saldoSql = centavos_sql('SELECT CAST(? AS DECIMAL(12,2)) + COALESCE(SUM(CASE tipo WHEN \'entrada\' THEN valor ELSE -valor END), 0) FROM transacoes WHERE data BETWEEN ? AND ?',
    [$cfgSeed['saldo_inicial'], $cfgSeed['data_saldo_inicial'], $HOJE]);
verificar('T05', 'saldo atual = saldo inicial + entradas - despesas (SQL independente)', valor_indicador($painel, 'indicador-saldo') === reais($saldoSql),
    valor_indicador($painel, 'indicador-saldo'). ' vs '. reais($saldoSql));
verificar('T06', 'textos de apoio do painel e período "De 01/MM a hoje"',
    str_contains($painel, 'Saldo inicial mais tudo o que entrou, menos tudo o que saiu.') && str_contains($painel, 'Entradas menos despesas no mês')
    && str_contains($painel, 'De '. (new DateTimeImmutable($INICIO_MES))->format('d/m/Y'). ' a '. (new DateTimeImmutable($HOJE))->format('d/m/Y')));
$json = preg_match('#<script type="application/json" id="dados-fluxo">(.*?)</script>#s', $painel, $m) ? $m[1]: '';
$fluxo = json_decode($json, true);
verificar('T07', 'bloco JSON #dados-fluxo válido, 12 meses em ordem cronológica, formato do gráfico',
    is_array($fluxo) && count($fluxo['meses'] ?? []) === 12
    && array_keys($fluxo['meses'][0]) === ['mes', 'rotulo', 'entradas_centavos', 'despesas_centavos']
    && $fluxo['meses'][11]['mes'] === substr($HOJE, 0, 7)
    && array_column($fluxo['meses'], 'mes') === array_values(array_unique(array_column($fluxo['meses'], 'mes'))));
$okMeses = true;
foreach ($fluxo['meses'] ?? [] as $mm) {
    $ini = $mm['mes']. '-01';
    $fim = (new DateTimeImmutable($ini))->modify('last day of this month')->format('Y-m-d');
    $e = centavos_sql("SELECT SUM(valor) FROM transacoes WHERE tipo='entrada' AND data BETWEEN ? AND ?", [$ini, min($fim, $HOJE)]);
    $d = centavos_sql("SELECT SUM(valor) FROM transacoes WHERE tipo='despesa' AND data BETWEEN ? AND ?", [$ini, min($fim, $HOJE)]);
    $okMeses = $okMeses && $mm['entradas_centavos'] === $e && $mm['despesas_centavos'] === $d && is_int($mm['entradas_centavos']);
}
verificar('T08', 'cada mês do JSON = somas SQL independentes (centavos inteiros)', $okMeses);
verificar('T09', 'mês atual no JSON = 984820 / 957000', ($fluxo['meses'][11]['entradas_centavos'] ?? 0) === 984820 && ($fluxo['meses'][11]['despesas_centavos'] ?? 0) === 957000);
verificar('T10', 'gráfico entregue em data-estado="sem-js" com aviso e tabela equivalente de 12 linhas',
    str_contains($painel, 'id="grafico-fluxo" class="grafico-area" data-estado="sem-js"')
    && preg_match_all('#<tr><th scope="row">[a-zç]{3}/\d{2}</th>#u', $painel) === 12);
$idsUltimas = array_map('intval', array_column(pdo_qa()->query("SELECT id FROM transacoes WHERE data <= '{$HOJE}' ORDER BY data DESC, id DESC LIMIT 10")->fetchAll(), 'id'));
preg_match_all('#href="transacao\.php\?id=(\d+)"#', $painel, $mm);
verificar('T11', '10 últimas transações na ordem data desc, id desc', array_map('intval', $mm[1]) === $idsUltimas);
verificar('T12', 'sinais em texto: entrada "+ R$", despesa "− R$" (U+2212)',
    str_contains($painel, '<span class="valor valor--entrada">+ R$') && str_contains($painel, "<span class=\"valor valor--despesa\">\u{2212} R$"));
verificar('T13', 'grafico.js carregado só com defer e src próprio', str_contains($painel, '<script src="assets/js/grafico.js" defer></script>'));

// =============================================================================
secao('U. Lista de transações: filtros, totais, paginação, busca literal');
// =============================================================================
$r = $c->get('transacoes.php');
$qtdMes = (int) db_valor("SELECT COUNT(*) FROM transacoes WHERE data BETWEEN ? AND ?", [$INICIO_MES, $HOJE]);
verificar('U01', 'padrão = mês atual, totais e quantidade conferem com o SQL',
    $r->status === 200 && trecho($r->body, '#<dt>Transações</dt><dd>(.*?)</dd>#') === (string) $qtdMes
    && trecho($r->body, '#<dt>Entradas</dt><dd[^>]*>(.*?)</dd>#') === 'R$ 9.848,20'
    && trecho($r->body, '#<dt>Resultado</dt><dd[^>]*>(.*?)</dd>#') === '+ R$ 278,20');
$de12 = (new DateTimeImmutable('first day of this month'))->modify('-11 months')->format('Y-m-d');
$r = $c->get("transacoes.php?de={$de12}&ate={$HOJE}");
$qtd12 = (int) db_valor('SELECT COUNT(*) FROM transacoes WHERE data BETWEEN ? AND ?', [$de12, $HOJE]);
$paginas = (int) ceil($qtd12 / 20);
verificar('U02', '12 meses: 20 linhas na página 1 e resumo "Página 1 de N · Q transações"',
    substr_count($r->body, 'data-rotulo="Data"') === 20 && str_contains($r->body, "Página 1 de {$paginas} · {$qtd12} transações"));
$ids1 = array_map('intval', array_column(pdo_qa()->query("SELECT id FROM transacoes WHERE data BETWEEN '{$de12}' AND '{$HOJE}' ORDER BY data DESC, id DESC LIMIT 20 OFFSET 20")->fetchAll(), 'id'));
$r = $c->get("transacoes.php?de={$de12}&ate={$HOJE}&pagina=2");
preg_match_all('#href="transacao\.php\?id=(\d+)&#', $r->body, $mm);
verificar('U03', 'página 2 = OFFSET 20 na ordem data desc, id desc', array_map('intval', $mm[1]) === $ids1);
$r = $c->get("transacoes.php?de={$de12}&ate={$HOJE}&pagina=999");
verificar('U04', 'página além do fim cai na última', str_contains($r->body, "Página {$paginas} de {$paginas}"));
$r = $c->get("transacoes.php?de={$de12}&ate={$HOJE}&tipo=despesa&categoria=5");
$q5 = (int) db_valor("SELECT COUNT(*) FROM transacoes WHERE tipo='despesa' AND categoria_id=5 AND data BETWEEN ? AND ?", [$de12, $HOJE]);
verificar('U05', 'filtro tipo + categoria confere com o SQL', trecho($r->body, '#<dt>Transações</dt><dd>(.*?)</dd>#') === (string) $q5);
$r = $c->get('transacoes.php?de=2026-02-30&ate=x');
verificar('U06', 'data inválida -> aviso e mês atual (sem 500)', $r->status === 200 && str_contains(mensagens($r->body), 'Período inválido'));
$r = $c->get("transacoes.php?de={$HOJE}&ate={$INICIO_MES}");
verificar('U07', 'de > ate -> datas trocadas com aviso', str_contains(mensagens($r->body), 'foram trocadas') || $HOJE === $INICIO_MES);
$r = $c->get('transacoes.php?tipo=DROP&categoria=999999&q[]=x');
verificar('U08', 'tipo e categoria inválidos -> avisos, sem 500', $r->status === 200
    && str_contains(mensagens($r->body), 'Tipo inválido') && str_contains(mensagens($r->body), 'Categoria não encontrada'));
$r = $c->get('transacoes.php?q='. str_repeat('a', 150));
verificar('U09', 'busca acima de 100 caracteres é limitada com aviso', str_contains(mensagens($r->body), 'limitada a 100'));
// Transações com curingas na descrição (inseridas direto, valores fictícios).
db_exec("INSERT INTO transacoes (tipo, data, valor, categoria_id, descricao) VALUES
    ('despesa', ?, 1.00, 10, 'Desconto 100% QAZ'), ('despesa', ?, 1.00, 10, 'cupom_QAZ'),
    ('despesa', ?, 1.00, 10, 'promo!QAZ'), ('despesa', ?, 1.00, 10, 'barra\\\\QAZ'), ('despesa', ?, 1.00, 10, 'Desconto 100 QAZ cupomXQAZ')",
    [$HOJE, $HOJE, $HOJE, $HOJE, $HOJE]);
$conta = static fn (string $q): string => trecho($c->get('transacoes.php?'. http_build_query(['q' => $q]))->body, '#<dt>Transações</dt><dd>(.*?)</dd>#');
verificar('U10', 'busca "%" é literal (só 1 resultado)', $conta('%') === '1', $conta('%'));
verificar('U11', 'busca "_" é literal (só 1)', $conta('_') === '1', $conta('_'));
verificar('U12', 'busca "!" é literal (só 1)', $conta('!') === '1', $conta('!'));
verificar('U13', 'busca "\\" é literal (só 1)', $conta('\\') === '1', $conta('\\'));
verificar('U14', 'busca "QAZ" encontra as 5', $conta('QAZ') === '5');
verificar('U15', 'busca sem diferenciar maiúsculas ("qaz")', $conta('qaz') === '5');
db_exec("INSERT INTO transacoes (tipo, data, valor, categoria_id, descricao) VALUES ('despesa', ?, 1.00, 10, ?)", [$HOJE, '<script>alert("x")</script>']);
$r = $c->get('transacoes.php');
verificar('U16', 'descrição com <script> sai escapada na lista', !str_contains($r->body, '<script>alert') && str_contains($r->body, '&lt;script&gt;alert'));
verificar('U17', 'atalhos com data-de/data-ate calculados no servidor e href funcional',
    str_contains($r->body, 'data-periodo="mes-atual" data-de="'. $INICIO_MES. '" data-ate="'. $HOJE. '"')
    && str_contains($r->body, 'data-periodo="12-meses" data-de="'. $de12. '"'));
verificar('U18', 'optgroup[data-tipo] nos selects de categoria e inativa marcada', str_contains($r->body, '<optgroup label="Despesas" data-tipo="despesa">')
    && str_contains($r->body, 'Frete terceirizado (inativa)'));
db_exec("DELETE FROM transacoes WHERE descricao LIKE '%QAZ%' OR descricao LIKE '<script>%'");

// =============================================================================
secao('V. Nova transação: validação, dinheiro sem float, idempotência, voltar');
// =============================================================================
$r = $c->get('transacao.php?voltar='. rawurlencode("transacoes.php?de={$INICIO_MES}&ate={$HOJE}&tipo=despesa"));
$chave = chave_form($r->body);
$t = (string) extrair_csrf($r->body);
verificar('V01', 'formulário novo com chave de idempotência, data padrão hoje e min = data do saldo inicial',
    $chave !== null && str_contains($r->body, 'value="'. $HOJE. '"') && str_contains($r->body, 'min="'. $cfgSeed['data_saldo_inicial']. '"'));
$base = ['csrf' => $t, 'chave' => (string) $chave, 'voltar' => "transacoes.php?de={$INICIO_MES}&ate={$HOJE}&tipo=despesa",
    'tipo' => 'despesa', 'data' => $HOJE, 'valor' => '1.234,56', 'categoria_id' => '6', 'descricao' => 'Teste QA V'];
$invalidos = [
    'V02' => [['data' => $ONTEM_FUTURO], 'data', 'não pode ser depois de hoje'],
    'V03' => [['data' => (new DateTimeImmutable($cfgSeed['data_saldo_inicial']))->modify('-1 day')->format('Y-m-d')], 'data', 'anterior à data do saldo inicial'],
    'V04' => [['data' => '2026-02-30'], 'data', 'data válida'],
    'V05' => [['valor' => '1,234'], 'valor', '2 casas'],
    'V06' => [['valor' => '12,345'], 'valor', '2 casas'],
    'V07' => [['valor' => '0,00'], 'valor', 'maior que zero'],
    'V08' => [['valor' => '-5'], 'valor', 'maior que zero'],
    'V09' => [['valor' => '10.000.000.000,00'], 'valor', 'valor válido'],
    'V10' => [['valor' => '1e3'], 'valor', 'valor válido'],
    'V11' => [['categoria_id' => '1'], 'categoria_id', 'é de entrada'],
    'V12' => [['categoria_id' => '13'], 'categoria_id', 'inativa'],
    'V13' => [['categoria_id' => '99999'], 'categoria_id', 'não encontrada'],
    'V14' => [['descricao' => str_repeat('é', 201)], 'descricao', 'no máximo 200'],
    'V15' => [['descricao' => "linha1\nlinha2"], 'descricao', 'quebra de linha'],
    'V16' => [['tipo' => 'transferencia'], 'tipo', 'entrada ou despesa'],
    'V17' => [['categoria_id' => ''], 'categoria_id', 'Escolha uma categoria'],
];
$n0 = contagem('transacoes');
foreach ($invalidos as $id => [$troca, $campo, $trecho]) {
    $r = $c->post('transacao.php', $troca + $base);
    $erro = trecho($r->body, '#<p class="erro-campo" id="erro-'. $campo. '">(.*?)</p>#s');
    verificar($id, "recusa {$campo} (". json_encode($troca, JSON_UNESCAPED_UNICODE). ") -> 422 com erro no campo e resumo",
        $r->status === 422 && str_contains($erro, $trecho) && str_contains($r->body, 'id="resumo-erros"')
        && str_contains($r->body, 'aria-invalid="true"'), "status {$r->status} erro '{$erro}'");
}
verificar('V18', 'nenhuma transação gravada pelos envios inválidos', contagem('transacoes') === $n0);
verificar('V19', 'valores digitados reexibidos (descrição) após erro', str_contains($c->post('transacao.php', ['valor' => 'x'] + $base)->body, 'value="Teste QA V"'));
verificar('V20', 'a mesma chave continua válida depois de erro de validação', contagem('transacoes') === $n0);

$r = $c->post('transacao.php', $base);
$novoId = ultimo_id();
verificar('V21', 'transação válida -> 302 para a lista preservando o filtro do "voltar"',
    $r->status === 302 && $r->header('location') === "transacoes.php?de={$INICIO_MES}&ate={$HOJE}&tipo=despesa", (string) $r->header('location'));
verificar('V22', '"1.234,56" gravado exatamente como DECIMAL 1234.56', db_valor('SELECT valor FROM transacoes WHERE id = ?', [$novoId]) === '1234.56');
verificar('V23', 'flash "Transação salva." na lista', str_contains(mensagens($c->get((string) $r->header('location'))->body), 'Transação salva.'));
$r = $c->post('transacao.php', $base);
verificar('V24', 'reenvio com a MESMA chave -> mesma resposta (302) e nenhum lançamento novo',
    $r->status === 302 && contagem('transacoes') === $n0 + 1);
$r = $c->post('transacao.php', ['chave' => str_repeat('0', 32)] + $base);
verificar('V25', 'chave desconhecida -> 409, nada gravado, dados preservados',
    $r->status === 409 && contagem('transacoes') === $n0 + 1 && str_contains($r->body, 'value="Teste QA V"'));
$r = $c->post('transacao.php', ['chave' => 'x'] + $base);
verificar('V26', 'chave malformada -> 409, nada gravado', $r->status === 409 && contagem('transacoes') === $n0 + 1);

// 0,10 + 0,20 = 0,30 exato
foreach (['0,10', '0,20'] as $v) {
    $f = $c->get('transacao.php');
    $c->post('transacao.php', ['csrf' => (string) extrair_csrf($f->body), 'chave' => (string) chave_form($f->body), 'tipo' => 'entrada',
        'data' => $HOJE, 'valor' => $v, 'categoria_id' => '4', 'descricao' => 'QA-SOMA-CENTAVOS']);
}
verificar('V27', '0,10 + 0,20 = 0,30 no banco e na tela',
    db_valor("SELECT SUM(valor) FROM transacoes WHERE descricao = 'QA-SOMA-CENTAVOS'") === '0.30'
    && trecho($c->get('transacoes.php?q=QA-SOMA-CENTAVOS')->body, '#<dt>Entradas</dt><dd[^>]*>(.*?)</dd>#') === 'R$ 0,30');

// voltar malicioso
$voltares = [
    'https://evil.example/x'                                   => 'transacoes.php',
    '//evil.example/transacoes.php'                            => 'transacoes.php',
    '/\\evil.example'                                          => 'transacoes.php',
    'transacoes.php@evil.example'                              => 'transacoes.php',
    "transacoes.php?de={$INICIO_MES}&ate={$HOJE}&x=1&q=a%20b" => "transacoes.php?de={$INICIO_MES}&ate={$HOJE}&q=a%20b",
    'transacoes.php?de=<script>&ate=1'                         => 'transacoes.php?de='. $INICIO_MES. '&ate='. $HOJE,
    "transacoes.php?de={$INICIO_MES}&ate={$HOJE}\r\nX: y"       => 'transacoes.php',
];
$k = 30;
foreach ($voltares as $v => $esperado) {
    $f = $c->get('transacao.php');
    $r = $c->post('transacao.php', ['csrf' => (string) extrair_csrf($f->body), 'chave' => (string) chave_form($f->body), 'voltar' => $v,
        'tipo' => 'entrada', 'data' => $HOJE, 'valor' => '1', 'categoria_id' => '4', 'descricao' => 'QA-VOLTAR']);
    verificar("V{$k}", 'voltar '. json_encode($v). ' -> Location interna', $r->status === 302 && $r->header('location') === $esperado,
        (string) $r->header('location'));
    $k++;
}
db_exec("DELETE FROM transacoes WHERE descricao IN ('QA-VOLTAR', 'QA-SOMA-CENTAVOS')");

// =============================================================================
secao('W. Editar e excluir transação');
// =============================================================================
$r = $c->get("transacao.php?id={$novoId}");
verificar('W01', 'edição mostra valores, botão "Salvar alterações" e form#form-excluir-transacao[data-confirmar]',
    $r->status === 200 && str_contains($r->body, 'value="1234,56"') && str_contains($r->body, 'Salvar alterações')
    && str_contains($r->body, 'id="form-excluir-transacao" data-confirmar="Excluir a despesa “Teste QA V” de ')
    && str_contains($r->body, 'no valor de R$ 1.234,56? Esta ação não pode ser desfeita.') && chave_form($r->body) === null);
foreach (['999999999', 'abc', '0', '-1', '1e2'] as $k2 => $idRuim) {
    $r = $c->get("transacao.php?id={$idRuim}");
    verificar(sprintf('W%02d', $k2 + 2), "id '{$idRuim}' -> 404 amigável, sem menu", $r->status === 404
        && str_contains($r->body, 'Página não encontrada') && !str_contains($r->body, 'id="menu-principal"') && !tem_vazamento($r->body));
}
$t = (string) extrair_csrf($c->get("transacao.php?id={$novoId}")->body);
$r = $c->post('transacao.php', ['csrf' => $t, 'id' => (string) $novoId, 'tipo' => 'despesa', 'data' => $HOJE, 'valor' => '99,90',
    'categoria_id' => '6', 'descricao' => 'Teste QA V editada', 'voltar' => 'transacoes.php']);
verificar('W10', 'edição válida -> 302 e banco atualizado', $r->status === 302
    && db_valor('SELECT valor FROM transacoes WHERE id = ?', [$novoId]) === '99.90' && contagem('transacoes') === $n0 + 1);
$idInativa = (int) db_valor('SELECT MIN(id) FROM transacoes WHERE categoria_id = 13');
$tx = pdo_qa()->query("SELECT * FROM transacoes WHERE id = {$idInativa}")->fetch();
$r = $c->post('transacao.php', ['csrf' => $t, 'id' => (string) $idInativa, 'tipo' => 'despesa', 'data' => $tx['data'], 'valor' => '181,00',
    'categoria_id' => '13', 'descricao' => $tx['descricao']]);
verificar('W11', 'edição mantendo a categoria INATIVA atual é aceita', $r->status === 302 && db_valor('SELECT valor FROM transacoes WHERE id = ?', [$idInativa]) === '181.00');
$r = $c->post('transacao.php', ['csrf' => $t, 'id' => (string) $novoId, 'tipo' => 'despesa', 'data' => $HOJE, 'valor' => '1',
    'categoria_id' => '13', 'descricao' => 'x']);
verificar('W12', 'trocar para outra categoria inativa é recusado', $r->status === 422 && str_contains($r->body, 'inativa'));
$r = $c->post('transacao-excluir.php', ['csrf' => $t, 'id' => (string) $novoId, 'voltar' => "transacoes.php?de={$INICIO_MES}&ate={$HOJE}"]);
verificar('W13', 'exclusão -> 302 preservando o filtro e registro apagado',
    $r->status === 302 && $r->header('location') === "transacoes.php?de={$INICIO_MES}&ate={$HOJE}"
    && (int) db_valor('SELECT COUNT(*) FROM transacoes WHERE id = ?', [$novoId]) === 0);
verificar('W14', 'flash "Transação excluída."', str_contains(mensagens($c->get((string) $r->header('location'))->body), 'Transação excluída.'));
$r = $c->post('transacao-excluir.php', ['csrf' => $t, 'id' => (string) $novoId]);
verificar('W15', 'excluir de novo -> 302 com aviso "já tinha sido excluída" (sem erro)', $r->status === 302
    && str_contains(mensagens($c->get('transacoes.php')->body), 'já tinha sido excluída'));
$r = $c->post('transacao-excluir.php', ['csrf' => $t, 'id' => 'abc', 'voltar' => 'https://evil.example']);
verificar('W16', 'id inválido -> nada excluído, volta à lista interna', $r->status === 302 && $r->header('location') === 'transacoes.php');
$r = $c->post('transacao.php', ['csrf' => $t, 'id' => (string) $novoId, 'tipo' => 'despesa', 'data' => $HOJE, 'valor' => '1', 'categoria_id' => '6']);
verificar('W17', 'editar transação já excluída -> 404', $r->status === 404);
verificar('W18', 'contagem final = inicial (criada e excluída)', contagem('transacoes') === $n0);

// =============================================================================
secao('Y. Categorias');
// =============================================================================
$t = token($c, 'categorias.php');
$r = $c->get('categorias.php');
verificar('Y01', 'lista por tipo com contagem de transações conferida no SQL',
    str_contains($r->body, '<td class="col-descricao">Frete terceirizado</td>')
    && preg_match('#<td class="col-descricao">Frete terceirizado</td>\s*<td[^>]*><span class="etiqueta etiqueta--inativa">Inativa</span></td>\s*<td data-rotulo="Transações" class="numero">'
. (int) db_valor('SELECT COUNT(*) FROM transacoes WHERE categoria_id = 13'). '</td>#', $r->body) === 1);
$r = $c->post('categorias.php', ['csrf' => $t, 'acao' => 'criar', 'nome' => '  Brindes QA  ', 'tipo' => 'despesa']);
$idBrindes = (int) db_valor("SELECT id FROM categorias WHERE nome = 'Brindes QA'");
verificar('Y02', 'criar (com trim) -> 302 e gravada como despesa ativa', $r->status === 302 && $idBrindes > 0
    && db_valor('SELECT CONCAT(tipo, ativa) FROM categorias WHERE id = ?', [$idBrindes]) === 'despesa1');
foreach ([['EMBALAGENS', 'despesa', 'Já existe'], ['Embalagéns', 'despesa', 'Já existe'], ['', 'despesa', 'Informe o nome'],
    [str_repeat('x', 61), 'despesa', 'no máximo 60'], ['Ok', 'transferencia', 'entrada ou de despesa'], ["a\tb", 'despesa', 'não permitidos']] as $k3 => [$nome, $tipo, $msg]) {
    $antesCat = contagem('categorias');
    $r = $c->post('categorias.php', ['csrf' => $t, 'acao' => 'criar', 'nome' => $nome, 'tipo' => $tipo]);
    verificar(sprintf('Y%02d', $k3 + 3), 'criar recusa '. json_encode([$nome, $tipo], JSON_UNESCAPED_UNICODE). ' -> 422',
        $r->status === 422 && str_contains(mensagens($r->body), $msg) && contagem('categorias') === $antesCat, mensagens($r->body));
}
$r = $c->post('categorias.php', ['csrf' => $t, 'acao' => 'criar', 'nome' => 'Embalagens', 'tipo' => 'entrada']);
verificar('Y10', 'mesmo nome em OUTRO tipo é permitido', $r->status === 302 && (int) db_valor("SELECT COUNT(*) FROM categorias WHERE nome = 'Embalagens'") === 2);
$idEmbEntrada = (int) db_valor("SELECT id FROM categorias WHERE nome = 'Embalagens' AND tipo = 'entrada'");
$c->post('categorias.php', ['csrf' => $t, 'acao' => 'renomear', 'id' => (string) $idBrindes, 'nome' => 'Brindes e amostras']);
verificar('Y11', 'renomear', db_valor('SELECT nome FROM categorias WHERE id = ?', [$idBrindes]) === 'Brindes e amostras');
$c->post('categorias.php', ['csrf' => $t, 'acao' => 'renomear', 'id' => (string) $idBrindes, 'nome' => 'aluguel']);
verificar('Y12', 'renomear para nome existente do mesmo tipo -> erro e nome mantido',
    str_contains(mensagens($c->get('categorias.php')->body), 'Já existe') && db_valor('SELECT nome FROM categorias WHERE id = ?', [$idBrindes]) === 'Brindes e amostras');
$c->post('categorias.php', ['csrf' => $t, 'acao' => 'desativar', 'id' => (string) $idBrindes]);
verificar('Y13', 'desativar', (int) db_valor('SELECT ativa FROM categorias WHERE id = ?', [$idBrindes]) === 0);
$c->get('categorias.php'); // consome a mensagem "desativada", que cita o nome
$form = $c->get('transacao.php')->body;
verificar('Y14', 'categoria inativa some do formulário de nova transação', !str_contains($form, 'Brindes e amostras') && !str_contains($form, 'Frete terceirizado'));
verificar('Y15', '...mas continua no filtro da lista e do relatório (marcada inativa)',
    str_contains($c->get('transacoes.php')->body, 'Brindes e amostras (inativa)') && str_contains($c->get('relatorios.php')->body, 'Brindes e amostras (inativa)'));
$c->post('categorias.php', ['csrf' => $t, 'acao' => 'ativar', 'id' => (string) $idBrindes]);
verificar('Y16', 'ativar', (int) db_valor('SELECT ativa FROM categorias WHERE id = ?', [$idBrindes]) === 1);
$usoIng = (int) db_valor('SELECT COUNT(*) FROM transacoes WHERE categoria_id = 5');
$c->post('categorias.php', ['csrf' => $t, 'acao' => 'excluir', 'id' => '5']);
verificar('Y17', "excluir com transações -> \"Esta categoria tem {$usoIng} transações. Desative em vez de excluir.\" e nada apagado",
    str_contains(mensagens($c->get('categorias.php')->body), "Esta categoria tem {$usoIng} transações. Desative em vez de excluir.")
    && (int) db_valor('SELECT COUNT(*) FROM categorias WHERE id = 5') === 1);
db_exec("INSERT INTO metas (categoria_id, limite_mensal) VALUES (?, 50.00)", [$idBrindes]);
$c->post('categorias.php', ['csrf' => $t, 'acao' => 'excluir', 'id' => (string) $idBrindes]);
verificar('Y18', 'excluir sem transações -> apagada, e a meta dela sai junto (cascata)',
    (int) db_valor('SELECT COUNT(*) FROM categorias WHERE id = ?', [$idBrindes]) === 0
    && (int) db_valor('SELECT COUNT(*) FROM metas WHERE categoria_id = ?', [$idBrindes]) === 0
    && str_contains(mensagens($c->get('categorias.php')->body), 'excluída'));
$r = $c->post('categorias.php', ['csrf' => $t, 'acao' => 'apagar_tudo', 'id' => '1']);
verificar('Y19', 'ação fora da lista -> 400', $r->status === 400);
$r = $c->post('categorias.php', ['csrf' => $t, 'acao' => 'excluir', 'id' => '999999']);
verificar('Y20', 'id inexistente -> volta com erro', $r->status === 302 && str_contains(mensagens($c->get('categorias.php')->body), 'não encontrada'));
$c->post('categorias.php', ['csrf' => $t, 'acao' => 'renomear', 'id' => (string) $idEmbEntrada, 'nome' => '<img src=x onerror=alert(1)>']);
$r = $c->get('categorias.php');
verificar('Y21', 'nome com HTML sai escapado (tela e data-confirmar)', !str_contains($r->body, '<img src=x') && str_contains($r->body, '&lt;img src=x onerror=alert(1)&gt;'));
$c->post('categorias.php', ['csrf' => $t, 'acao' => 'excluir', 'id' => (string) $idEmbEntrada]);

// =============================================================================
secao('Z. Relatórios e CSV');
// =============================================================================
$r = $c->get('relatorios.php');
verificar('Z01', 'padrão mês atual: totais = oráculo do seed', valor_indicador(str_replace('<li class="indicador indicador--entrada">', '<li class="indicador indicador--entrada" id="ent">', $r->body), 'ent') === 'R$ 9.848,20'
    && str_contains($r->body, '+ R$ 278,20'));
verificar('Z02', 'botão Imprimir com data-imprimir começa hidden; link CSV com o período',
    str_contains($r->body, '<button type="button" class="botao" data-imprimir hidden>Imprimir</button>')
    && str_contains($r->body, 'href="relatorio-csv.php?de='. $INICIO_MES. '&amp;ate='. $HOJE. '"'));
$r = $c->get("relatorios.php?de={$de12}&ate={$HOJE}");
$porCat = pdo_qa()->query("SELECT c.nome, SUM(t.valor) total FROM transacoes t JOIN categorias c ON c.id=t.categoria_id WHERE t.tipo='despesa' AND t.data BETWEEN '{$de12}' AND '{$HOJE}' GROUP BY c.id, c.nome ORDER BY total DESC")->fetchAll();
$okCat = true;
foreach ($porCat as $l) {
    $okCat = $okCat && str_contains($r->body, reais(centavos_sql('SELECT ?', [$l['total']])));
}
verificar('Z03', '12 meses: total de cada categoria de despesa confere com o SQL', $okCat && count($porCat) > 5);
verificar('Z04', 'categoria inativa aparece no relatório marcada', str_contains($r->body, 'Frete terceirizado (inativa)'));
preg_match_all('#% das despesas.*?</table>#s', $r->body, $tb);
preg_match_all('#<td class="col-numero">(\d+(?:,\d)?)%</td>#', explode('<tfoot>', $tb[0][0] ?? '')[0], $pcts);
$somaPct = array_sum(array_map(static fn (string $p): float => (float) str_replace(',', '.', $p), $pcts[1]));
verificar('Z05', 'percentuais das despesas com 1 casa somam ~100% (arredondamento)', abs($somaPct - 100) < 1.0, (string) $somaPct);
// D-T7-03: participação pequena mas não nula não aparece como "0%".
db_exec("INSERT INTO categorias (nome, tipo) VALUES ('QA participacao minima', 'entrada')");
$catMin = (int) db_valor("SELECT id FROM categorias WHERE nome = 'QA participacao minima'");
db_exec("INSERT INTO transacoes (tipo, data, valor, categoria_id, descricao) VALUES ('entrada', ?, 0.01, ?, 'QA minima')", [$HOJE, $catMin]);
$r = $c->get("relatorios.php?de={$de12}&ate={$HOJE}");
verificar('Z05b', 'participação de R$ 0,01 no ano aparece como "<0,1%" (escapado), nunca "0%"',
    preg_match('#<th scope="row">QA participacao minima</th><td class="col-numero">R\$ 0,01</td><td class="col-numero">&lt;0,1%</td>#', $r->body) === 1);
db_exec('DELETE FROM transacoes WHERE categoria_id = ?', [$catMin]);
db_exec('DELETE FROM categorias WHERE id = ?', [$catMin]);
$r = $c->get("relatorios.php?de={$de12}&ate={$HOJE}&categoria=7");
verificar('Z06', 'filtro por categoria: só Aluguel, 100%', str_contains($r->body, '<th scope="row">Aluguel</th>') && !str_contains($r->body, '<th scope="row">Ingredientes</th>')
    && str_contains($r->body, 'Nenhuma entrada no período.'));

// CSV
db_exec("INSERT INTO categorias (nome, tipo) VALUES ('=CMD|calc', 'despesa')");
$catInj = (int) db_valor("SELECT id FROM categorias WHERE nome = '=CMD|calc'");
$injecoes = ['=1+1', '  =1+1', '+5581999999999', '-2', '@SOMA(A1)', '=HYPERLINK("http://x";"y")', "\tTAB", "\rCR", "\u{00A0}=NBSP", 'Texto; com "aspas"', 'normal'];
foreach ($injecoes as $desc) {
    db_exec('INSERT INTO transacoes (tipo, data, valor, categoria_id, descricao) VALUES (\'despesa\', ?, 1.00, ?, ?)', [$HOJE, $catInj, $desc]);
}
$r = $c->get("relatorio-csv.php?de={$INICIO_MES}&ate={$HOJE}");
$csv = $r->body;
verificar('Z10', 'CSV: Content-Type text/csv; charset=utf-8, attachment com nome transacoes_DE_a_ATE.csv, no-store, nosniff',
    $r->status === 200 && $r->header('content-type') === 'text/csv; charset=utf-8'
    && $r->header('content-disposition') === "attachment; filename=\"transacoes_{$INICIO_MES}_a_{$HOJE}.csv\""
    && $r->header('cache-control') === 'no-store' && $r->header('x-content-type-options') === 'nosniff');
verificar('Z11', 'CSV: BOM UTF-8, cabeçalho exato, separador; e CRLF',
    str_starts_with($csv, "\xEF\xBB\xBFData;Tipo;Categoria;Descrição;Valor;Valor com sinal\r\n") && substr_count($csv, "\r\n") === substr_count($csv, "\n"));
$linhasCsv = array_slice(explode("\r\n", rtrim(substr($csv, 3), "\r\n")), 1);
$qtdCsv = (int) db_valor('SELECT COUNT(*) FROM transacoes WHERE data BETWEEN ? AND ?', [$INICIO_MES, $HOJE]);
verificar('Z12', 'CSV: uma linha por transação do período', count($linhasCsv) === $qtdCsv, count($linhasCsv). " vs {$qtdCsv}");
$soma = 0;
foreach ($linhasCsv as $l) {
    $cols = str_getcsv($l, ';');
    $v = str_replace(',', '.', (string) end($cols));
    $soma += (int) round((float) $v * 100);
}
$resultadoSql = centavos_sql("SELECT SUM(CASE tipo WHEN 'entrada' THEN valor ELSE -valor END) FROM transacoes WHERE data BETWEEN ? AND ?", [$INICIO_MES, $HOJE]);
verificar('Z13', 'CSV: soma de "Valor com sinal" = resultado do período no banco', $soma === $resultadoSql, "{$soma} vs {$resultadoSql}");
verificar('Z14', 'CSV: datas dd/mm/aaaa, Tipo Entrada/Despesa, decimal com vírgula sem milhar',
    preg_match('#^\d{2}/\d{2}/\d{4};(Entrada|Despesa);#', $linhasCsv[0] ?? '') === 1 && str_contains($csv, ';1,00;-1,00'));
$esperados = [
    ";'=1+1;", ";'  =1+1;", ";'+5581999999999;", ";'-2;", ";'@SOMA(A1);", ";\"'=HYPERLINK(\"\"http://x\"\";\"\"y\"\")\";",
    ";'\tTAB;", ";\"'\rCR\";", ";'\u{00A0}=NBSP;", ';"Texto; com ""aspas""";', ';normal;',
];
foreach ($esperados as $k4 => $trechoCsv) {
    verificar(sprintf('Z%02d', 20 + $k4), ''. json_encode($injecoes[$k4], JSON_UNESCAPED_UNICODE). ' sai neutralizado/aspado',
        str_contains($csv, $trechoCsv), $trechoCsv);
}
verificar('Z31', 'nome de categoria "=CMD|calc" neutralizado', str_contains($csv, ";'=CMD|calc;"));
verificar('Z32', 'CSV: números negativos do servidor NÃO recebem apóstrofo', str_contains($csv, ';-1,00') && !str_contains($csv, ";'-1,00"));
$r = $c->get('relatorio-csv.php?de=2026-13-01&ate=x');
verificar('Z33', 'CSV com datas inválidas -> volta ao relatório com aviso, sem arquivo',
    $r->status === 302 && str_starts_with((string) $r->header('location'), 'relatorios.php') && $r->header('content-disposition') === null);
$r = $c->get("relatorio-csv.php?de={$de12}&ate={$HOJE}&categoria=7");
verificar('Z34', 'CSV filtrado por categoria só traz Aluguel', $r->status === 200 && substr_count($r->body, ';Aluguel;') === count(explode("\r\n", trim($r->body))) - 1);
$r = $c->post("relatorio-csv.php?de={$de12}&ate={$HOJE}", ['csrf' => 'x']);
verificar('Z35', 'CSV aceita só GET (POST -> 405)', $r->status === 405);
db_exec('DELETE FROM transacoes WHERE categoria_id = ?', [$catInj]);
db_exec('DELETE FROM categorias WHERE id = ?', [$catInj]);
if ($BASE_H2 !== '') {
    // Instância com csv.max_linhas = 50 (config do app-h2).
    $proxy = ['X-Forwarded-Proto: https', 'X-Forwarded-For: 198.51.100.50'];
    limpar_tentativas();
    $h = new Cliente($BASE_H2);
    $tk = (string) extrair_csrf($h->req('GET', 'login.php', null, $proxy)->body);
    $h->req('POST', 'login.php', ['csrf' => $tk, 'email' => 'demo@example.com', 'senha' => SENHA_DEMO], $proxy);
    $r = $h->req('GET', "relatorio-csv.php?de={$de12}&ate={$HOJE}", null, $proxy);
    verificar('Z36', 'acima de csv.max_linhas -> volta ao relatório com "Escolha um período menor"', $r->status === 302
        && str_contains(mensagens($h->req('GET', (string) $r->header('location'), null, $proxy)->body), 'Escolha um período menor'));
}

// =============================================================================
secao('M. Metas e gravação em lote');
// =============================================================================
$r = $c->get('metas.php');
preg_match_all('#<li class="meta" data-estado="([a-z-]+)" id="meta-(\d+)">#', $r->body, $mm);
verificar('M01', 'oráculo do seed: Ingredientes ultrapassado, Embalagens atenção, Marketing e Energia dentro',
    array_slice($mm[2], 0, 4) === ['5', '6', '10', '8'] && array_slice($mm[1], 0, 4) === ['ultrapassado', 'atencao', 'dentro', 'dentro']);
verificar('M02', 'ordem: ultrapassado, atenção, dentro, sem meta', $mm[1] === array_merge(['ultrapassado', 'atencao', 'dentro', 'dentro'], array_fill(0, count($mm[1]) - 4, 'sem-meta')));
verificar('M03', 'textos: "R$ 6.540,00 de R$ 6.000,00 (109%)" e "R$ 680,00 de R$ 800,00 (85%)" e estado em texto',
    str_contains($r->body, '<strong>R$ 6.540,00</strong> de R$ 6.000,00 (109%)') && str_contains($r->body, '<strong>R$ 680,00</strong> de R$ 800,00 (85%)')
    && str_contains($r->body, '>Limite ultrapassado</span>') && str_contains($r->body, '>Atenção</span>'));
verificar('M04', 'barra <progress> limitada a 100 e só categorias de despesa ativas',
    str_contains($r->body, 'max="100" value="100" aria-hidden="true">109%</progress>') && !str_contains($r->body, 'Frete terceirizado')
    && !str_contains($r->body, 'Vendas no balcão'));
verificar('M05', 'limite exibido no formato do campo (6.000,00)', str_contains($r->body, 'name="limite[5]" inputmode="decimal" autocomplete="off" maxlength="20" data-valor value="6.000,00"'));
$t = (string) extrair_csrf($r->body);
$mesAtual = substr($HOJE, 0, 7);
$r = $c->post('metas.php', ['csrf' => $t, 'mes' => $mesAtual, 'limite' => ['10' => '1.000,00', '8' => '', '7' => '2.500']]);
verificar('M06', 'salvar em lote: atualiza, remove e cria numa vez -> 302 "Metas salvas."',
    $r->status === 302 && db_valor('SELECT limite_mensal FROM metas WHERE categoria_id = 10') === '1000.00'
    && (int) db_valor('SELECT COUNT(*) FROM metas WHERE categoria_id = 8') === 0 && db_valor('SELECT limite_mensal FROM metas WHERE categoria_id = 7') === '2500.00'
    && str_contains(mensagens($c->get((string) $r->header('location'))->body), 'Metas salvas.'));
$antesMetas = pdo_qa()->query('SELECT categoria_id, limite_mensal FROM metas ORDER BY categoria_id')->fetchAll();
$r = $c->post('metas.php', ['csrf' => $t, 'mes' => $mesAtual, 'limite' => ['10' => '50,00', '6' => '1,234']]);
verificar('M07', 'um limite inválido -> 422, NADA salvo (nem o válido), erro no campo',
    $r->status === 422 && pdo_qa()->query('SELECT categoria_id, limite_mensal FROM metas ORDER BY categoria_id')->fetchAll() === $antesMetas
    && str_contains($r->body, 'id="erro-limite-6"') && str_contains($r->body, 'value="1,234"'));
foreach (['M08' => ['1' => '10,00'], 'M09' => ['13' => '10,00'], 'M10' => ['abc' => '10,00'], 'M11' => ['99999' => '1']] as $id => $lim) {
    $r = $c->post('metas.php', ['csrf' => $t, 'mes' => $mesAtual, 'limite' => $lim]);
    verificar($id, 'categoria não permitida '. json_encode(array_keys($lim)). ' -> 422, nada salvo',
        $r->status === 422 && pdo_qa()->query('SELECT categoria_id, limite_mensal FROM metas ORDER BY categoria_id')->fetchAll() === $antesMetas);
}
$r = $c->post('metas.php', ['csrf' => $t, 'mes' => $mesAtual, 'limite' => ['10' => '1000']]);
verificar('M12', 'sem mudança real -> "Nenhuma meta foi alterada."', str_contains(mensagens($c->get((string) $r->header('location'))->body), 'Nenhuma meta foi alterada.'));
$r = $c->post('metas.php', ['csrf' => $t, 'mes' => $mesAtual, 'limite' => '5']);
verificar('M13', 'limite que não é lista -> 422', $r->status === 422);
$mesAnt = (new DateTimeImmutable('first day of this month'))->modify('-1 month');
$r = $c->get('metas.php?mes='. $mesAnt->format('Y-m'));
$gastoAnt = centavos_sql("SELECT SUM(valor) FROM transacoes WHERE tipo='despesa' AND categoria_id=5 AND data BETWEEN ? AND ?",
    [$mesAnt->format('Y-m-d'), $mesAnt->modify('last day of this month')->format('Y-m-d')]);
verificar('M14', 'mês anterior: gasto de Ingredientes do mês inteiro, link "Próximo mês"',
    str_contains($r->body, '<strong>'. reais($gastoAnt). '</strong> de R$ 6.000,00') && str_contains($r->body, 'href="metas.php?mes='. $mesAtual. '"'));
$r = $c->get('metas.php?mes=2999-01');
verificar('M15', 'mês futuro -> aviso e mês atual', str_contains(mensagens($r->body), 'ainda não começou'));
$r = $c->get('metas.php?mes=2026-13');
verificar('M16', 'mês inválido -> aviso', str_contains(mensagens($r->body), 'Mês inválido'));
$r = $c->get('metas.php?mes=1990-01');
verificar('M17', 'mês antes do saldo inicial -> primeiro mês disponível, sem "Mês anterior" ativo',
    str_contains($r->body, '<span class="botao botao--pequeno" aria-disabled="true">‹ Mês anterior</span>'));
// Limiares exatos com uma categoria e meta de teste.
db_exec("INSERT INTO categorias (nome, tipo) VALUES ('QA limiar', 'despesa')");
$cl = (int) db_valor("SELECT id FROM categorias WHERE nome = 'QA limiar'");
db_exec('INSERT INTO metas (categoria_id, limite_mensal) VALUES (?, 10000.00)', [$cl]);
$limiares = ['7999.00' => ['dentro', '79,99%'], '8000.00' => ['atencao', '80%'], '10000.00' => ['atencao', '100%'], '10001.00' => ['ultrapassado', '100,01%']];
$k5 = 20;
foreach ($limiares as $gasto => [$estado, $pct]) {
    db_exec('DELETE FROM transacoes WHERE categoria_id = ?', [$cl]);
    db_exec("INSERT INTO transacoes (tipo, data, valor, categoria_id, descricao) VALUES ('despesa', ?, ?, ?, 'QA limiar')", [$INICIO_MES, $gasto, $cl]);
    $b = $c->get('metas.php')->body;
    verificar("M{$k5}", "limiar: gasto {$gasto} de 10.000,00 -> {$estado} ({$pct})",
        str_contains($b, 'data-estado="'. $estado. '" id="meta-'. $cl. '"') && str_contains($b, "({$pct})"));
    $k5++;
}
db_exec('DELETE FROM transacoes WHERE categoria_id = ?', [$cl]);
db_exec('DELETE FROM categorias WHERE id = ?', [$cl]);

// =============================================================================
secao('N. Configurações: empresa e troca de senha');
// =============================================================================
$cfgAntes = pdo_qa()->query('SELECT nome_empresa, saldo_inicial, data_saldo_inicial FROM configuracoes')->fetch();
$r = $c->get('configuracoes.php');
$t = (string) extrair_csrf($r->body);
verificar('N01', 'formulário com os valores atuais (saldo 8.500,00)', str_contains($r->body, 'value="8.500,00"') && str_contains($r->body, 'value="'. $cfgAntes['data_saldo_inicial']. '"'));
$primeira = (string) db_valor('SELECT MIN(data) FROM transacoes');
$empresaRuim = [
    'N02' => [['nome_empresa' => ''], 'nome_empresa', 'Informe o nome'],
    'N03' => [['nome_empresa' => str_repeat('x', 81)], 'nome_empresa', 'no máximo 80'],
    'N04' => [['saldo_inicial' => '1,234'], 'saldo_inicial', 'valor válido'],
    'N05' => [['saldo_inicial' => ''], 'saldo_inicial', 'Informe o saldo'],
    'N06' => [['data_saldo_inicial' => $ONTEM_FUTURO], 'data_saldo_inicial', 'depois de hoje'],
    'N07' => [['data_saldo_inicial' => (new DateTimeImmutable($primeira))->modify('+1 day')->format('Y-m-d')], 'data_saldo_inicial', 'Há transações antes desta data'],
];
$okEmp = ['csrf' => $t, 'acao' => 'empresa', 'nome_empresa' => 'Doceria QA', 'saldo_inicial' => '-500,00', 'data_saldo_inicial' => $cfgAntes['data_saldo_inicial']];
foreach ($empresaRuim as $id => [$troca, $campo, $msg]) {
    $r = $c->post('configuracoes.php', $troca + $okEmp);
    verificar($id, "empresa recusa {$campo} -> 422 com erro no campo, nada salvo",
        $r->status === 422 && str_contains(trecho($r->body, '#id="erro-'. $campo. '">(.*?)</p>#s'), $msg)
        && pdo_qa()->query('SELECT nome_empresa, saldo_inicial, data_saldo_inicial FROM configuracoes')->fetch() === $cfgAntes);
}
$r = $c->post('configuracoes.php', $okEmp);
verificar('N10', 'empresa válida com saldo NEGATIVO -> salvo -500.00', $r->status === 302
    && db_valor('SELECT saldo_inicial FROM configuracoes') === '-500.00' && db_valor('SELECT nome_empresa FROM configuracoes') === 'Doceria QA');
$b = $c->get('painel.php')->body;
$saldoNovo = centavos_sql("SELECT CAST(? AS DECIMAL(12,2)) + COALESCE(SUM(CASE tipo WHEN 'entrada' THEN valor ELSE -valor END), 0) FROM transacoes WHERE data BETWEEN ? AND ?",
    ['-500.00', $cfgAntes['data_saldo_inicial'], $HOJE]);
$saldoTela = valor_indicador($b, 'indicador-saldo');
$saldoEsperado = ($saldoNovo < 0 ? "\u{2212} ": ''). reais(abs($saldoNovo));
verificar('N11', 'nome da empresa no cabeçalho e no título; saldo recalculado com o inicial negativo',
    str_contains($b, '<span class="marca-nome">Doceria QA</span>') && str_contains($b, '<title>Painel - Doceria QA</title>')
    && $saldoTela === $saldoEsperado, "{$saldoTela} vs {$saldoEsperado}");
$c->post('configuracoes.php', ['nome_empresa' => '<b>X</b> & Cia'] + $okEmp);
$b = $c->get('painel.php')->body;
verificar('N12', 'nome da empresa com HTML sai escapado', str_contains($b, '&lt;b&gt;X&lt;/b&gt; &amp; Cia') && !str_contains($b, '<b>X</b>'));
$c->post('configuracoes.php', ['nome_empresa' => $cfgAntes['nome_empresa'], 'saldo_inicial' => '8.500,00'] + $okEmp);
verificar('N13', 'empresa restaurada', pdo_qa()->query('SELECT nome_empresa, saldo_inicial, data_saldo_inicial FROM configuracoes')->fetch() === $cfgAntes);

// Troca de senha
$hashAntes = (string) db_valor("SELECT senha_hash FROM usuarios WHERE email = 'demo@example.com'");
limpar_tentativas();
$t = (string) extrair_csrf($c->get('configuracoes.php')->body);
$senhaOk = ['csrf' => $t, 'acao' => 'senha', 'senha_atual' => SENHA_DEMO, 'nova_senha' => 'Nova senha QA 2026', 'confirmacao' => 'Nova senha QA 2026'];
$r = $c->post('configuracoes.php', ['confirmacao' => 'diferente 1234'] + $senhaOk);
verificar('N20', 'confirmação diferente -> 422, sem contar tentativa', $r->status === 422 && str_contains($r->body, 'id="erro-confirmacao"') && contagem('tentativas_login') === 0);
$r = $c->post('configuracoes.php', ['nova_senha' => 'demo123456', 'confirmacao' => 'demo123456', 'senha_atual' => 'x'] + $senhaOk);
verificar('N21', 'nova senha fraca/óbvia -> 422', $r->status === 422 && str_contains($r->body, 'id="erro-nova_senha"'));
$r = $c->post('configuracoes.php', ['senha_atual' => 'senha errada 1'] + $senhaOk);
verificar('N22', 'senha atual errada -> 422 "Senha atual incorreta." e CONTA como tentativa',
    $r->status === 422 && str_contains($r->body, 'Senha atual incorreta.') && contagem('tentativas_login') === 1);
$r = $c->post('configuracoes.php', ['nova_senha' => SENHA_DEMO. 'X', 'confirmacao' => SENHA_DEMO. 'X', 'senha_atual' => SENHA_DEMO] + $senhaOk);
verificar('N23', 'senha atual certa limpa as falhas daquele e-mail/IP', contagem('tentativas_login') === 0 && $r->status === 302);
// N23 trocou a senha de verdade para demo123456X; volta pelo banco para seguir o roteiro.
db_exec("UPDATE usuarios SET senha_hash = ? WHERE email = 'demo@example.com'", [$hashAntes]);
$c = cli_logado();
$outra = cli_logado();
$t = (string) extrair_csrf($c->get('configuracoes.php')->body);
$sidAntes = (string) $c->sid();
for ($i = 0; $i < 5; $i++) {
    $c->post('configuracoes.php', ['csrf' => $t, 'senha_atual' => 'errada '. $i] + $senhaOk);
}
$r = $c->post('configuracoes.php', ['csrf' => $t] + $senhaOk);
verificar('N24', '6ª tentativa com a senha certa -> 429 bloqueado (mesmo contador do login)', $r->status === 429 && str_contains($r->body, 'Muitas tentativas'));
$r = (new Cliente($BASE))->login('demo@example.com', SENHA_DEMO);
verificar('N25', '...e o login desse e-mail também fica bloqueado', $r->status === 429);
limpar_tentativas();
$r = $c->post('configuracoes.php', ['csrf' => $t] + $senhaOk);
verificar('N26', 'troca válida -> 302 "Senha trocada."', $r->status === 302 && str_contains(mensagens($c->get('configuracoes.php')->body), 'Senha trocada.'));
verificar('N27', 'hash novo Argon2id e senha_alterada_em preenchida',
    (string) db_valor("SELECT senha_hash FROM usuarios WHERE email = 'demo@example.com'") !== $hashAntes
    && db_valor("SELECT senha_alterada_em IS NOT NULL FROM usuarios WHERE email = 'demo@example.com'") == 1);
verificar('N28', 'id desta sessão regenerado e ela continua logada', $c->sid() !== $sidAntes && $c->get('painel.php')->status === 200);
$r = $c->post('configuracoes.php', ['csrf' => $t, 'acao' => 'empresa'] + $okEmp);
verificar('N29', 'token CSRF antigo deixou de valer (renovado)', $r->status === 403);
$r = $outra->get('painel.php');
verificar('N30', 'a OUTRA sessão foi encerrada', $r->status === 302 && $r->header('location') === 'login.php');
verificar('N31', 'login com a senha nova funciona e com a antiga não',
    (new Cliente($BASE))->login('demo@example.com', 'Nova senha QA 2026')->status === 302
    && (new Cliente($BASE))->login('demo@example.com', SENHA_DEMO)->status === 422);
db_exec("UPDATE usuarios SET senha_hash = ? WHERE email = 'demo@example.com'", [$hashAntes]);
limpar_tentativas();

// =============================================================================
secao('O. Ajuda e erro');
// =============================================================================
$c = cli_logado();
$r = $c->get('ajuda.php');
verificar('O01', 'ajuda com o texto do protótipo e o limiar da configuração (80%)', $r->status === 200
    && str_contains($r->body, 'Como lançar uma entrada ou despesa') && str_contains($r->body, 'gasto abaixo de 80% do limite.'));
$r = $c->get('transacao.php?id=987654');
verificar('O02', 'página de erro no formato do protótipo (section.erro, sem topo, link de volta)',
    $r->status === 404 && str_contains($r->body, '<body class="pagina-erro">') && str_contains($r->body, '<section class="erro"><h1>Página não encontrada</h1>')
    && !str_contains($r->body, 'class="topo"'));
file_put_contents((getenv('QA_TMP') ?: sys_get_temp_dir()). DIRECTORY_SEPARATOR. 'qa_cookie_logado.txt', (string) $c->sid());

resumo_e_sair();
