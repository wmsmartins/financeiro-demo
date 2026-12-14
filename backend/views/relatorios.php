<?php

/**
 * Variáveis: $f, $porTipo, $totais, $categorias, $categoriaNome, $empresa,
 * $geradoEm. Protótipo: relatorios.html.
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

$hoje = hoje()->format('Y-m-d');
$periodo = 'de ' . formatar_data_br($f['de']) . ' a ' . formatar_data_br($f['ate']);
$escopo = $f['categoria'] !== null ? 'categoria ' . $categoriaNome : 'todas as categorias';
$queryCsv = ['de' => $f['de'], 'ate' => $f['ate']] + ($f['categoria'] !== null ? ['categoria' => $f['categoria']] : []);
$resultado = $totais['entrada'] - $totais['despesa'];
$secoes = [
    'entrada' => ['id' => 'titulo-rel-entradas', 'titulo' => 'Entradas por categoria', 'pct' => '% das entradas', 'vazio' => 'Nenhuma entrada no período.'],
    'despesa' => ['id' => 'titulo-rel-despesas', 'titulo' => 'Despesas por categoria', 'pct' => '% das despesas', 'vazio' => 'Nenhuma despesa no período.'],
];
$temInativa = false;
?>
        <div class="cabecalho-impressao">
            <strong><?= e($empresa) ?></strong><br>
            Relatório financeiro <?= e($periodo) ?> · <?= e($escopo) ?><br>
            Gerado em <?= e(formatar_data_hora_br($geradoEm)) ?>
        </div>

        <div class="cabecalho-pagina">
            <div>
                <h1>Relatórios</h1>
                <p class="cabecalho-pagina-contexto">Totais do período e de cada categoria.</p>
            </div>
            <div class="acoes">
                <a class="botao" id="exportar-csv" href="<?= e(url_interna('relatorio-csv.php', $queryCsv)) ?>">Exportar CSV<span class="sr-only"> (planilha) do período escolhido</span></a>
                <button type="button" class="botao" data-imprimir hidden>Imprimir</button>
            </div>
        </div>

        <form class="cartao filtros" method="get" action="relatorios.php" id="filtro-relatorio" aria-labelledby="titulo-filtro-relatorio">
            <h2 class="sr-only" id="titulo-filtro-relatorio">Período do relatório</h2>
            <?= html_atalhos_periodo('relatorios.php', $f) ?>
            <div class="filtros-campos">
                <div class="campo">
                    <label for="de">De</label>
                    <input type="date" id="de" name="de" value="<?= e($f['de']) ?>" max="<?= e($hoje) ?>">
                </div>
                <div class="campo">
                    <label for="ate">Até</label>
                    <input type="date" id="ate" name="ate" value="<?= e($f['ate']) ?>" max="<?= e($hoje) ?>">
                </div>
                <div class="campo campo--largo">
                    <label for="categoria">Categoria</label>
                    <select id="categoria" name="categoria">
                        <option value=""<?= $f['categoria'] === null ? ' selected' : '' ?>>Todas</option>
                        <?= html_opcoes_categorias($categorias, $f['categoria']) ?>
                    </select>
                </div>
            </div>
            <div class="formulario-acoes">
                <button type="submit" class="botao botao--primario">Ver relatório</button>
            </div>
            <p class="dica-impressao">Para guardar em PDF: use Imprimir (ou Ctrl+P) e escolha “Salvar como PDF”. O CSV abre no Excel e no Google Planilhas.</p>
        </form>

        <p class="filtros-aplicados">Período: <?= e($periodo) ?> · <?= e($escopo) ?></p>

        <ul class="indicadores indicadores--3" id="totais-relatorio">
            <li class="indicador indicador--entrada">
                <h2 class="indicador-rotulo">Entradas no período</h2>
                <p class="indicador-valor"><?= e(formatar_reais($totais['entrada'])) ?></p>
            </li>
            <li class="indicador indicador--despesa">
                <h2 class="indicador-rotulo">Despesas no período</h2>
                <p class="indicador-valor"><?= e(formatar_reais($totais['despesa'])) ?></p>
            </li>
            <li class="indicador indicador--resultado">
                <h2 class="indicador-rotulo">Resultado no período</h2>
                <p class="indicador-valor<?= $resultado < 0 ? ' valor-negativo' : '' ?>"><?= e(formatar_resultado($resultado)) ?></p>
                <p class="indicador-apoio">Entradas menos despesas</p>
            </li>
        </ul>
<?php foreach ($secoes as $tipo => $s): ?>

        <section class="cartao secao" aria-labelledby="<?= e($s['id']) ?>">
            <h2 id="<?= e($s['id']) ?>"><?= e($s['titulo']) ?></h2>
<?php if ($porTipo[$tipo] === []): ?>
            <p class="texto-secundario"><?= e($s['vazio']) ?></p>
<?php else: ?>
            <div class="tabela-rolagem">
                <table class="tabela">
                    <thead>
                        <tr><th scope="col">Categoria</th><th scope="col" class="col-numero">Total</th><th scope="col" class="col-numero"><?= e($s['pct']) ?></th></tr>
                    </thead>
                    <tbody>
<?php foreach ($porTipo[$tipo] as $l): ?>
<?php $temInativa = $temInativa || !$l['ativa']; ?>
                        <tr><th scope="row"><?= e($l['nome'] . ($l['ativa'] ? '' : ' (inativa)')) ?></th><td class="col-numero"><?= e(formatar_reais($l['total'])) ?></td><td class="col-numero"><?= e(formatar_participacao($l['total'], $totais[$tipo])) ?></td></tr>
<?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr><th scope="row">Total</th><td class="col-numero"><?= e(formatar_reais($totais[$tipo])) ?></td><td class="col-numero">100%</td></tr>
                    </tfoot>
                </table>
            </div>
<?php endif; ?>
        </section>
<?php endforeach; ?>
        <p class="grafico-nota"><?= $temInativa ? 'Categoria inativa continua no relatório para não esconder lançamentos antigos. ' : '' ?>Percentuais arredondados para uma casa decimal.</p>
