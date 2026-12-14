<?php

/**
 * Variáveis: $erros, $empresa (valores dos campos da empresa).
 * Protótipo: configuracoes.html. Senhas nunca são reexibidas.
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

$hoje = hoje()->format('Y-m-d');
?>
        <div class="cabecalho-pagina">
            <div>
                <h1>Configurações</h1>
                <p class="cabecalho-pagina-contexto">Dados da empresa e senha de acesso.</p>
            </div>
        </div>

        <div class="grade-2">
            <form class="cartao formulario" method="post" action="configuracoes.php" id="form-empresa" aria-labelledby="titulo-empresa" novalidate>
                <h2 id="titulo-empresa">Dados da empresa</h2>
                <?= csrf_campo() ?>
                <input type="hidden" name="acao" value="empresa">
                <div class="campo">
                    <label for="nome_empresa">Nome da empresa <span class="obrigatorio">(obrigatório)</span></label>
                    <input type="text" id="nome_empresa" name="nome_empresa" maxlength="80" required autocomplete="organization" value="<?= e($empresa['nome_empresa']) ?>"<?= attr_campo('nome_empresa', $erros, 'ajuda-nome-empresa') ?>>
                    <?= html_erro_campo('nome_empresa', $erros) ?>
                    <p class="ajuda" id="ajuda-nome-empresa">Aparece no topo das telas e nos relatórios.</p>
                </div>
                <div class="campo">
                    <label for="saldo_inicial">Saldo inicial em reais <span class="obrigatorio">(obrigatório)</span></label>
                    <div class="campo-dinheiro">
                        <span class="campo-dinheiro-prefixo" aria-hidden="true">R$</span>
                        <input type="text" id="saldo_inicial" name="saldo_inicial" inputmode="decimal" autocomplete="off" maxlength="21" required data-valor="com-sinal" value="<?= e($empresa['saldo_inicial']) ?>"<?= attr_campo('saldo_inicial', $erros, 'ajuda-saldo-inicial') ?>>
                    </div>
                    <?= html_erro_campo('saldo_inicial', $erros) ?>
                    <p class="ajuda" id="ajuda-saldo-inicial">Quanto havia em caixa na data abaixo. Se era negativo, use o sinal de menos. Exemplo: -500,00</p>
                </div>
                <div class="campo">
                    <label for="data_saldo_inicial">Data do saldo inicial <span class="obrigatorio">(obrigatório)</span></label>
                    <input type="date" id="data_saldo_inicial" name="data_saldo_inicial" required max="<?= e($hoje) ?>" value="<?= e($empresa['data_saldo_inicial']) ?>"<?= attr_campo('data_saldo_inicial', $erros, 'ajuda-data-saldo') ?>>
                    <?= html_erro_campo('data_saldo_inicial', $erros) ?>
                    <p class="ajuda" id="ajuda-data-saldo">Transações com data anterior a esta não são aceitas.</p>
                </div>
                <div class="formulario-acoes">
                    <button type="submit" class="botao botao--primario">Salvar dados da empresa</button>
                </div>
            </form>

            <form class="cartao formulario" method="post" action="configuracoes.php" id="form-senha" aria-labelledby="titulo-senha" novalidate>
                <h2 id="titulo-senha">Trocar senha</h2>
                <?= csrf_campo() ?>
                <input type="hidden" name="acao" value="senha">
                <div class="campo">
                    <label for="senha_atual">Senha atual <span class="obrigatorio">(obrigatório)</span></label>
                    <input type="password" id="senha_atual" name="senha_atual" required autocomplete="current-password"<?= attr_campo('senha_atual', $erros) ?>>
                    <?= html_erro_campo('senha_atual', $erros) ?>
                </div>
                <div class="campo">
                    <label for="nova_senha">Nova senha <span class="obrigatorio">(obrigatório)</span></label>
                    <input type="password" id="nova_senha" name="nova_senha" required minlength="10" autocomplete="new-password"<?= attr_campo('nova_senha', $erros, 'ajuda-nova-senha') ?>>
                    <?= html_erro_campo('nova_senha', $erros) ?>
                    <p class="ajuda" id="ajuda-nova-senha">Mínimo de 10 caracteres. Uma frase curta é fácil de lembrar e difícil de adivinhar.</p>
                </div>
                <div class="campo">
                    <label for="confirmacao">Repita a nova senha <span class="obrigatorio">(obrigatório)</span></label>
                    <input type="password" id="confirmacao" name="confirmacao" required minlength="10" autocomplete="new-password"<?= attr_campo('confirmacao', $erros) ?>>
                    <?= html_erro_campo('confirmacao', $erros) ?>
                </div>
                <p class="ajuda">Depois da troca, outros aparelhos conectados saem do sistema.</p>
                <div class="formulario-acoes">
                    <button type="submit" class="botao botao--primario">Trocar senha</button>
                </div>
            </form>
        </div>
