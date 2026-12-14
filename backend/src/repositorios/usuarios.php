<?php

/*
 * Acesso a dados: usuarios (migration 0001). Só prepared statements.
 * senha_alterada_em é devolvido como string "AAAA-MM-DD HH:MM:SS" ou null e
 * serve de marca de revogação das sessões.
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

/**
 * @param array<string, mixed> $linha
 * @return array{id: int, nome: string, email: string, senha_hash: string, senha_alterada_em: ?string}
 */
function usuarios_normalizar(array $linha): array
{
    return [
        'id'                => (int) $linha['id'],
        'nome'              => (string) $linha['nome'],
        'email'             => (string) $linha['email'],
        'senha_hash'        => (string) $linha['senha_hash'],
        'senha_alterada_em' => $linha['senha_alterada_em'] === null ? null: (string) $linha['senha_alterada_em'],
    ];
}

/**
 * @return array{id: int, nome: string, email: string, senha_hash: string, senha_alterada_em: ?string}|null
 */
function usuarios_buscar_por_email(string $email): ?array
{
    $stmt = db()->prepare(
        'SELECT id, nome, email, senha_hash, senha_alterada_em FROM usuarios WHERE email = ? LIMIT 1'
    );
    $stmt->execute([$email]);
    $linha = $stmt->fetch();
    return $linha === false ? null: usuarios_normalizar($linha);
}

/**
 * @return array{id: int, nome: string, email: string, senha_hash: string, senha_alterada_em: ?string}|null
 */
function usuarios_buscar_por_id(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT id, nome, email, senha_hash, senha_alterada_em FROM usuarios WHERE id = ? LIMIT 1'
    );
    $stmt->bindValue(1, $id, PDO::PARAM_INT);
    $stmt->execute();
    $linha = $stmt->fetch();
    return $linha === false ? null: usuarios_normalizar($linha);
}

function usuarios_contar(): int
{
    return (int) db()->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();
}

/**
 * Atualização gradual de algoritmo/custo no login (mesma senha): NÃO mexe em
 * senha_alterada_em, para não derrubar as sessões.
 */
function usuarios_atualizar_hash(int $id, string $hash): void
{
    $stmt = db()->prepare('UPDATE usuarios SET senha_hash = ? WHERE id = ?');
    $stmt->bindValue(1, $hash);
    $stmt->bindValue(2, $id, PDO::PARAM_INT);
    $stmt->execute();
}

/**
 * Troca de senha (tela ou CLI): grava o hash e marca senha_alterada_em, o
 * que encerra todas as sessões abertas antes. Devolve as linhas
 * afetadas (0 = e-mail inexistente).
 */
function usuarios_definir_senha_por_email(string $email, string $hash): int
{
    // A coluna é DATETIME (segundos): duas trocas no mesmo segundo gerariam a
    // mesma marca, e uma sessão aberta entre elas não seria revogada. Se a
    // marca atual já for >= NOW(), ela avança 1 s.
    $stmt = db()->prepare(
        'UPDATE usuarios
            SET senha_hash = ?,
                senha_alterada_em = IF(senha_alterada_em IS NOT NULL AND senha_alterada_em >= NOW(),
                                       senha_alterada_em + INTERVAL 1 SECOND, NOW())
          WHERE email = ?'
    );
    $stmt->execute([$hash, $email]);
    return $stmt->rowCount();
}

/**
 * Insere e retorna o id. Duplicidade de e-mail gera PDOException 1062.
 */
function usuarios_criar(string $nome, string $email, string $senhaHash): int
{
    $pdo = db();
    $stmt = $pdo->prepare('INSERT INTO usuarios (nome, email, senha_hash) VALUES (?, ?, ?)');
    $stmt->execute([$nome, $email, $senhaHash]);
    return (int) $pdo->lastInsertId();
}
