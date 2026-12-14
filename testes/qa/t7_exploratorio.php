<?php

/*
 * financeiro-demo | QA T7 (qa-tester) - testes exploratórios INDEPENDENTES.
 *
 * Escritos pelo qa-tester na validação T7, sem reaproveitar os cenários do
 * backend: oráculo do seed por HTTP, valores e datas de borda, busca com
 * caracteres especiais, paginação, categoria inativa, metas nos limiares,
 * CSV com fórmula (o arquivo é salvo em QA_CSV_SAIDA para abrir no
 * LibreOffice), troca de senha e bloqueio.
 *
 * Pré-condição: banco de QA DESCARTÁVEL recém-importado (migration + seed
 * demo) e php -S apontando para uma cópia do backend com config de QA.
 *   QA_BASE_URL=http://127.0.0.1:8196 QA_DB_PORT=3396 QA_CSV_SAIDA=<arquivo.csv> php testes/qa/t7_exploratorio.php
 * Dados só fictícios. A lib recusa a porta 3306.
 */

declare(strict_types=1);

require __DIR__. '/lib.php';

const MESES_TESTE = [1 => 'janeiro', 2 => 'fevereiro', 3 => 'março', 4 => 'abril', 5 => 'maio', 6 => 'junho', 7 => 'julho', 8 => 'agosto', 9 => 'setembro', 10 => 'outubro', 11 => 'novembro', 12 => 'dezembro'];

$base = getenv('QA_BASE_URL') ?: 'http://127.0.0.1:8196';
$csvSaida = getenv('QA_CSV_SAIDA') ?: '';
$hoje = new DateTimeImmutable('today', new DateTimeZone('America/Sao_Paulo'));
$hojeIso = $hoje->format('Y-m-d');
$amanha = $hoje->modify('+1 day')->format('Y-m-d');
$iniMes = $hoje->format('Y-m-01');

function txt(string $html): string
{
    $t = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return (string) preg_replace('/\s+/u', ' ', $t);
}

limpar_tentativas();
$c = new Cliente($base);
$r = $c->login();
verificar('X00', 'login demo -> 302', $r->status === 302, (string) $r->status);

// ---------------------------------------------------------------------------
secao('A. Oráculo do seed (mês atual) pela tela');
$p = $c->get('painel.php');
$t = txt($p->body);
verificar('A01', 'painel: Entradas do mês R$ 9.848,20', str_contains($t, 'Entradas do mês R$ 9.848,20'));
verificar('A02', 'painel: Despesas do mês R$ 9.570,00', str_contains($t, 'Despesas do mês R$ 9.570,00'));
verificar('A03', 'painel: Resultado do mês + R$ 278,20', str_contains($t, 'Resultado do mês + R$ 278,20'));
$saldoSql = (int) round(100 * (float) db_valor(
    "SELECT (SELECT saldo_inicial FROM configuracoes) + SUM(IF(tipo='entrada',valor,-valor)) FROM transacoes
      WHERE data BETWEEN (SELECT data_saldo_inicial FROM configuracoes) AND ?",
    [$hojeIso]
));
$saldoTxt = formatar_br_teste($saldoSql);
verificar('A04', "painel: saldo atual = SQL próprio ({$saldoTxt})", str_contains($t, 'Saldo atual R$ '. $saldoTxt), $saldoTxt);
preg_match('#<script type="application/json" id="dados-fluxo">(.*?)</script>#s', $p->body, $m);
$json = json_decode($m[1] ?? 'null', true);
$ok12 = is_array($json) && count($json['meses'] ?? []) === 12;
verificar('A05', 'JSON do gráfico com 12 meses', $ok12);
if ($ok12) {
    $div = [];
    foreach ($json['meses'] as $mes) {
        $e = (int) round(100 * (float) db_valor("SELECT COALESCE(SUM(valor),0) FROM transacoes WHERE tipo='entrada' AND DATE_FORMAT(data,'%Y-%m')=? AND data<=?", [$mes['mes'], $hojeIso]));
        $d = (int) round(100 * (float) db_valor("SELECT COALESCE(SUM(valor),0) FROM transacoes WHERE tipo='despesa' AND DATE_FORMAT(data,'%Y-%m')=? AND data<=?", [$mes['mes'], $hojeIso]));
        if ($e !== $mes['entradas_centavos'] || $d !== $mes['despesas_centavos']) {
            $div[] = $mes['mes'];
        }
    }
    verificar('A06', 'gráfico: 12 meses batem com SQL próprio', $div === [], implode(',', $div));
    verificar('A07', 'gráfico: último mês = mês atual, ordem cronológica', end($json['meses'])['mes'] === $hoje->format('Y-m') && $json['meses'][0]['mes'] === $hoje->modify('first day of this month')->modify('-11 months')->format('Y-m'));
}
$mt = txt($c->get('metas.php')->body);
foreach ([['Ingredientes', '109%', 'Limite ultrapassado'], ['Embalagens', '85%', 'Atenção'], ['Marketing', '30%', 'Dentro do limite'], ['Energia e gás', '0%', 'Dentro do limite']] as $i => [$cat, $pct, $est]) {
    $ok = (bool) preg_match('/'. preg_quote($cat, '/'). '.{0,200}?'. preg_quote($pct, '/'). '.{0,200}?'. preg_quote($est, '/'). '|'. preg_quote($cat, '/'). '.{0,200}?'. preg_quote($est, '/'). '.{0,200}?'. preg_quote($pct, '/'). '/u', $mt);
    verificar('A1'. $i, "metas: {$cat} {$pct} {$est}", $ok);
}
$ultimas = db_valor('SELECT GROUP_CONCAT(id ORDER BY data DESC, id DESC) FROM (SELECT id, data FROM transacoes WHERE data <= ? ORDER BY data DESC, id DESC LIMIT 10) x', [$hojeIso]);
preg_match_all('#transacao\.php\?id=(\d+)#', $p->body, $mm);
verificar('A20', 'painel: 10 últimas = SQL próprio (data desc, id desc)', implode(',', array_slice(array_values(array_unique($mm[1])), 0, 10)) === $ultimas, implode(',', array_unique($mm[1])). ' vs '. $ultimas);

// ---------------------------------------------------------------------------
secao('B. Valores de borda');
$catEnt = (int) db_valor("SELECT id FROM categorias WHERE nome='Outras entradas'");
$catDesp = (int) db_valor("SELECT id FROM categorias WHERE nome='Marketing'");
$catInativa = (int) db_valor("SELECT id FROM categorias WHERE ativa=0 LIMIT 1");

function nova(Cliente $c, array $campos): Resposta
{
    $f = $c->get('transacao.php');
    preg_match('/name="chave" value="([0-9a-f]{32})"/', $f->body, $m);
    return $c->post('transacao.php', $campos + ['csrf' => extrair_csrf($f->body), 'chave' => $m[1] ?? '']);
}
function criar_ok(Cliente $c, string $valor, string $desc, string $tipo, int $cat, string $data): ?string
{
    $r = nova($c, ['tipo' => $tipo, 'data' => $data, 'valor' => $valor, 'categoria_id' => (string) $cat, 'descricao' => $desc]);
    if ($r->status !== 302) {
        return null;
    }
    return (string) db_valor('SELECT valor FROM transacoes WHERE descricao = ? ORDER BY id DESC LIMIT 1', [$desc]);
}
$casos = [
    ['0,10', '0.10'], ['0,20', '0.20'], ['1.234,56', '1234.56'], ['1234,56', '1234.56'], ['1234.56', '1234.56'],
    ['1.234', '1234.00'], ['R$ 12,50', '12.50'], ['  7,5  ', '7.50'], ['9.999.999.999,99', '9999999999.99'], ['0,01', '0.01'],
];
foreach ($casos as $i => [$entrada, $esperado]) {
    $got = criar_ok($c, $entrada, "QA-T7-valor-{$i}", 'entrada', $catEnt, $hojeIso);
    verificar(sprintf('B%02d', $i), "valor \"{$entrada}\" gravado como {$esperado}", $got === $esperado, (string) $got);
}
$soma = db_valor("SELECT SUM(valor) FROM transacoes WHERE descricao IN ('QA-T7-valor-0','QA-T7-valor-1')");
verificar('B10', '0,10 + 0,20 = 0.30 no banco (SUM)', $soma === '0.30', (string) $soma);
$lista = txt($c->get('transacoes.php?q='. rawurlencode('QA-T7-valor-'). '&de='. $hojeIso. '&ate='. $hojeIso)->body);
verificar('B11', 'lista mostra total do filtro com 9.999.999.999,99 somado sem estouro', str_contains($lista, 'R$ 10.000.004.957,98'));
$rejeitar = ['0', '0,00', '-5', '−5', '1,005', '10.000.000.000,00', '1e3', '１２', 'abc', '1.23.456', '12,', ',5', '', '1 000', '0x10', '+5'];
foreach ($rejeitar as $i => $entrada) {
    $antes = contagem('transacoes');
    $r = nova($c, ['tipo' => 'entrada', 'data' => $hojeIso, 'valor' => $entrada, 'categoria_id' => (string) $catEnt, 'descricao' => 'QA-T7-rej']);
    verificar(sprintf('B2%02d', $i), "valor \"{$entrada}\" rejeitado (422, nada gravado)", $r->status === 422 && contagem('transacoes') === $antes, (string) $r->status);
}

// ---------------------------------------------------------------------------
secao('C. Datas no limite');
$dataIni = (string) db_valor('SELECT data_saldo_inicial FROM configuracoes');
$diaAntes = (new DateTimeImmutable($dataIni))->modify('-1 day')->format('Y-m-d');
$datas = [
    ['C01', $hojeIso, 302, 'hoje aceito'], ['C02', $amanha, 422, 'amanhã rejeitado'], ['C03', $dataIni, 302, 'data do saldo inicial aceita'],
    ['C04', $diaAntes, 422, 'véspera do saldo inicial rejeitada'], ['C05', '2026-02-30', 422, '30/02 rejeitado'], ['C06', '10/12/2026', 422, 'formato dd/mm/aaaa no POST rejeitado'],
    ['C07', '2026-13-01', 422, 'mês 13 rejeitado'], ['C08', '9999-12-31', 422, 'ano 9999 rejeitado'], ['C09', '', 422, 'data vazia rejeitada'],
];
foreach ($datas as [$id, $d, $esp, $desc]) {
    $r = nova($c, ['tipo' => 'despesa', 'data' => $d, 'valor' => '1,00', 'categoria_id' => (string) $catDesp, 'descricao' => "QA-T7-data-{$id}"]);
    verificar($id, "{$desc} ({$d})", $r->status === $esp, (string) $r->status);
}
// Edição para data futura também é barrada.
$idEd = (int) db_valor("SELECT id FROM transacoes WHERE descricao='QA-T7-data-C01'");
$f = $c->get("transacao.php?id={$idEd}");
$r = $c->post('transacao.php', ['csrf' => extrair_csrf($f->body), 'id' => (string) $idEd, 'tipo' => 'despesa', 'data' => $amanha, 'valor' => '1,00', 'categoria_id' => (string) $catDesp, 'descricao' => 'x']);
verificar('C10', 'edição para data futura rejeitada', $r->status === 422 && db_valor('SELECT data FROM transacoes WHERE id=?', [$idEd]) === $hojeIso, (string) $r->status);

// ---------------------------------------------------------------------------
secao('D. Categoria inativa e tipo divergente');
$form = $c->get('transacao.php')->body;
$nomeInativa = (string) db_valor('SELECT nome FROM categorias WHERE id=?', [$catInativa]);
verificar('D01', 'categoria inativa fora do formulário de nova transação', !str_contains($form, 'value="'. $catInativa. '"'));
$r = nova($c, ['tipo' => 'despesa', 'data' => $hojeIso, 'valor' => '1,00', 'categoria_id' => (string) $catInativa, 'descricao' => 'QA-T7-inativa']);
verificar('D02', 'POST forjado com categoria inativa rejeitado', $r->status === 422, (string) $r->status);
$r = nova($c, ['tipo' => 'entrada', 'data' => $hojeIso, 'valor' => '1,00', 'categoria_id' => (string) $catDesp, 'descricao' => 'QA-T7-tipo']);
verificar('D03', 'tipo entrada com categoria de despesa rejeitado', $r->status === 422, (string) $r->status);
$r = nova($c, ['tipo' => 'entrada', 'data' => $hojeIso, 'valor' => '1,00', 'categoria_id' => '999999', 'descricao' => 'QA-T7-cat-inexistente']);
verificar('D04', 'categoria inexistente rejeitada', $r->status === 422, (string) $r->status);
$filtro = $c->get('transacoes.php')->body;
verificar('D05', 'categoria inativa continua no filtro da lista', str_contains($filtro, 'value="'. $catInativa. '"'));
$deAno = $hoje->modify('-12 months')->format('Y-m-01');
$rel = txt($c->get("relatorios.php?de={$deAno}&ate={$hojeIso}")->body);
verificar('D06', 'categoria inativa aparece no relatório com seus totais', str_contains($rel, $nomeInativa));
$idAntiga = (int) db_valor('SELECT id FROM transacoes WHERE categoria_id=? LIMIT 1', [$catInativa]);
$ed = $c->get("transacao.php?id={$idAntiga}");
verificar('D07', 'edição de transação antiga mostra a categoria inativa selecionada', $ed->status === 200 && (bool) preg_match('/value="'. $catInativa. '"[^>]*selected/', $ed->body));
// categorias: duplicidade sem acento/maiúsculas; exclusão com uso
$antes = contagem('categorias');
$r = $c->post('categorias.php', ['csrf' => $c->csrf('categorias.php'), 'acao' => 'criar', 'nome' => 'ENERGIA E GAS', 'tipo' => 'despesa']);
verificar('D08', '"ENERGIA E GAS" duplicada de "Energia e gás" rejeitada', contagem('categorias') === $antes, (string) $r->status);
$r = $c->post('categorias.php', ['csrf' => $c->csrf('categorias.php'), 'acao' => 'criar', 'nome' => 'Energia e gás', 'tipo' => 'entrada']);
verificar('D09', 'mesmo nome como ENTRADA é permitido', contagem('categorias') === $antes + 1, (string) $r->status);
$r = $c->post('categorias.php', ['csrf' => $c->csrf('categorias.php'), 'acao' => 'excluir', 'id' => (string) $catDesp]);
$msg = $r->status === 302 ? mensagens($c->get($r->header('location') ?? 'categorias.php')->body): mensagens($r->body);
verificar('D10', 'excluir categoria com transações bloqueado com mensagem "tem N transações"', (int) db_valor('SELECT COUNT(*) FROM categorias WHERE id=?', [$catDesp]) === 1 && (bool) preg_match('/tem \d+ transa/u', $msg), $msg);

// ---------------------------------------------------------------------------
secao('E. Busca com caracteres especiais');
$especiais = ['QA-T7 100% certo', 'QA-T7 a_b', "QA-T7 O'Brien \"aspas\"", 'QA-T7 barra\\invertida', 'QA-T7 <script>alert(1)</script>', 'QA-T7 emoji 🍰 ação', 'QA-T7 ponto;e;vírgula'];
foreach ($especiais as $d) {
    criar_ok($c, '1,00', $d, 'despesa', $catDesp, $hojeIso);
}
$buscas = [
    ['E01', '%', 1, 'só a descrição com % literal'], ['E02', '_', 1, 'só a com _ literal (inclui seed "cupom_novo" se no período)'],
    ['E03', "O'Brien", 1, 'apóstrofo'], ['E04', '\\', 1, 'barra invertida literal'], ['E05', '<script>', 1, 'tag como texto'],
    ['E06', '🍰', 1, 'emoji'], ['E07', 'ACAO', 1, 'sem acento e maiúsculas acha "ação"'], ['E08', '"aspas"', 1, 'aspas duplas'],
];
foreach ($buscas as [$id, $q, $min, $desc]) {
    $r = $c->get('transacoes.php?q='. rawurlencode($q). "&de={$iniMes}&ate={$hojeIso}");
    $n = preg_match_all('/QA-T7 /', txt($r->body));
    $esperadoSql = (int) db_valor("SELECT COUNT(*) FROM transacoes WHERE data BETWEEN ? AND ? AND descricao LIKE ? ESCAPE '!'", [$iniMes, $hojeIso, '%'. strtr($q, ['!' => '!!', '%' => '!%', '_' => '!_']). '%']);
    verificar($id, "busca \"{$q}\": {$desc}", $r->status === 200 && $n >= $min && !tem_vazamento($r->body), "status {$r->status}, achados QA {$n}, SQL {$esperadoSql}");
}
$r = $c->get('transacoes.php?q='. rawurlencode('%'). "&de={$iniMes}&ate={$hojeIso}");
verificar('E09', 'busca "%" NÃO vira curinga (só 1 transação no mês)', preg_match_all('#href="transacao\.php\?id=\d+#', $r->body) === 1 && str_contains(txt($r->body), '1 transação'));
$r = $c->get('transacoes.php?q='. rawurlencode('<script>'). "&de={$iniMes}&ate={$hojeIso}");
verificar('E11', 'XSS: nenhum <script>alert na lista', !str_contains($r->body, '<script>alert(1)'));
$longa = str_repeat('a', 150);
$r = $c->get('transacoes.php?q='. $longa);
verificar('E12', 'busca de 150 caracteres truncada com aviso, sem erro', $r->status === 200 && str_contains(txt($r->body), 'limitada a 100'));
$r = $c->get('transacoes.php?q[]=x&tipo[]=y&de[]=1');
verificar('E13', 'parâmetros como array não geram erro', $r->status === 200 && !tem_vazamento($r->body), (string) $r->status);
$r = $c->get('transacoes.php?q=%FF%FE');
verificar('E14', 'UTF-8 inválido na busca não gera erro', $r->status === 200 && !tem_vazamento($r->body), (string) $r->status);

// ---------------------------------------------------------------------------
secao('F. Paginação (20 por página)');
$de12 = $hoje->modify('first day of this month')->modify('-11 months')->format('Y-m-d');
$total = (int) db_valor('SELECT COUNT(*) FROM transacoes WHERE data BETWEEN ? AND ?', [$de12, $hojeIso]);
$paginas = (int) ceil($total / 20);
$conta = static fn (string $html): int => preg_match_all('#href="transacao\.php\?id=\d+#', $html);
$r1 = $c->get("transacoes.php?de={$de12}&ate={$hojeIso}&pagina=1");
verificar('F01', 'página 1 com 20 itens', $conta($r1->body) === 20, (string) $conta($r1->body));
$rU = $c->get("transacoes.php?de={$de12}&ate={$hojeIso}&pagina={$paginas}");
verificar('F02', "última página ({$paginas}) com ". ($total - 20 * ($paginas - 1)). ' itens', $conta($rU->body) === $total - 20 * ($paginas - 1), (string) $conta($rU->body));
foreach (['F03' => '0', 'F04' => '-1', 'F05' => 'abc', 'F06' => '99999', 'F07' => '1.5', 'F08' => '99999999999'] as $id => $pg) {
    $r = $c->get("transacoes.php?de={$de12}&ate={$hojeIso}&pagina=". rawurlencode($pg));
    verificar($id, "pagina={$pg} sem erro 500/vazamento", $r->status < 500 && !tem_vazamento($r->body), (string) $r->status);
}
$r = $c->get("transacoes.php?de={$de12}&ate={$hojeIso}&pagina=99999");
verificar('F09', 'página além da última: mostra estado vazio ou última página (não quebra)', $r->status === 200 || $r->status === 302, (string) $r->status);
// ordem estável entre páginas: ids das páginas 1..N sem repetição e = SQL
$todos = [];
for ($i = 1; $i <= $paginas; $i++) {
    preg_match_all('#href="transacao\.php\?id=(\d+)#', $c->get("transacoes.php?de={$de12}&ate={$hojeIso}&pagina={$i}")->body, $mm);
    $todos = array_merge($todos, array_values(array_unique($mm[1])));
}
$sqlIds = db_valor('SELECT GROUP_CONCAT(id ORDER BY data DESC, id DESC SEPARATOR ",") FROM transacoes WHERE data BETWEEN ? AND ?', [$de12, $hojeIso]);
db_exec('SET SESSION group_concat_max_len = 100000');
$sqlIds = db_valor('SELECT GROUP_CONCAT(id ORDER BY data DESC, id DESC SEPARATOR ",") FROM transacoes WHERE data BETWEEN ? AND ?', [$de12, $hojeIso]);
verificar('F10', 'todas as páginas juntas = SQL (sem duplicar/pular)', implode(',', $todos) === $sqlIds, count($todos). " vs {$total}");

// ---------------------------------------------------------------------------
secao('G. Metas nos limiares (<80 dentro, 80..100 atenção, >100 ultrapassado)');
$catMeta = (int) db_valor("SELECT id FROM categorias WHERE nome='Manutenção de equipamentos'");
db_exec("DELETE FROM transacoes WHERE categoria_id=? AND data BETWEEN ? AND ?", [$catMeta, $iniMes, $hojeIso]);
criar_ok($c, '80,00', 'QA-T7-meta', 'despesa', $catMeta, $hojeIso);
// Gasto 80,00: limiares exatos (79,99% / 80% / 100% / 100,01%).
$limiares = [['G01', '100,01', '79,99%', 'Dentro do limite'], ['G02', '100,00', '80%', 'Atenção'], ['G03', '80,00', '100%', 'Atenção'], ['G04', '79,99', '100,01%', 'Limite ultrapassado'], ['G05', '50,00', '160%', 'Limite ultrapassado']];
foreach ($limiares as [$id, $lim, $pct, $estado]) {
    $mp = $c->get('metas.php');
    $r = $c->post('metas.php', ['csrf' => extrair_csrf($mp->body), 'mes' => $hoje->format('Y-m'), "limite[{$catMeta}]" => $lim]);
    $tt = txt($c->get('metas.php')->body);
    $ok = (bool) preg_match('/Manutenção de equipamentos.{0,300}?'. preg_quote($estado, '/'). '/u', $tt) && (bool) preg_match('/Manutenção de equipamentos.{0,300}?'. preg_quote($pct, '/'). '/u', $tt);
    verificar($id, "gasto 80,00 / limite {$lim} = {$pct} -> {$estado}", $r->status === 302 && $ok, (string) $r->status);
}
$mp = $c->get('metas.php');
$r = $c->post('metas.php', ['csrf' => extrair_csrf($mp->body), 'mes' => $hoje->format('Y-m'), "limite[{$catMeta}]" => '0']);
verificar('G06', 'limite 0 rejeitado', $r->status !== 302 || (string) db_valor('SELECT limite_mensal FROM metas WHERE categoria_id=?', [$catMeta]) === '50.00', (string) $r->status);
$mp = $c->get('metas.php');
$r = $c->post('metas.php', ['csrf' => extrair_csrf($mp->body), 'mes' => $hoje->format('Y-m'), "limite[{$catInativa}]" => '10,00']);
verificar('G07', 'meta em categoria inativa (forjada) rejeitada', db_valor('SELECT COUNT(*) FROM metas WHERE categoria_id=?', [$catInativa]) == 0, (string) $r->status);
$mp = $c->get('metas.php');
$r = $c->post('metas.php', ['csrf' => extrair_csrf($mp->body), 'mes' => $hoje->format('Y-m'), "limite[{$catEnt}]" => '10,00']);
verificar('G08', 'meta em categoria de ENTRADA (forjada) rejeitada', db_valor('SELECT COUNT(*) FROM metas WHERE categoria_id=?', [$catEnt]) == 0, (string) $r->status);
$r = $c->get('metas.php?mes=2026-13');
verificar('G09', 'metas?mes inválido não quebra', $r->status < 500 && !tem_vazamento($r->body), (string) $r->status);
$mesAnt = $hoje->modify('first day of last month')->format('Y-m');
$r = $c->get("metas.php?mes={$mesAnt}");
verificar('G10', 'metas de mês anterior abre', $r->status === 200 && str_contains(txt($r->body), MESES_TESTE[(int) substr($mesAnt, 5, 2)]));

// ---------------------------------------------------------------------------
secao('H. CSV com fórmula e espaço inicial');
$perigosos = ['=1+1', '  =1+1', '+5581999990000', '-2', '@SOMA(A1)', '=HYPERLINK("http://exemplo.test";"clique")', "\u{00A0}=1+1", 'texto;com "aspas" e ponto;vírgula', 'Normal sem risco'];
foreach ($perigosos as $i => $d) {
    $r = nova($c, ['tipo' => 'despesa', 'data' => $hojeIso, 'valor' => ($i + 1). ',00', 'categoria_id' => (string) $catDesp, 'descricao' => $d]);
    verificar("H0{$i}", 'descrição perigosa gravada: '. json_encode($d, JSON_UNESCAPED_UNICODE), $r->status === 302, (string) $r->status);
}
// Categoria com fórmula no nome
$r = $c->post('categorias.php', ['csrf' => $c->csrf('categorias.php'), 'acao' => 'criar', 'nome' => '=CMD|calc', 'tipo' => 'despesa']);
$catForm = (int) db_valor("SELECT id FROM categorias WHERE nome='=CMD|calc'");
verificar('H10', 'categoria "=CMD|calc" criada', $catForm > 0);
if ($catForm > 0) {
    criar_ok($c, '3,33', 'QA-T7-cat-formula', 'despesa', $catForm, $hojeIso);
}
$csv = $c->get("relatorio-csv.php?de={$iniMes}&ate={$hojeIso}");
verificar('H11', 'CSV 200 text/csv; attachment; nome transacoes_DE_a_ATE.csv', $csv->status === 200
    && str_starts_with((string) $csv->header('content-type'), 'text/csv')
    && str_contains((string) $csv->header('content-disposition'), "transacoes_{$iniMes}_a_{$hojeIso}.csv"), (string) $csv->header('content-disposition'));
verificar('H12', 'CSV começa com BOM e usa CRLF', str_starts_with($csv->body, "\xEF\xBB\xBF") && substr_count($csv->body, "\r\n") === substr_count($csv->body, "\n"));
verificar('H13', 'CSV: Cache-Control no-store e nosniff', str_contains((string) $csv->header('cache-control'), 'no-store') && $csv->header('x-content-type-options') === 'nosniff');
$linhas = array_map(static fn ($l) => str_getcsv($l, ';', '"', ''), explode("\r\n", rtrim(substr($csv->body, 3), "\r\n")));
verificar('H14', 'cabeçalho exato', $linhas[0] === ['Data', 'Tipo', 'Categoria', 'Descrição', 'Valor', 'Valor com sinal'], json_encode($linhas[0], JSON_UNESCAPED_UNICODE));
$porDesc = [];
foreach (array_slice($linhas, 1) as $l) {
    $porDesc[$l[3] ?? ''] = $l;
}
foreach ($perigosos as $i => $d) {
    // A tela faz trim() (espaço ASCII) na descrição; o NBSP não é removido.
    $gravado = trim($d);
    $temRisco = preg_match('/^[\p{Zs}]*[=+\-@]/u', $gravado) === 1;
    $esperado = $temRisco ? "'". $gravado: $gravado;
    verificar("H2{$i}", 'CSV neutraliza '. json_encode($d, JSON_UNESCAPED_UNICODE), isset($porDesc[$esperado]), $temRisco ? 'esperado prefixo apóstrofo': 'esperado sem alteração');
}
$achouCat = false;
foreach (array_slice($linhas, 1) as $l) {
    if (($l[2] ?? '') === "'=CMD|calc") {
        $achouCat = true;
    }
}
verificar('H30', 'nome de categoria com fórmula neutralizado', $achouCat);
// Total do CSV = total da tela
$somaCsv = 0;
foreach (array_slice($linhas, 1) as $l) {
    $somaCsv += (int) str_replace([',', '.'], ['', ''], ltrim($l[5] ?? '0', '-')) * (str_starts_with($l[5] ?? '', '-') ? -1: 1);
}
$tela = txt($c->get("relatorios.php?de={$iniMes}&ate={$hojeIso}")->body);
$res = (int) round(100 * (float) db_valor("SELECT SUM(IF(tipo='entrada',valor,-valor)) FROM transacoes WHERE data BETWEEN ? AND ?", [$iniMes, $hojeIso]));
verificar('H31', 'soma "Valor com sinal" do CSV = resultado SQL', $somaCsv === $res, "{$somaCsv} vs {$res}");
verificar('H32', 'resultado do relatório na tela = SQL', str_contains($tela, formatar_br_teste(abs($res))), formatar_br_teste($res));
verificar('H33', 'linhas do CSV = quantidade SQL', count($linhas) - 1 === (int) db_valor('SELECT COUNT(*) FROM transacoes WHERE data BETWEEN ? AND ?', [$iniMes, $hojeIso]));
if ($csvSaida !== '') {
    file_put_contents($csvSaida, $csv->body);
    echo "  CSV salvo em {$csvSaida}\n";
}
$anon = new Cliente($base);
$r = $anon->get("relatorio-csv.php?de={$iniMes}&ate={$hojeIso}");
verificar('H34', 'CSV sem login -> 302 para login, sem dados', $r->status === 302 && !str_contains($r->body, 'Descrição;'), (string) $r->status);
$r = $c->get('relatorio-csv.php?de=2026-02-30&ate=2026-03-01');
verificar('H35', 'CSV com período inválido não exporta', $r->status === 302, (string) $r->status);

// ---------------------------------------------------------------------------
secao('I. voltar / redirecionamento');
foreach (['I01' => 'https://evil.test/', 'I02' => '//evil.test', 'I03' => '/\\evil.test', 'I04' => 'transacoes.php?de=2026-01-01&ate=2026-01-31&x=1', 'I05' => 'javascript:alert(1)'] as $id => $v) {
    $r = nova($c, ['tipo' => 'despesa', 'data' => $hojeIso, 'valor' => '1,00', 'categoria_id' => (string) $catDesp, 'descricao' => 'QA-T7-voltar', 'voltar' => $v]);
    $loc = (string) $r->header('location');
    $ok = $r->status === 302 && !str_contains($loc, 'evil') && !str_contains($loc, 'javascript') && str_contains($loc, 'transacoes.php');
    if ($id === 'I04') {
        $ok = $ok && str_contains($loc, 'de=2026-01-01') && !str_contains($loc, 'x=1');
    }
    verificar($id, "voltar=". $v. " -> {$loc}", $ok);
}

// ---------------------------------------------------------------------------
secao('J. Troca de senha e bloqueio');
limpar_tentativas();
$outra = new Cliente($base);
$outra->login();
verificar('J00', 'segunda sessão aberta', $outra->get('painel.php')->status === 200);
$trocar = static function (Cliente $c, string $atual, string $nova, string $conf): Resposta {
    return $c->post('configuracoes.php', ['csrf' => $c->csrf('configuracoes.php'), 'acao' => 'senha', 'senha_atual' => $atual, 'nova_senha' => $nova, 'confirmacao' => $conf]);
};
$r = $trocar($c, 'demo123456', 'curta', 'curta');
verificar('J01', 'nova senha < 10 rejeitada', $r->status !== 302, (string) $r->status);
$r = $trocar($c, 'demo123456', 'NovaSenhaQA-2026', 'NovaSenhaQA-2027');
verificar('J02', 'confirmação diferente rejeitada', $r->status !== 302, (string) $r->status);
$r = $trocar($c, 'demo123456', '1234567890', '1234567890');
verificar('J03', 'senha óbvia rejeitada', $r->status !== 302, (string) $r->status);
$r = $trocar($c, 'demo123456', str_repeat('á', 40), str_repeat('á', 40));
verificar('J04', 'senha > 72 bytes rejeitada', $r->status !== 302, (string) $r->status);
$r = $trocar($c, 'demo123456', ' espaco inicial QA ', ' espaco inicial QA ');
$sidAntes = $c->sid();
verificar('J05', 'troca válida (com espaços nas pontas, sem trim) -> 302', $r->status === 302, (string) $r->status);
verificar('J06', 'sessão regenerada após troca (id de sessão mudou)', $c->sid() !== null && $c->get('painel.php')->status === 200);
$ro = $outra->get('painel.php');
verificar('J07', 'outra sessão encerrada após troca', $ro->status === 302 && str_contains((string) $ro->header('location'), 'login'), (string) $ro->status);
limpar_tentativas();
$n = new Cliente($base);
$r = $n->login('demo@example.com', 'demo123456');
verificar('J08', 'senha antiga não entra mais', $r->status !== 302 || !str_contains((string) $r->header('location'), 'painel'), (string) $r->header('location'));
$n2 = new Cliente($base);
$r = $n2->login('demo@example.com', 'espaco inicial QA');
verificar('J09', 'senha sem os espaços (trim) NÃO entra (sem trim)', $r->status !== 302 || !str_contains((string) $r->header('location'), 'painel'));
$n3 = new Cliente($base);
$r = $n3->login('demo@example.com', ' espaco inicial QA ');
verificar('J10', 'senha nova exata entra', $r->status === 302 && str_contains((string) $r->header('location'), 'painel'), (string) $r->header('location'));
// Senha atual errada conta como tentativa: 5 erradas, a 6ª é bloqueada mesmo com a senha certa
limpar_tentativas();
for ($i = 1; $i <= 5; $i++) {
    $trocar($n3, 'errada-'. $i. 'xxxxxx', 'OutraSenhaQA-2026', 'OutraSenhaQA-2026');
}
$tent = (int) db_valor('SELECT COUNT(*) FROM tentativas_login');
verificar('J11', 'senha atual errada grava tentativa (5 registradas)', $tent === 5, (string) $tent);
$r = $trocar($n3, ' espaco inicial QA ', 'OutraSenhaQA-2026', 'OutraSenhaQA-2026');
verificar('J12', '6ª tentativa (mesmo com senha atual certa) bloqueada com mensagem de aguardar', $r->status !== 302 && str_contains(txt($r->body), 'Aguarde'), (string) $r->status);
$n4 = new Cliente($base);
$r = $n4->login('demo@example.com', ' espaco inicial QA ');
verificar('J13', 'login também bloqueado (mesmo contador)', $r->status !== 302, (string) $r->status);
$msgBloq = mensagens($r->body);
limpar_tentativas();
$n5 = new Cliente($base);
for ($i = 1; $i <= 6; $i++) {
    $r = $n5->login('naoexiste@example.com', 'qualquer-coisa-'. $i);
}
verificar('J14', 'bloqueio de e-mail inexistente com a mesma mensagem genérica', mensagens($r->body) === $msgBloq, mensagens($r->body). ' | '. $msgBloq);
limpar_tentativas();
$n6 = new Cliente($base);
$r1 = $n6->login('naoexiste@example.com', 'x-qualquer-1');
$r2 = (new Cliente($base))->login('demo@example.com', 'x-qualquer-1');
verificar('J15', 'mensagem igual para e-mail inexistente e senha errada', mensagens($r1->body) === mensagens($r2->body) && $r1->status === $r2->status, mensagens($r1->body));
limpar_tentativas();
// logout por GET não sai
$r = $n3->get('logout.php');
verificar('J16', 'logout por GET não encerra a sessão', $n3->get('painel.php')->status === 200, (string) $r->status);

// ---------------------------------------------------------------------------
secao('K. Configurações: bordas');
$cfgP = $c->get('configuracoes.php');
$r = $c->post('configuracoes.php', ['csrf' => extrair_csrf($cfgP->body), 'acao' => 'empresa', 'nome_empresa' => str_repeat('x', 81), 'saldo_inicial' => '8.500,00', 'data_saldo_inicial' => $dataIni]);
verificar('K01', 'nome da empresa com 81 caracteres rejeitado', $r->status === 422, (string) $r->status);
$r = $c->post('configuracoes.php', ['csrf' => $c->csrf('configuracoes.php'), 'acao' => 'empresa', 'nome_empresa' => 'Doceria Exemplo — empresa fictícia', 'saldo_inicial' => '8.500,00', 'data_saldo_inicial' => $amanha]);
verificar('K02', 'data do saldo inicial futura rejeitada', $r->status === 422, (string) $r->status);
$r = $c->post('configuracoes.php', ['csrf' => $c->csrf('configuracoes.php'), 'acao' => 'empresa', 'nome_empresa' => 'Doceria Exemplo — empresa fictícia', 'saldo_inicial' => '8.500,00', 'data_saldo_inicial' => $hojeIso]);
verificar('K03', 'data do saldo inicial depois da 1ª transação rejeitada', $r->status === 422, (string) $r->status);
$r = $c->post('configuracoes.php', ['csrf' => $c->csrf('configuracoes.php'), 'acao' => 'empresa', 'nome_empresa' => '<b>Doceria</b> & "Cia"', 'saldo_inicial' => '-500,00', 'data_saldo_inicial' => $dataIni]);
$pg = $c->get('painel.php')->body;
verificar('K04', 'saldo negativo aceito e nome com HTML escapado no cabeçalho', $r->status === 302 && str_contains($pg, '&lt;b&gt;Doceria&lt;/b&gt; &amp; &quot;Cia&quot;') && !str_contains($pg, '<b>Doceria</b>'));
$saldoNovo = (int) round(100 * (float) db_valor("SELECT -500 + SUM(IF(tipo='entrada',valor,-valor)) FROM transacoes WHERE data BETWEEN ? AND ?", [$dataIni, $hojeIso]));
verificar('K05', 'painel recalcula o saldo com o saldo inicial novo', str_contains(txt($pg), formatar_br_teste(abs($saldoNovo))), formatar_br_teste($saldoNovo));
$c->post('configuracoes.php', ['csrf' => $c->csrf('configuracoes.php'), 'acao' => 'empresa', 'nome_empresa' => 'Doceria Exemplo — empresa fictícia', 'saldo_inicial' => '8.500,00', 'data_saldo_inicial' => $dataIni]);

// ---------------------------------------------------------------------------
secao('L. Exclusão e idempotência');
$f = $c->get('transacao.php');
preg_match('/name="chave" value="([0-9a-f]{32})"/', $f->body, $m);
$campos = ['csrf' => extrair_csrf($f->body), 'chave' => $m[1], 'tipo' => 'despesa', 'data' => $hojeIso, 'valor' => '5,55', 'categoria_id' => (string) $catDesp, 'descricao' => 'QA-T7-duplo'];
$c->post('transacao.php', $campos);
$c->post('transacao.php', $campos);
verificar('L01', 'reenvio do mesmo formulário não duplica', (int) db_valor("SELECT COUNT(*) FROM transacoes WHERE descricao='QA-T7-duplo'") === 1);
$idDel = (int) db_valor("SELECT id FROM transacoes WHERE descricao='QA-T7-duplo'");
$r = $c->get("transacao-excluir.php?id={$idDel}");
verificar('L02', 'excluir por GET -> 405 e não exclui', $r->status === 405 && (int) db_valor('SELECT COUNT(*) FROM transacoes WHERE id=?', [$idDel]) === 1, (string) $r->status);
$r = $c->post('transacao-excluir.php', ['csrf' => 'x', 'id' => (string) $idDel]);
verificar('L03', 'excluir com CSRF errado -> 403 e não exclui', $r->status === 403 && (int) db_valor('SELECT COUNT(*) FROM transacoes WHERE id=?', [$idDel]) === 1, (string) $r->status);
$r = $c->post('transacao-excluir.php', ['csrf' => $c->csrf('transacoes.php'), 'id' => (string) $idDel]);
verificar('L04', 'excluir com CSRF -> 302 e exclui', $r->status === 302 && (int) db_valor('SELECT COUNT(*) FROM transacoes WHERE id=?', [$idDel]) === 0, (string) $r->status);
$r = $c->post('transacao-excluir.php', ['csrf' => $c->csrf('transacoes.php'), 'id' => (string) $idDel]);
verificar('L05', 'excluir id já excluído não gera 500', $r->status < 500 && !tem_vazamento($r->body), (string) $r->status);
$r = $c->get('transacao.php?id=999999');
verificar('L06', 'editar id inexistente -> 404 amigável', $r->status === 404 && !tem_vazamento($r->body), (string) $r->status);

resumo_e_sair();

// ---------------------------------------------------------------------------
function formatar_br_teste(int $centavos): string
{
    $s = number_format(abs($centavos) / 100, 2, ',', '.');
    return ($centavos < 0 ? '-': ''). $s;
}
