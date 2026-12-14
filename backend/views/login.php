<?php

/** Variáveis: $valores (array{email: string}), $nomeEmpresaLogin (string). Protótipo: login.html. */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

$simboloLogin = mb_strtoupper(mb_substr(trim($nomeEmpresaLogin), 0, 1, 'UTF-8'), 'UTF-8');
?>
        <section class="login" aria-labelledby="titulo-login">
            <div class="login-marca">
                <span class="marca-simbolo" aria-hidden="true"><?= e($simboloLogin) ?></span>
                <span class="marca-textos">
                    <span class="marca-nome"><?= e($nomeEmpresaLogin) ?></span>
                    <span class="marca-sistema">Controle financeiro</span>
                </span>
            </div>
            <h1 id="titulo-login">Entrar</h1>
            <form method="post" action="login.php" id="form-login" novalidate>
                <?= csrf_campo() ?>
                <label for="email">E-mail</label>
                <input type="email" id="email" name="email" maxlength="254" autocomplete="username" required value="<?= e($valores['email'] ?? '') ?>">
                <label for="senha">Senha</label>
                <input type="password" id="senha" name="senha" autocomplete="current-password" required>
                <button type="submit" class="botao botao--primario">Entrar</button>
            </form>
            <p class="login-rodape">Esqueceu a senha? Fale com quem instalou o sistema.</p>
        </section>
