<?php

/*
 * Fragmentos de HTML repetidos nas views, com a marcação dos protótipos da
 * T2. Toda saída de dado passa por e().
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

/**
 * <optgroup data-tipo> de categorias (decisão de produto).
 *
 * @param array{entrada: list<array{id: int, nome: string, ativa: bool}>, despesa: list<array{id: int, nome: string, ativa: bool}>} $grupos
 */
function html_opcoes_categorias(array $grupos, ?int $selecionada): string
{
    $html = '';
    foreach (['entrada' => 'Entradas', 'despesa' => 'Despesas'] as $tipo => $rotulo) {
        if ($grupos[$tipo] === []) {
            continue;
        }
        $html .= '<optgroup label="'. e($rotulo). '" data-tipo="'. e($tipo). '">';
        foreach ($grupos[$tipo] as $c) {
            $html .= '<option value="'. e($c['id']). '"'. ($c['id'] === $selecionada ? ' selected': ''). '>'
. e($c['nome']. ($c['ativa'] ? '': ' (inativa)')). '</option>';
        }
        $html .= '</optgroup>';
    }
    return $html;
}

/**
 * Atalhos de período: datas calculadas no servidor em data-de/data-ate
 * e também no href (funciona sem JavaScript).
 *
 * @param array{de: string, ate: string} $atual
 */
function html_atalhos_periodo(string $pagina, array $atual): string
{
    $html = '<ul class="atalhos-periodo" aria-label="Período rápido">'
. '<li class="atalhos-periodo-rotulo" aria-hidden="true">Período rápido:</li>';
    foreach (atalhos_periodo() as $chave => $a) {
        $atualAttr = $a['de'] === $atual['de'] && $a['ate'] === $atual['ate'] ? ' aria-current="true"': '';
        $html .= '<li><a class="atalho" data-periodo="'. e($chave). '" data-de="'. e($a['de']). '" data-ate="'. e($a['ate'])
. '" href="'. e(url_interna($pagina, ['de' => $a['de'], 'ate' => $a['ate']])). '"'. $atualAttr. '>'
. e($a['rotulo']). '</a></li>';
    }
    return $html. '</ul>';
}

/**
 * aria-describedby/aria-invalid de um campo, ligando a mensagem de erro e a
 * ajuda (como em transacao-editar.html).
 *
 * @param array<string, string> $erros
 */
function attr_campo(string $campo, array $erros, ?string $ajudaId = null): string
{
    $ids = [];
    if (isset($erros[$campo])) {
        $ids[] = 'erro-'. $campo;
    }
    if ($ajudaId !== null) {
        $ids[] = $ajudaId;
    }
    $attr = $ids === [] ? '': ' aria-describedby="'. e(implode(' ', $ids)). '"';
    return $attr. (isset($erros[$campo]) ? ' aria-invalid="true"': '');
}

/**
 * @param array<string, string> $erros
 */
function html_erro_campo(string $campo, array $erros): string
{
    return isset($erros[$campo])
        ? '<p class="erro-campo" id="erro-'. e($campo). '">'. e($erros[$campo]). '</p>'
: '';
}

function primeira_minuscula(string $texto): string
{
    return mb_strtolower(mb_substr($texto, 0, 1, 'UTF-8'), 'UTF-8'). mb_substr($texto, 1, null, 'UTF-8');
}

/**
 * Resumo de erros no topo do formulário, com link para cada campo.
 *
 * @param array<string, string> $erros    campo => mensagem
 * @param array<string, string> $rotulos  campo => rótulo
 * @param array<string, string> $ancoras  campo => id do elemento (padrão: o campo)
 */
function html_resumo_erros(string $inicio, array $erros, array $rotulos, array $ancoras = []): string
{
    if ($erros === []) {
        return '';
    }
    $n = count($erros);
    $titulo = $inicio. ' Corrija '. $n. ($n === 1 ? ' campo:': ' campos:');
    $html = '<div class="resumo-erros" id="resumo-erros" role="alert" tabindex="-1" aria-labelledby="titulo-resumo-erros">'
. '<h2 id="titulo-resumo-erros">'. e($titulo). '</h2><ul>';
    foreach ($erros as $campo => $msg) {
        $ancora = $ancoras[$campo] ?? $campo;
        $rotulo = $rotulos[$campo] ?? '';
        $texto = $rotulo === '' ? $msg: $rotulo. ': '. primeira_minuscula($msg);
        $html .= '<li><a href="#'. e($ancora). '">'. e($texto). '</a></li>';
    }
    return $html. '</ul></div>';
}

/**
 * Paginação (protótipo transacoes.html): Anterior, 1, vizinhas, última,
 * Próxima, com reticências.
 *
 * @param array<string, string|int> $query parâmetros sem "pagina"
 */
function html_paginacao(string $pagina, array $query, int $atual, int $total, int $quantidade, string $rotulo): string
{
    $link = static fn (int $p): string => e(url_interna($pagina, $p > 1 ? $query + ['pagina' => $p]: $query));
    $html = '<nav class="paginacao" aria-label="'. e($rotulo). '"><ul>';
    $html .= $atual > 1
        ? '<li><a href="'. $link($atual - 1). '" rel="prev">Anterior</a></li>'
: '<li><span class="paginacao-desabilitado">Anterior</span></li>';
    $mostrar = array_unique(array_filter([1, $atual - 1, $atual, $atual + 1, $total], static fn (int $p): bool => $p >= 1 && $p <= $total));
    sort($mostrar);
    $anterior = 0;
    foreach ($mostrar as $p) {
        if ($p - $anterior > 1) {
            $html .= '<li aria-hidden="true">…</li>';
        }
        $html .= $p === $atual
            ? '<li><span aria-current="page"><span class="sr-only">Página </span>'. $p. '</span></li>'
: '<li><a href="'. $link($p). '"><span class="sr-only">Página </span>'. $p. '</a></li>';
        $anterior = $p;
    }
    $html .= $atual < $total
        ? '<li><a href="'. $link($atual + 1). '" rel="next">Próxima</a></li>'
: '<li><span class="paginacao-desabilitado">Próxima</span></li>';
    $html .= '</ul><p class="paginacao-resumo">Página '. $atual. ' de '. $total. ' · '
. $quantidade. ($quantidade === 1 ? ' transação': ' transações'). '</p></nav>';
    return $html;
}

/**
 * Classe CSS do valor (entrada/despesa).
 */
function classe_valor(string $tipo): string
{
    return $tipo === 'despesa' ? 'valor--despesa': 'valor--entrada';
}

function rotulo_tipo(string $tipo): string
{
    return $tipo === 'despesa' ? 'Despesa': 'Entrada';
}
