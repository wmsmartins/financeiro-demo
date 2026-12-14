<?php

/**
 * Variáveis: $atual (transação em edição ou null), $valores (strings para os
 * campos), $erros, $chave (idempotência, só na criação), $voltar (URL da
 * lista já validada), $categorias, $config.
 * Protótipos: transacao.html e transacao-editar.html.
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

$hoje = hoje()->format('Y-m-d');
$novo = $atual === null;
$attrTipo = isset($erros['tipo']) ? ' aria-invalid="true"' : '';
$categoriaSel = preg_match('/^\d+$/', $valores['categoria_id']) === 1 ? (int) $valores['categoria_id'] : null;
?>
        <div class="cabecalho-pagina">
            <div>
                <h1><?= $novo ? 'Nova transação' : 'Editar transação' ?></h1>
                <p class="cabecalho-pagina-contexto"><?= $novo
                    ? 'Lance uma entrada (dinheiro que entrou) ou uma despesa (dinheiro que saiu).'
                    : 'Corrija os dados e salve as alterações.' ?></p>
            </div>
        </div>

        <?= html_resumo_erros($novo ? 'A transação não foi salva.' : 'As alterações não foram salvas.', $erros, ROTULOS_TRANSACAO, ['tipo' => 'tipo-entrada']) ?>

        <form class="cartao formulario" method="post" action="transacao.php" id="form-transacao" novalidate>
            <?= csrf_campo() ?>
<?php if (!$novo): ?>
            <input type="hidden" name="id" value="<?= e($atual['id']) ?>">
<?php else: ?>
            <input type="hidden" name="chave" value="<?= e((string) $chave) ?>">
<?php endif; ?>
            <input type="hidden" name="voltar" value="<?= e($voltar) ?>">

            <fieldset class="grupo-opcoes"<?= isset($erros['tipo']) ? ' aria-describedby="erro-tipo"' : '' ?>>
                <legend>Tipo <span class="obrigatorio">(obrigatório)</span></legend>
                <div class="opcoes-segmento">
                    <div class="opcao-segmento opcao-segmento--entrada">
                        <input type="radio" id="tipo-entrada" name="tipo" value="entrada" required<?= $valores['tipo'] === 'entrada' ? ' checked' : '' ?><?= $attrTipo ?>>
                        <label for="tipo-entrada">Entrada</label>
                    </div>
                    <div class="opcao-segmento opcao-segmento--despesa">
                        <input type="radio" id="tipo-despesa" name="tipo" value="despesa"<?= $valores['tipo'] === 'despesa' ? ' checked' : '' ?><?= $attrTipo ?>>
                        <label for="tipo-despesa">Despesa</label>
                    </div>
                </div>
                <?= html_erro_campo('tipo', $erros) ?>
            </fieldset>

            <div class="formulario-linha">
                <div class="campo">
                    <label for="data">Data <span class="obrigatorio">(obrigatório)</span></label>
                    <input type="date" id="data" name="data" required min="<?= e($config['data_saldo_inicial']) ?>" max="<?= e($hoje) ?>" value="<?= e($valores['data']) ?>"<?= attr_campo('data', $erros, 'ajuda-data') ?>>
                    <?= html_erro_campo('data', $erros) ?>
                    <p class="ajuda" id="ajuda-data">Não pode ser depois de hoje.</p>
                </div>
                <div class="campo">
                    <label for="valor">Valor em reais <span class="obrigatorio">(obrigatório)</span></label>
                    <div class="campo-dinheiro">
                        <span class="campo-dinheiro-prefixo" aria-hidden="true">R$</span>
                        <input type="text" id="valor" name="valor" inputmode="decimal" autocomplete="off" maxlength="20" required data-valor value="<?= e($valores['valor']) ?>"<?= attr_campo('valor', $erros, 'ajuda-valor') ?>>
                    </div>
                    <?= html_erro_campo('valor', $erros) ?>
                    <p class="ajuda" id="ajuda-valor">Exemplo: 1.234,56</p>
                </div>
            </div>

            <div class="campo">
                <label for="categoria_id">Categoria <span class="obrigatorio">(obrigatório)</span></label>
                <select id="categoria_id" name="categoria_id" required<?= attr_campo('categoria_id', $erros, 'ajuda-categoria') ?>>
                    <option value=""<?= $categoriaSel === null ? ' selected' : '' ?>>Escolha uma categoria</option>
                    <?= html_opcoes_categorias($categorias, $categoriaSel) ?>
                </select>
                <?= html_erro_campo('categoria_id', $erros) ?>
                <p class="ajuda" id="ajuda-categoria">A categoria precisa ser do mesmo tipo: entrada ou despesa.</p>
            </div>

            <div class="campo">
                <label for="descricao">Descrição</label>
                <input type="text" id="descricao" name="descricao" maxlength="<?= TRANSACAO_DESCRICAO_MAX ?>" value="<?= e($valores['descricao']) ?>"<?= attr_campo('descricao', $erros, 'ajuda-descricao') ?>>
                <?= html_erro_campo('descricao', $erros) ?>
                <p class="ajuda" id="ajuda-descricao">Opcional, até 200 caracteres. Não escreva CPF nem dados bancários.</p>
            </div>

            <div class="formulario-acoes">
                <button type="submit" class="botao botao--primario"><?= $novo ? 'Salvar transação' : 'Salvar alterações' ?></button>
                <a class="botao" href="<?= e($voltar) ?>">Cancelar</a>
            </div>
        </form>
<?php if (!$novo): ?>
<?php
    $tipoTexto = $atual['tipo'] === 'despesa' ? 'a despesa' : 'a entrada';
    $quem = $atual['descricao'] !== '' ? ' “' . $atual['descricao'] . '”' : ' da categoria “' . $atual['categoria_nome'] . '”';
    $confirmar = 'Excluir ' . $tipoTexto . $quem . ' de ' . formatar_data_br($atual['data']) . ', no valor de '
        . formatar_reais($atual['valor']) . '? Esta ação não pode ser desfeita.';
?>

        <section class="zona-perigo" aria-labelledby="titulo-excluir">
            <h2 id="titulo-excluir">Excluir esta transação</h2>
            <p>A exclusão é definitiva: a transação some do saldo, dos relatórios e das metas.</p>
            <form method="post" action="transacao-excluir.php" id="form-excluir-transacao" data-confirmar="<?= e($confirmar) ?>">
                <?= csrf_campo() ?>
                <input type="hidden" name="id" value="<?= e($atual['id']) ?>">
                <input type="hidden" name="voltar" value="<?= e($voltar) ?>">
                <button type="submit" class="botao botao--perigo">Excluir transação</button>
            </form>
        </section>
<?php endif; ?>
