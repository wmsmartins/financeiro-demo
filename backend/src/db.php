<?php

/*
 * Conexão única com o banco (uma instância PDO por requisição ou script).
 *
 * - DSN montado só com valores da configuração validada; utf8mb4;
 * - prepared statements nativos (sem emulação);
 * - modo SQL estrito na sessão: o MariaDB do XAMPP e muitas hospedagens vêm
 *   sem STRICT_TRANS_TABLES e cortariam texto ou número em silêncio;
 * - fuso da sessão do banco = deslocamento atual de app.fuso. Usa offset
 *   (ex.: -03:00) porque nem toda instalação carrega as tabelas de fuso do
 *   MySQL. Assim NOW() e CURRENT_TIMESTAMP batem com "hoje" do PHP.
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        (string) config('db.host'),
        (int) config('db.porta'),
        (string) config('db.nome')
    );

    $conexao = new PDO($dsn, (string) config('db.usuario'), (string) config('db.senha'), [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_STRINGIFY_FETCHES  => false,
    ]);

    $conexao->exec(
        "SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,"
        . "NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION'"
    );
    $offset = (new DateTimeImmutable('now', new DateTimeZone((string) config('app.fuso'))))->format('P');
    $stmt = $conexao->prepare('SET time_zone = ?');
    $stmt->execute([$offset]);
    $conexao->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');

    $pdo = $conexao;
    return $pdo;
}

/**
 * Executa $operacao numa transação: commit no sucesso, rollback em qualquer
 * exceção (que é propagada). A transação pertence ao caso de uso; não aninhe
 * chamadas (uma operação interna nunca confirma a transação de outra).
 *
 * @template T
 * @param callable(PDO): T $operacao
 * @return T
 */
function transacao(callable $operacao): mixed
{
    $pdo = db();
    if ($pdo->inTransaction()) {
        throw new LogicException('Transação aninhada não suportada.');
    }
    $pdo->beginTransaction();
    try {
        $resultado = $operacao($pdo);
        $pdo->commit();
        return $resultado;
    } catch (Throwable $e) {
        try {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        } catch (Throwable $falhaRollback) {
            registrar_log_excecao($falhaRollback);
        }
        throw $e;
    }
}
