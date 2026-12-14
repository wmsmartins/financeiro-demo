<?php

declare(strict_types=1);

require __DIR__. '/_raiz.php';
require APP_RAIZ. '/src/bootstrap.php';

exigir_metodo(['GET', 'HEAD']);
exigir_login();

// Relatórios usam período e categoria; tipo, busca e página não se aplicam.
['filtro' => $f, 'avisos' => $avisos] = filtro_da_requisicao(array_intersect_key($_GET, array_flip(['de', 'ate', 'categoria'])));

$linhas = transacoes_totais_por_categoria($f['de'], $f['ate'], $f['categoria']);
$porTipo = ['entrada' => [], 'despesa' => []];
$totais = ['entrada' => 0, 'despesa' => 0];
foreach ($linhas as $l) {
    $porTipo[$l['tipo']][] = $l;
    $totais[$l['tipo']] += $l['total'];
}

$mensagem = flash_obter();
if ($mensagem === null && $avisos !== []) {
    $mensagem = ['tipo' => 'atencao', 'texto' => $avisos];
}

render('relatorios', [
    'titulo'        => 'Relatórios',
    'menu_ativo'    => 'relatorios',
    'classe_pagina' => 'interna',
    'mensagem'      => $mensagem,
    'f'             => $f,
    'porTipo'       => $porTipo,
    'totais'        => $totais,
    'categorias'    => categorias_para_select(false),
    'categoriaNome' => $f['categoria'] !== null ? (categorias_buscar($f['categoria'])['nome'] ?? ''): '',
    'empresa'       => configuracoes_obter()['nome_empresa'],
    'geradoEm'      => new DateTimeImmutable('now'),
]);
