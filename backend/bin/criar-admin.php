<?php

/*
 * Cria o ÚNICO administrador numa instalação nova. Não existe tela pública de cadastro nem instalador web.
 *
 * Uso:
 *   php bin/criar-admin.php --nome="Nome do Responsável" --email=admin@example.com
 *
 * A senha é pedida no terminal SEM ECO (duas vezes). Nunca é aceita como
 * argumento. Em automação, redirecione de um arquivo protegido:
 *   php bin/criar-admin.php --nome=... --email=... < arquivo_com_a_senha
 *
 * Recusa se já existir algum usuário (no MVP há um só; para trocar a senha
 * use bin/redefinir-senha.php) e recusa o e-mail do usuário de demonstração.
 *
 * Códigos de saída: 0 criado; 1 erro interno; 2 uso ou dado inválido;
 * 3 conflito (já existe administrador).
 */

declare(strict_types=1);

require __DIR__. '/../src/bootstrap_cli.php';

const EMAIL_DEMO = 'demo@example.com';

cli_executar(static function () use ($argv): int {
    $opcoes = cli_opcoes(array_slice($argv, 1), ['nome', 'email'], ['ajuda']);
    if ($opcoes === null || isset($opcoes['ajuda']) || !isset($opcoes['nome'], $opcoes['email'])) {
        cli_erro('Uso: php bin/criar-admin.php --nome="Nome do Responsável" --email=admin@example.com');
        cli_erro('A senha é pedida sem eco (ou lida da entrada redirecionada). Nunca passe a senha como argumento.');
        return isset($opcoes['ajuda']) ? CLI_OK: CLI_ERRO_USO;
    }

    $erros = [];
    $nome = validar_texto($opcoes, 'nome', 'Nome', USUARIO_NOME_MAX, true, $erros);
    $email = validar_email($opcoes, 'email', 'E-mail', $erros);
    if ($email === EMAIL_DEMO) {
        $erros['email'] = 'E-mail: o usuário de demonstração não pode ser criado por aqui (só existe no seed demo).';
    }
    if ($erros !== []) {
        foreach ($erros as $mensagem) {
            cli_erro($mensagem);
        }
        return CLI_ERRO_USO;
    }

    cli_saida(sprintf('Banco de destino: %s em %s:%d', config('db.nome'), config('db.host'), config('db.porta')));

    // Conferência antes de pedir a senha, para não pedir à toa.
    if (usuarios_contar() > 0) {
        cli_erro('Já existe um administrador. Para trocar a senha, use: php bin/redefinir-senha.php --email=...');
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
    $hash = gerar_hash_senha($lida['senha']);

    // Trava nomeada: duas execuções simultâneas não criam dois administradores
    // (a contagem e a inserção ficam dentro da mesma seção exclusiva).
    $pdo = db();
    $trava = $pdo->prepare('SELECT GET_LOCK(?, 10)');
    $trava->execute(['financeiro_demo_criar_admin']);
    if ((int) $trava->fetchColumn() !== 1) {
        cli_erro('Outra execução de criar-admin está em andamento. Tente de novo em instantes.');
        return CLI_ERRO_CONFLITO;
    }
    try {
        if (usuarios_contar() > 0) {
            cli_erro('Já existe um administrador. Para trocar a senha, use: php bin/redefinir-senha.php --email=...');
            return CLI_ERRO_CONFLITO;
        }
        $id = usuarios_criar((string) $nome, $email, $hash);
    } finally {
        $libera = $pdo->prepare('SELECT RELEASE_LOCK(?)');
        $libera->execute(['financeiro_demo_criar_admin']);
    }

    cli_saida("Administrador criado (id {$id}). Algoritmo da senha: ". (senha_usa_argon2id() ? 'Argon2id': 'bcrypt'). '.');
    return CLI_OK;
});
