<?php

/*
 * Redefine a senha do administrador.
 * Serve para recuperação (não há recuperação por e-mail) e para desbloquear
 * o login: apaga as tentativas de login daquele e-mail.
 *
 * Uso:
 *   php bin/redefinir-senha.php --email=admin@example.com
 *
 * A senha é pedida no terminal SEM ECO (duas vezes). Nunca é aceita como
 * argumento. Em automação, redirecione de um arquivo protegido:
 *   php bin/redefinir-senha.php --email=... < arquivo_com_a_senha
 *
 * Efeito: grava o novo hash e marca usuarios.senha_alterada_em, o que
 * encerra TODAS as sessões abertas antes (inclusive a de quem esqueceu a
 * senha logado em outro aparelho).
 *
 * Códigos de saída: 0 redefinida; 1 erro interno; 2 uso ou dado inválido;
 * 3 e-mail não encontrado.
 */

declare(strict_types=1);

require __DIR__. '/../src/bootstrap_cli.php';

cli_executar(static function () use ($argv): int {
    $opcoes = cli_opcoes(array_slice($argv, 1), ['email'], ['ajuda']);
    if ($opcoes === null || isset($opcoes['ajuda']) || !isset($opcoes['email'])) {
        cli_erro('Uso: php bin/redefinir-senha.php --email=admin@example.com');
        cli_erro('A senha é pedida sem eco (ou lida da entrada redirecionada). Nunca passe a senha como argumento.');
        return isset($opcoes['ajuda']) ? CLI_OK: CLI_ERRO_USO;
    }

    $erros = [];
    $email = validar_email($opcoes, 'email', 'E-mail', $erros);
    if ($email === null) {
        cli_erro(implode(' ', $erros));
        return CLI_ERRO_USO;
    }

    cli_saida(sprintf('Banco de destino: %s em %s:%d', config('db.nome'), config('db.host'), config('db.porta')));

    if (usuarios_buscar_por_email($email) === null) {
        cli_erro('Nenhum usuário com esse e-mail.');
        return CLI_ERRO_CONFLITO;
    }

    $lida = cli_ler_senha_nova();
    if ($lida['senha'] === null) {
        cli_erro((string) $lida['erro']);
        return CLI_ERRO_USO;
    }
    $problema = problema_da_senha($lida['senha'], $email);
    if ($problema !== null) {
        cli_erro($problema);
        return CLI_ERRO_USO;
    }

    $afetadas = transacao(static function () use ($email, $lida): int {
        $n = usuarios_definir_senha_por_email($email, gerar_hash_senha($lida['senha']));
        tentativas_login_limpar_email($email);
        return $n;
    });
    if ($afetadas === 0) {
        cli_erro('Nenhum usuário com esse e-mail.');
        return CLI_ERRO_CONFLITO;
    }

    cli_saida('Senha redefinida. Todas as sessões abertas foram encerradas e o login foi desbloqueado.');
    return CLI_OK;
});
