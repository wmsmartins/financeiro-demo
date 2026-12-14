<?php

/**
 * Variáveis: $lista (categorias com uso), $erros (do formulário de nova
 * categoria), $novaValores. Protótipo: categorias.html.
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

$porTipo = ['entrada' => [], 'despesa' => []];
foreach ($lista as $c) {
    $porTipo[$c['tipo']][] = $c;
}
?>
        <div class="cabecalho-pagina">
            <div>
                <h1>Categorias</h1>
                <p class="cabecalho-pagina-contexto">Organize as entradas e despesas. Categoria com transações não pode ser excluída: desative-a. Categoria inativa some do formulário de nova transação, mas continua nos filtros e relatórios.</p>
            </div>
        </div>

        <form class="cartao formulario" method="post" action="categorias.php" id="form-nova-categoria" aria-labelledby="titulo-nova-categoria" novalidate>
            <h2 id="titulo-nova-categoria">Nova categoria</h2>
            <?= csrf_campo() ?>
            <input type="hidden" name="acao" value="criar">
            <div class="formulario-linha">
                <div class="campo">
                    <label for="nova-nome">Nome <span class="obrigatorio">(obrigatório)</span></label>
                    <input type="text" id="nova-nome" name="nome" maxlength="<?= CATEGORIA_NOME_MAX ?>" required value="<?= e($novaValores['nome'] ?? '') ?>"<?= attr_campo('nova-nome', $erros) ?>>
                    <?= html_erro_campo('nova-nome', $erros) ?>
                </div>
                <fieldset class="grupo-opcoes"<?= isset($erros['nova-tipo']) ? ' aria-describedby="erro-nova-tipo"' : '' ?>>
                    <legend>Tipo <span class="obrigatorio">(obrigatório)</span></legend>
                    <div class="opcoes-segmento">
                        <div class="opcao-segmento opcao-segmento--entrada">
                            <input type="radio" id="nova-tipo-entrada" name="tipo" value="entrada" required<?= ($novaValores['tipo'] ?? '') === 'entrada' ? ' checked' : '' ?><?= isset($erros['nova-tipo']) ? ' aria-invalid="true"' : '' ?>>
                            <label for="nova-tipo-entrada">Entrada</label>
                        </div>
                        <div class="opcao-segmento opcao-segmento--despesa">
                            <input type="radio" id="nova-tipo-despesa" name="tipo" value="despesa"<?= ($novaValores['tipo'] ?? '') === 'despesa' ? ' checked' : '' ?><?= isset($erros['nova-tipo']) ? ' aria-invalid="true"' : '' ?>>
                            <label for="nova-tipo-despesa">Despesa</label>
                        </div>
                    </div>
                    <?= html_erro_campo('nova-tipo', $erros) ?>
                </fieldset>
            </div>
            <div class="formulario-acoes">
                <button type="submit" class="botao botao--primario">Criar categoria</button>
            </div>
        </form>

        <div class="secao">
<?php foreach (['entrada' => 'Categorias de entrada', 'despesa' => 'Categorias de despesa'] as $tipo => $tituloSecao): ?>
            <section class="cartao secao" aria-labelledby="titulo-cat-<?= e($tipo) ?>">
                <h2 id="titulo-cat-<?= e($tipo) ?>"><?= e($tituloSecao) ?></h2>
<?php if ($porTipo[$tipo] === []): ?>
                <p class="texto-secundario">Nenhuma categoria de <?= e($tipo) ?> ainda. Crie uma no formulário acima.</p>
<?php else: ?>
                <table class="tabela tabela-responsiva">
                    <thead>
                        <tr><th scope="col">Nome</th><th scope="col">Situação</th><th scope="col">Transações</th><th scope="col" class="col-acoes"><span class="sr-only">Ações</span></th></tr>
                    </thead>
                    <tbody>
<?php foreach ($porTipo[$tipo] as $c): ?>
                    <tr>
                        <td class="col-descricao"><?= e($c['nome']) ?></td>
                        <td data-rotulo="Situação"><span class="etiqueta etiqueta--<?= $c['ativa'] ? 'ativa' : 'inativa' ?>"><?= $c['ativa'] ? 'Ativa' : 'Inativa' ?></span></td>
                        <td data-rotulo="Transações" class="numero"><?= e($c['transacoes']) ?></td>
                        <td class="col-acoes">
                            <details class="renomear">
                                <summary class="botao botao--pequeno">Renomear<span class="sr-only"> <?= e($c['nome']) ?></span></summary>
                                <form method="post" action="categorias.php" class="formulario formulario--renomear">
                                    <?= csrf_campo() ?>
                                    <input type="hidden" name="acao" value="renomear">
                                    <input type="hidden" name="id" value="<?= e($c['id']) ?>">
                                    <div class="campo">
                                        <label for="nome-<?= e($c['id']) ?>">Novo nome</label>
                                        <input type="text" id="nome-<?= e($c['id']) ?>" name="nome" maxlength="<?= CATEGORIA_NOME_MAX ?>" required value="<?= e($c['nome']) ?>">
                                    </div>
                                    <button type="submit" class="botao botao--primario botao--pequeno">Salvar nome</button>
                                </form>
                            </details>
                            <form method="post" action="categorias.php">
                                <?= csrf_campo() ?>
                                <input type="hidden" name="acao" value="<?= $c['ativa'] ? 'desativar' : 'ativar' ?>">
                                <input type="hidden" name="id" value="<?= e($c['id']) ?>">
                                <button type="submit" class="botao botao--pequeno"><?= $c['ativa'] ? 'Desativar' : 'Ativar' ?><span class="sr-only"> <?= e($c['nome']) ?></span></button>
                            </form>
                            <form method="post" action="categorias.php" data-confirmar="<?= e('Excluir a categoria “' . $c['nome'] . '”? Esta ação não pode ser desfeita.') ?>">
                                <?= csrf_campo() ?>
                                <input type="hidden" name="acao" value="excluir">
                                <input type="hidden" name="id" value="<?= e($c['id']) ?>">
                                <button type="submit" class="botao botao--pequeno botao--perigo">Excluir<span class="sr-only"> <?= e($c['nome']) ?></span></button>
                            </form>
                        </td>
                    </tr>
<?php endforeach; ?>
                    </tbody>
                </table>
<?php endif; ?>
            </section>
<?php endforeach; ?>
        </div>
