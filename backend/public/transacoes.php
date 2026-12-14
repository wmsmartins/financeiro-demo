<?php

declare(strict_types=1);

require __DIR__ . '/_raiz.php';
require APP_RAIZ . '/src/bootstrap.php';

exigir_metodo(['GET', 'HEAD']);
exigir_login();

['filtro' => $f, 'avisos' => $avisos] = filtro_da_requisicao($_GET);

$porPagina = (int) config('lista.por_pagina');
$totais = transacoes_totais_filtro($f);
$totalPaginas = max(1, intdiv($totais['quantidade'] + $porPagina - 1, $porPagina));
if ($f['pagina'] > $totalPaginas) {
    $f['pagina'] = $totalPaginas;
}
$linhas = transacoes_listar($f, $porPagina, ($f['pagina'] - 1) * $porPagina);

$mensagem = flash_obter();
if ($mensagem === null && $avisos !== []) {
    $mensagem = ['tipo' => 'atencao', 'texto' => $avisos];
}

render('transacoes', [
    'titulo'        => 'Transações',
    'menu_ativo'    => 'transacoes',
    'mensagem'      => $mensagem,
    'f'             => $f,
    'totais'        => $totais,
    'linhas'        => $linhas,
    'totalPaginas'  => $totalPaginas,
    'categorias'    => categorias_para_select(false),
    'categoriaNome' => $f['categoria'] !== null ? (categorias_buscar($f['categoria'])['nome'] ?? '') : '',
    'existeAlguma'  => $totais['quantidade'] > 0 || transacoes_existe_alguma(),
]);
