<?php

/**
 * Variáveis: $f (filtro), $totais, $linhas, $totalPaginas, $categorias,
 * $categoriaNome, $existeAlguma. Protótipo: transacoes.html.
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

$hoje = hoje()->format('Y-m-d');
$query = filtro_para_query($f);
$voltar = url_interna('transacoes.php', filtro_para_query($f, true));
$resultado = $totais['entradas'] - $totais['despesas'];
$descricaoTipo = ['todos' => 'todos os tipos', 'entrada' => 'só entradas', 'despesa' => 'só despesas'][$f['tipo']];
$aplicados = 'Mostrando: de ' . formatar_data_br($f['de']) . ' a ' . formatar_data_br($f['ate']) . ' · ' . $descricaoTipo
    . ' · ' . ($f['categoria'] !== null ? 'categoria ' . $categoriaNome : 'todas as categorias')
    . ($f['q'] !== '' ? ' · busca: “' . $f['q'] . '”' : '');
?>
        <div class="cabecalho-pagina">
            <div>
                <h1>Transações</h1>
                <p class="cabecalho-pagina-contexto">Tudo o que entrou e saiu do caixa.</p>
            </div>
            <div class="acoes">
                <a class="botao botao--primario" href="<?= e(url_interna('transacao.php', ['voltar' => $voltar])) ?>">Nova transação</a>
            </div>
        </div>

        <form class="cartao filtros" method="get" action="transacoes.php" id="filtro-transacoes" role="search" aria-labelledby="titulo-filtros">
            <h2 class="sr-only" id="titulo-filtros">Filtrar transações</h2>
            <?= html_atalhos_periodo('transacoes.php', $f) ?>
            <div class="filtros-campos">
                <div class="campo">
                    <label for="de">De</label>
                    <input type="date" id="de" name="de" value="<?= e($f['de']) ?>" max="<?= e($hoje) ?>">
                </div>
                <div class="campo">
                    <label for="ate">Até</label>
                    <input type="date" id="ate" name="ate" value="<?= e($f['ate']) ?>" max="<?= e($hoje) ?>">
                </div>
                <div class="campo">
                    <label for="tipo">Tipo</label>
                    <select id="tipo" name="tipo">
<?php foreach (['todos' => 'Todos', 'entrada' => 'Entradas', 'despesa' => 'Despesas'] as $valor => $rotulo): ?>
                        <option value="<?= e($valor) ?>"<?= $f['tipo'] === $valor ? ' selected' : '' ?>><?= e($rotulo) ?></option>
<?php endforeach; ?>
                    </select>
                </div>
                <div class="campo">
                    <label for="categoria">Categoria</label>
                    <select id="categoria" name="categoria">
                        <option value=""<?= $f['categoria'] === null ? ' selected' : '' ?>>Todas</option>
                        <?= html_opcoes_categorias($categorias, $f['categoria']) ?>
                    </select>
                </div>
                <div class="campo campo--largo">
                    <label for="q">Buscar na descrição</label>
                    <input type="search" id="q" name="q" maxlength="<?= BUSCA_MAX ?>" value="<?= e($f['q']) ?>" aria-describedby="ajuda-q">
                    <p class="ajuda" id="ajuda-q">Digite parte do texto. Exemplo: aluguel</p>
                </div>
            </div>
            <div class="formulario-acoes">
                <button type="submit" class="botao botao--primario">Filtrar</button>
                <a class="botao" href="transacoes.php">Limpar filtros</a>
            </div>
        </form>

        <p class="filtros-aplicados" id="filtros-aplicados"><?= e($aplicados) ?></p>

        <dl class="totais-filtro" id="totais-filtro" aria-label="Totais do filtro">
            <div><dt>Transações</dt><dd><?= e($totais['quantidade']) ?></dd></div>
            <div><dt>Entradas</dt><dd class="valor--entrada"><?= e(formatar_reais($totais['entradas'])) ?></dd></div>
            <div><dt>Despesas</dt><dd class="valor--despesa"><?= e(formatar_reais($totais['despesas'])) ?></dd></div>
            <div><dt>Resultado</dt><dd<?= $resultado < 0 ? ' class="valor-negativo"' : '' ?>><?= e(formatar_resultado($resultado)) ?></dd></div>
        </dl>

<?php if ($linhas === [] && !$existeAlguma): ?>
        <div class="estado" id="estado-vazio">
            <p class="estado-titulo">Nenhuma transação lançada ainda</p>
            <p>Comece lançando o que entrou ou saiu do caixa hoje.</p>
            <div class="acoes"><a class="botao botao--primario" href="transacao.php">Nova transação</a></div>
        </div>
<?php elseif ($linhas === []): ?>
        <div class="estado" id="estado-sem-resultados">
            <p class="estado-titulo">Nenhuma transação encontrada para os filtros escolhidos</p>
            <p>Tente outro período, outra categoria ou uma palavra diferente na busca.</p>
            <div class="acoes"><a class="botao" href="transacoes.php">Limpar filtros</a></div>
        </div>
<?php else: ?>
        <div class="tabela-rolagem">
            <table class="tabela tabela-responsiva" id="tabela-transacoes">
                <caption class="sr-only">Transações de <?= e(formatar_data_br($f['de'])) ?> a <?= e(formatar_data_br($f['ate'])) ?>, página <?= e($f['pagina']) ?> de <?= e($totalPaginas) ?></caption>
                <thead>
                    <tr>
                        <th scope="col">Data</th>
                        <th scope="col">Descrição</th>
                        <th scope="col">Categoria</th>
                        <th scope="col">Tipo</th>
                        <th scope="col" class="col-numero">Valor</th>
                        <th scope="col" class="col-acoes"><span class="sr-only">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
<?php foreach ($linhas as $t): ?>
<?php $dataBr = formatar_data_br($t['data']); ?>
                    <tr>
                        <td data-rotulo="Data" class="numero"><?= e($dataBr) ?></td>
                        <td class="col-descricao descricao-transacao"><?= $t['descricao'] !== '' ? e($t['descricao']) : '<span class="texto-secundario">Sem descrição</span>' ?></td>
                        <td data-rotulo="Categoria"><?= e($t['categoria_nome'] . ($t['categoria_ativa'] ? '' : ' (inativa)')) ?></td>
                        <td data-rotulo="Tipo"><span class="etiqueta etiqueta--<?= e($t['tipo']) ?>"><?= e(rotulo_tipo($t['tipo'])) ?></span></td>
                        <td class="col-numero"><span class="valor <?= classe_valor($t['tipo']) ?>"><?= e(formatar_valor_transacao($t['valor'], $t['tipo'])) ?></span></td>
                        <td class="col-acoes"><a class="botao botao--pequeno" href="<?= e(url_interna('transacao.php', ['id' => $t['id'], 'voltar' => $voltar])) ?>">Editar<span class="sr-only">: <?= e(($t['descricao'] !== '' ? $t['descricao'] : $t['categoria_nome']) . ', ' . $dataBr) ?></span></a></td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?= html_paginacao('transacoes.php', $query, $f['pagina'], $totalPaginas, $totais['quantidade'], 'Paginação das transações') ?>
<?php endif; ?>
