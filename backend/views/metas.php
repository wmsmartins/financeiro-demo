<?php

/**
 * Variáveis: $mes (1º dia), $fim, $ehAtual, $temAnterior, $itens
 * (metas_do_mes), $erros ('limite-ID' => msg), $digitados (ID => texto),
 * $atencaoPct. Protótipo: metas.html.
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

$mesExtenso = mes_por_extenso($mes);
$anterior = $mes->modify('-1 month');
$proximo = $mes->modify('+1 month');
$periodo = $ehAtual
    ? 'Gastos de ' . $mes->format('d/m/Y') . ' até hoje (' . $fim->format('d/m/Y') . ').'
    : 'Gastos de ' . $mes->format('d/m/Y') . ' a ' . $fim->format('d/m/Y') . '.';
?>
        <div class="cabecalho-pagina">
            <div>
                <h1>Metas de gasto</h1>
                <p class="cabecalho-pagina-contexto">Um limite por mês para cada categoria de despesa. O mesmo limite vale para todos os meses.</p>
            </div>
        </div>

        <nav class="seletor-mes" aria-label="Escolher o mês">
<?php if ($temAnterior): ?>
            <a class="botao botao--pequeno" href="<?= e(url_interna('metas.php', ['mes' => $anterior->format('Y-m')])) ?>">‹ Mês anterior<span class="sr-only">: <?= e(mes_por_extenso($anterior)) ?></span></a>
<?php else: ?>
            <span class="botao botao--pequeno" aria-disabled="true">‹ Mês anterior</span>
<?php endif; ?>
            <p class="seletor-mes-atual" aria-current="date"><?= e($mesExtenso) ?></p>
<?php if ($ehAtual): ?>
            <span class="botao botao--pequeno" aria-disabled="true">Próximo mês ›</span>
<?php else: ?>
            <a class="botao botao--pequeno" href="<?= e(url_interna('metas.php', ['mes' => $proximo->format('Y-m')])) ?>">Próximo mês ›<span class="sr-only">: <?= e(mes_por_extenso($proximo)) ?></span></a>
<?php endif; ?>
        </nav>
        <p class="filtros-aplicados"><?= e($periodo) ?> “Atenção” a partir de <?= e($atencaoPct) ?>% do limite.</p>

<?php if ($itens === []): ?>
        <div class="estado">
            <p class="estado-titulo">Nenhuma categoria de despesa ativa</p>
            <p>Crie ou ative uma categoria de despesa para definir metas.</p>
            <div class="acoes"><a class="botao" href="categorias.php">Ir para Categorias</a></div>
        </div>
<?php else: ?>
        <form method="post" action="metas.php" id="form-metas" class="formulario" novalidate>
            <?= csrf_campo() ?>
            <input type="hidden" name="mes" value="<?= e($mes->format('Y-m')) ?>">
            <p class="ajuda" id="ajuda-limites">Exemplo: 1.500,00. Deixe o limite em branco para remover a meta da categoria.</p>
            <ul class="lista-metas">
<?php foreach ($itens as $m): ?>
<?php
    $campo = 'limite-' . $m['id'];
    $valorCampo = array_key_exists($m['id'], $digitados)
        ? $digitados[$m['id']]
        : ($m['limite'] === null ? '' : centavos_para_numero_br($m['limite']));
?>
                <li class="meta" data-estado="<?= e($m['estado']) ?>" id="meta-<?= e($m['id']) ?>">
                    <div class="meta-uso">
                        <div class="meta-cabecalho">
                            <h3 class="meta-nome" id="meta-nome-<?= e($m['id']) ?>"><?= e($m['nome']) ?></h3>
                            <span class="estado-meta estado-meta--<?= e($m['estado']) ?>"><?= e(ESTADO_META_TEXTO[$m['estado']]) ?></span>
                        </div>
<?php if ($m['limite'] !== null): ?>
                        <progress class="meta-barra" max="100" value="<?= e($m['barra']) ?>" aria-hidden="true"><?= e($m['texto_pct']) ?></progress>
                        <p><strong><?= e(formatar_reais($m['gasto'])) ?></strong> de <?= e(formatar_reais($m['limite'])) ?> (<?= e($m['texto_pct']) ?>)</p>
<?php else: ?>
                        <p>Gasto em <?= e($mesExtenso) ?>: <strong><?= e(formatar_reais($m['gasto'])) ?></strong></p>
<?php endif; ?>
                    </div>
                    <div class="meta-limite campo">
                        <label for="<?= e($campo) ?>">Limite mensal em reais<span class="sr-only"> para <?= e($m['nome']) ?></span></label>
                        <div class="campo-dinheiro">
                            <span class="campo-dinheiro-prefixo" aria-hidden="true">R$</span>
                            <input type="text" id="<?= e($campo) ?>" name="limite[<?= e($m['id']) ?>]" inputmode="decimal" autocomplete="off" maxlength="20" data-valor value="<?= e($valorCampo) ?>"<?= attr_campo($campo, $erros, 'ajuda-limites') ?>>
                        </div>
                        <?= html_erro_campo($campo, $erros) ?>
                    </div>
                </li>
<?php endforeach; ?>
            </ul>
            <div class="formulario-acoes">
                <button type="submit" class="botao botao--primario">Salvar metas</button>
            </div>
        </form>
<?php endif; ?>
