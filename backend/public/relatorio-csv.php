<?php

/*
 * Exportação CSV. Exige login (GET aceito porque não altera
 * estado). Mesmos filtros do relatório: de, ate, categoria.
 */

declare(strict_types=1);

require __DIR__. '/_raiz.php';
require APP_RAIZ. '/src/bootstrap.php';
require APP_RAIZ. '/src/csv.php';

exigir_metodo(['GET']);
exigir_login();

$entrada = array_intersect_key($_GET, array_flip(['de', 'ate', 'categoria']));
['filtro' => $f, 'avisos' => $avisos] = filtro_da_requisicao($entrada);
$voltarQuery = ['de' => $f['de'], 'ate' => $f['ate']] + ($f['categoria'] !== null ? ['categoria' => $f['categoria']]: []);

if ($avisos !== []) {
    flash_definir('atencao', implode(' ', $avisos). ' Nada foi exportado; confira o período e exporte de novo.');
    redirecionar('relatorios.php', $voltarQuery);
}

$maximo = (int) config('csv.max_linhas');
$quantidade = transacoes_contar_exportacao($f['de'], $f['ate'], $f['categoria']);
if ($quantidade > $maximo) {
    $maximoBr = strrev(implode('.', str_split(strrev((string) $maximo), 3)));
    flash_definir('atencao', 'O período tem mais de '. $maximoBr. ' transações. Escolha um período menor para exportar.');
    redirecionar('relatorios.php', $voltarQuery);
}

// O nome do arquivo usa só as datas já validadas (AAAA-MM-DD).
$arquivo = 'transacoes_'. $f['de']. '_a_'. $f['ate']. '.csv';

while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="'. $arquivo. '"');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

echo CSV_BOM, csv_cabecalho();
foreach (transacoes_para_exportar($f['de'], $f['ate'], $f['categoria']) as $t) {
    echo csv_linha_transacao($t);
}
