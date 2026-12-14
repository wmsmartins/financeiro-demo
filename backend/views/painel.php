<?php

/** Variáveis: $p (painel_dados()). Protótipo: painel.html. */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

$hojeBr = $p['hoje']->format('d/m/Y');
$inicioBr = $p['inicio_mes']->format('d/m/Y');
$mesExtenso = mes_por_extenso($p['hoje']);
$primeiroFluxo = new DateTimeImmutable($p['fluxo'][0]['mes'] . '-01');
$temFluxo = array_filter($p['fluxo'], static fn (array $m): bool => $m['entradas_centavos'] > 0 || $m['despesas_centavos'] > 0) !== [];
$classeResultado = $p['resultado_mes'] < 0 ? ' valor-negativo' : '';
$classeSaldo = $p['saldo'] < 0 ? ' valor-negativo' : '';
?>
        <div class="cabecalho-pagina">
            <div>
                <h1>Painel</h1>
                <p class="cabecalho-pagina-contexto">Situação em <?= e($hojeBr) ?></p>
            </div>
            <div class="acoes">
                <a class="botao botao--primario" href="transacao.php">Nova transação</a>
            </div>
        </div>

        <section aria-labelledby="titulo-resumo">
            <h2 class="sr-only" id="titulo-resumo">Resumo de <?= e($mesExtenso) ?></h2>
            <ul class="indicadores">
                <li class="indicador indicador--saldo" id="indicador-saldo">
                    <h3 class="indicador-rotulo">Saldo atual</h3>
                    <p class="indicador-valor<?= $classeSaldo ?>"><?= e(formatar_saldo($p['saldo'])) ?></p>
                    <p class="indicador-apoio">Saldo inicial mais tudo o que entrou, menos tudo o que saiu.</p>
                    <p class="indicador-referencia">Até <?= e($hojeBr) ?></p>
                </li>
                <li class="indicador indicador--entrada" id="indicador-entradas">
                    <h3 class="indicador-rotulo">Entradas do mês</h3>
                    <p class="indicador-valor"><?= e(formatar_reais($p['entradas_mes'])) ?></p>
                    <p class="indicador-apoio">Entradas de <?= e($mesExtenso) ?></p>
                    <p class="indicador-referencia">De <?= e($inicioBr) ?> a <?= e($hojeBr) ?></p>
                </li>
                <li class="indicador indicador--despesa" id="indicador-despesas">
                    <h3 class="indicador-rotulo">Despesas do mês</h3>
                    <p class="indicador-valor"><?= e(formatar_reais($p['despesas_mes'])) ?></p>
                    <p class="indicador-apoio">Despesas de <?= e($mesExtenso) ?></p>
                    <p class="indicador-referencia">De <?= e($inicioBr) ?> a <?= e($hojeBr) ?></p>
                </li>
                <li class="indicador indicador--resultado" id="indicador-resultado">
                    <h3 class="indicador-rotulo">Resultado do mês</h3>
                    <p class="indicador-valor<?= $classeResultado ?>"><?= e(formatar_resultado($p['resultado_mes'])) ?></p>
                    <p class="indicador-apoio">Entradas menos despesas no mês</p>
                    <p class="indicador-referencia">De <?= e($inicioBr) ?> a <?= e($hojeBr) ?></p>
                </li>
            </ul>
        </section>

        <section class="cartao" aria-labelledby="titulo-fluxo">
            <div class="cartao-cabecalho">
                <h2 id="titulo-fluxo">Entradas e despesas — últimos 12 meses</h2>
                <span class="texto-secundario texto-pequeno"><?= e(mes_por_extenso($primeiroFluxo)) ?> a <?= e($mesExtenso) ?></span>
            </div>
            <ul class="grafico-legenda" aria-hidden="true">
                <li><span class="grafico-legenda-marca grafico-legenda-marca--entrada"></span>Entradas (1ª barra)</li>
                <li><span class="grafico-legenda-marca grafico-legenda-marca--despesa"></span>Despesas (2ª barra)</li>
            </ul>
            <script type="application/json" id="dados-fluxo"><?= json_para_script(['meses' => $p['fluxo']]) ?></script>
            <div id="grafico-fluxo" class="grafico-area" data-estado="sem-js" role="region" aria-labelledby="titulo-fluxo" tabindex="0">
<?php if ($temFluxo): ?>
                <p class="grafico-aviso">O gráfico não pôde ser exibido. Os mesmos valores estão em “Ver valores em tabela”, logo abaixo.</p>
<?php else: ?>
                <p class="grafico-aviso">Ainda não há lançamentos nos últimos 12 meses.</p>
<?php endif; ?>
            </div>
            <p class="grafico-nota"><?= e(mb_strtoupper(mb_substr($mesExtenso, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($mesExtenso, 1, null, 'UTF-8')) ?> mostra só os lançamentos até hoje (<?= e($hojeBr) ?>).</p>
            <details class="tabela-equivalente" id="tabela-fluxo">
                <summary>Ver valores em tabela</summary>
                <div class="tabela-rolagem">
                    <table class="tabela">
                        <caption>Entradas e despesas por mês, em reais</caption>
                        <thead>
                            <tr><th scope="col">Mês</th><th scope="col" class="col-numero">Entradas</th><th scope="col" class="col-numero">Despesas</th></tr>
                        </thead>
                        <tbody>
<?php foreach ($p['fluxo'] as $m): ?>
                        <tr><th scope="row"><?= e($m['rotulo']) ?></th><td class="col-numero"><?= e(formatar_reais($m['entradas_centavos'])) ?></td><td class="col-numero"><?= e(formatar_reais($m['despesas_centavos'])) ?></td></tr>
<?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </details>
        </section>

        <section class="cartao secao" aria-labelledby="titulo-ultimas">
            <div class="cartao-cabecalho">
                <h2 id="titulo-ultimas">Últimas transações</h2>
                <a href="transacoes.php">Ver todas<span class="sr-only"> as transações</span></a>
            </div>
<?php if ($p['ultimas'] === []): ?>
            <div class="estado" id="estado-vazio">
                <p class="estado-titulo">Nenhuma transação lançada ainda</p>
                <p>Comece lançando o que entrou ou saiu do caixa hoje.</p>
                <div class="acoes"><a class="botao botao--primario" href="transacao.php">Nova transação</a></div>
            </div>
<?php else: ?>
            <ul class="lista-transacoes" id="ultimas-transacoes">
<?php foreach ($p['ultimas'] as $t): ?>
            <li>
                <a class="lista-transacoes-descricao" href="<?= e(url_interna('transacao.php', ['id' => $t['id']])) ?>"><?= e($t['descricao'] !== '' ? $t['descricao'] : $t['categoria_nome']) ?></a>
                <span class="lista-transacoes-detalhe"><?= e(formatar_data_br($t['data'])) ?> · <?= e($t['categoria_nome']) ?> · <?= e(rotulo_tipo($t['tipo'])) ?></span>
                <span class="valor <?= classe_valor($t['tipo']) ?>"><?= e(formatar_valor_transacao($t['valor'], $t['tipo'])) ?></span>
            </li>
<?php endforeach; ?>
            </ul>
<?php endif; ?>
        </section>
