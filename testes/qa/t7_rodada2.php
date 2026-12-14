<?php

/*
 * financeiro-demo | QA T7 rodada 2 (qa-tester) - reteste de D-T7-01 (dados) e D-T7-03.
 *
 * Grava pela TELA um lançamento real de 9.999.999.999,99 no banco DESCARTÁVEL
 * (o gráfico é conferido depois no Chrome por t7_rodada2_chrome.mjs) e confere o
 * percentual por categoria do relatório ("<0,1%" / ">99,9%" / "100%").
 *   QA_BASE_URL=http://127.0.0.1:8196 QA_DB_PORT=3396 php testes/qa/t7_rodada2.php
 * Dados só fictícios. A lib recusa a porta 3306.
 */

declare(strict_types=1);

require __DIR__ . '/lib.php';

$base = getenv('QA_BASE_URL') ?: 'http://127.0.0.1:8196';
$hoje = (new DateTimeImmutable('today', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
$ini = substr($hoje, 0, 8) . '01';

function txt2(string $h): string
{
    return (string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($h), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

limpar_tentativas();
$c = new Cliente($base);
verificar('R2-00', 'login demo', $c->login()->status === 302);

secao('D-T7-01 (dados): lançamento real de 9.999.999.999,99 pela tela');
$cat = (int) db_valor("SELECT id FROM categorias WHERE nome='Outras entradas'");
$f = $c->get('transacao.php');
preg_match('/name="chave" value="([0-9a-f]{32})"/', $f->body, $m);
$r = $c->post('transacao.php', ['csrf' => extrair_csrf($f->body), 'chave' => $m[1] ?? '', 'tipo' => 'entrada', 'data' => $hoje,
    'valor' => '9.999.999.999,99', 'categoria_id' => (string) $cat, 'descricao' => 'QA-T7-R2 valor máximo']);
verificar('R2-01', 'POST 302 e linha gravada com 9999999999.99', $r->status === 302
    && db_valor("SELECT valor FROM transacoes WHERE descricao='QA-T7-R2 valor máximo'") === '9999999999.99', (string) $r->status);
$p = $c->get('painel.php')->body;
preg_match('#<script type="application/json" id="dados-fluxo">(.*?)</script>#s', $p, $mm);
$json = json_decode($mm[1] ?? 'null', true);
$ult = is_array($json) ? end($json['meses']) : null;
verificar('R2-02', 'JSON do gráfico: entradas do mês = 9.999.999.999,99 + 9.848,20 em centavos', ($ult['entradas_centavos'] ?? 0) === 999999999999 + 984820, (string) ($ult['entradas_centavos'] ?? 'null'));

secao('D-T7-03: percentual por categoria');
/** Linhas da tabela por categoria: nome => [valor, percentual] (células reais do HTML). */
function linhas_rel(string $html): array
{
    preg_match_all('#<tr><th scope="row">(.*?)</th><td class="col-numero">(.*?)</td><td class="col-numero">(.*?)</td></tr>#s', $html, $m, PREG_SET_ORDER);
    $out = [];
    foreach ($m as $l) {
        $out[] = array_map(static fn ($x) => trim(html_entity_decode(strip_tags($x), ENT_QUOTES | ENT_HTML5, 'UTF-8')), [$l[1], $l[2], $l[3]]);
    }
    return $out;
}
function pct_de(array $linhas, string $nome): ?string
{
    foreach ($linhas as [$n, , $p]) {
        if ($n === $nome) {
            return $p;
        }
    }
    return null;
}
$linhas = linhas_rel($c->get("relatorios.php?de={$ini}&ate={$hoje}")->body);
verificar('R2-09', 'tabela por categoria lida (>= 5 linhas)', count($linhas) >= 5, (string) count($linhas));
verificar('R2-10', 'Outras entradas (quase tudo, mas não tudo) -> ">99,9%"', pct_de($linhas, 'Outras entradas') === '>99,9%', (string) pct_de($linhas, 'Outras entradas'));
verificar('R2-11', 'Encomendas (parte pequena, não nula) -> "<0,1%"', pct_de($linhas, 'Encomendas') === '<0,1%', (string) pct_de($linhas, 'Encomendas'));
$zeros = array_filter($linhas, static fn ($l) => $l[2] === '0%' && $l[1] !== 'R$ 0,00');
verificar('R2-12', 'nenhuma categoria com valor > 0 aparece como "0%"', $zeros === [], json_encode(array_values($zeros), JSON_UNESCAPED_UNICODE));
verificar('R2-13', 'linha Total continua "100%"', pct_de($linhas, 'Total') === '100%', (string) pct_de($linhas, 'Total'));
verificar('R2-14', 'despesas normais: Ingredientes 6.540,00 / 9.570,00 = 68,3%', pct_de($linhas, 'Ingredientes') === '68,3%', (string) pct_de($linhas, 'Ingredientes'));
$linhas2 = linhas_rel($c->get("relatorios.php?de={$ini}&ate={$hoje}&categoria={$cat}")->body);
verificar('R2-15', 'filtro só Outras entradas -> "100%" (não ">99,9%")', pct_de($linhas2, 'Outras entradas') === '100%', (string) pct_de($linhas2, 'Outras entradas'));
// CSV continua com o valor máximo exato
$csv = $c->get("relatorio-csv.php?de={$ini}&ate={$hoje}")->body;
verificar('R2-16', 'CSV traz 9999999999,99 sem notação científica', str_contains($csv, ';9999999999,99;9999999999,99'));

resumo_e_sair();
