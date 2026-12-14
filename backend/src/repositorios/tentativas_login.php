<?php

/*
 * Acesso a dados: tentativas_login (limite de tentativas de login).
 *
 * O tempo é comparado com NOW() do próprio banco (fuso da conexão = app.fuso).
 *
 * Retenção: a tabela guarda e-mail e IP de cada falha, que são dados
 * pessoais, só necessários dentro da janela (login.janela_min). A cada falha,
 * os registros mais antigos que a janela são apagados; um login com sucesso
 * apaga as falhas daquele e-mail naquele IP; a redefinição pelo CLI apaga as
 * falhas daquele e-mail.
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

/**
 * Maior número de tentativas recentes entre o e-mail e o IP.
 */
function tentativas_login_contar(string $email, string $ip, int $janelaMin): int
{
    $sql = 'SELECT
                (SELECT COUNT(*) FROM tentativas_login
                  WHERE email = ? AND criado_em > NOW() - INTERVAL ? MINUTE) AS por_email,
                (SELECT COUNT(*) FROM tentativas_login
                  WHERE ip = ? AND criado_em > NOW() - INTERVAL ? MINUTE) AS por_ip';
    $stmt = db()->prepare($sql);
    $stmt->bindValue(1, $email);
    $stmt->bindValue(2, $janelaMin, PDO::PARAM_INT);
    $stmt->bindValue(3, $ip);
    $stmt->bindValue(4, $janelaMin, PDO::PARAM_INT);
    $stmt->execute();
    $linha = $stmt->fetch();
    return max((int) $linha['por_email'], (int) $linha['por_ip']);
}

/**
 * Grava uma tentativa e devolve o id do registro.
 */
function tentativas_login_registrar(string $email, string $ip): int
{
    $pdo = db();
    $stmt = $pdo->prepare('INSERT INTO tentativas_login (email, ip) VALUES (?, ?)');
    $stmt->execute([$email, $ip]);
    return (int) $pdo->lastInsertId();
}

/**
 * Remove uma tentativa específica (a que foi bloqueada antes de verificar a
 * senha não conta como nova falha).
 */
function tentativas_login_remover(int $id): void
{
    $stmt = db()->prepare('DELETE FROM tentativas_login WHERE id = ?');
    $stmt->bindValue(1, $id, PDO::PARAM_INT);
    $stmt->execute();
}

/**
 * Após login bem-sucedido, zera as falhas daquele e-mail naquele IP.
 */
function tentativas_login_limpar(string $email, string $ip): void
{
    $stmt = db()->prepare('DELETE FROM tentativas_login WHERE email = ? AND ip = ?');
    $stmt->execute([$email, $ip]);
}

/**
 * Após redefinição pelo CLI, desbloqueia o e-mail (todas as origens).
 */
function tentativas_login_limpar_email(string $email): void
{
    $stmt = db()->prepare('DELETE FROM tentativas_login WHERE email = ?');
    $stmt->execute([$email]);
}

/**
 * Apaga as tentativas mais antigas que a janela (retenção mínima).
 *
 * É manutenção, não regra de segurança: se falhar (ex.: espera de lock sob
 * muitas requisições simultâneas), a falha só vai para o log e o login segue;
 * os registros antigos saem na próxima execução.
 */
function tentativas_login_expurgar(int $janelaMin): void
{
    try {
        $stmt = db()->prepare('DELETE FROM tentativas_login WHERE criado_em < NOW() - INTERVAL ? MINUTE');
        $stmt->bindValue(1, $janelaMin, PDO::PARAM_INT);
        $stmt->execute();
    } catch (PDOException $e) {
        registrar_log_excecao($e);
    }
}
