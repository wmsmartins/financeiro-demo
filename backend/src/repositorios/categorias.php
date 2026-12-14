<?php

/*
 * Acesso a dados: categorias (migration 0001). Só prepared statements.
 * Nome único por tipo, sem diferenciar maiúsculas/acentos (UNIQUE com
 * collation _unicode_ci): duplicidade chega como PDOException 1062.
 * Exclusão de categoria com transações é barrada pela FK (1451).
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

const CATEGORIA_NOME_MAX = 60;

/**
 * @param array<string, mixed> $l
 * @return array{id: int, nome: string, tipo: string, ativa: bool}
 */
function categorias_normalizar(array $l): array
{
    return [
        'id'    => (int) $l['id'],
        'nome'  => (string) $l['nome'],
        'tipo'  => (string) $l['tipo'],
        'ativa' => (int) $l['ativa'] === 1,
    ];
}

/**
 * Todas as categorias com a quantidade de transações, por tipo e nome.
 *
 * @return list<array{id: int, nome: string, tipo: string, ativa: bool, transacoes: int}>
 */
function categorias_listar_com_uso(): array
{
    $linhas = db()->query(
        'SELECT c.id, c.nome, c.tipo, c.ativa,
                (SELECT COUNT(*) FROM transacoes t WHERE t.categoria_id = c.id) AS transacoes
           FROM categorias c
          ORDER BY c.tipo, c.nome, c.id'
    )->fetchAll();
    return array_map(
        static fn (array $l): array => categorias_normalizar($l) + ['transacoes' => (int) $l['transacoes']],
        $linhas
    );
}

/**
 * Categorias para os selects, agrupadas por tipo. $soAtivas = formulário de
 * transação; $incluirId mantém a categoria atual de uma transação em edição
 * mesmo se ela estiver inativa.
 *
 * @return array{entrada: list<array{id: int, nome: string, tipo: string, ativa: bool}>, despesa: list<array{id: int, nome: string, tipo: string, ativa: bool}>}
 */
function categorias_para_select(bool $soAtivas, ?int $incluirId = null): array
{
    $stmt = db()->prepare(
        'SELECT id, nome, tipo, ativa FROM categorias
          WHERE tipo IN (\'entrada\', \'despesa\') AND (ativa = 1 OR ? = 0 OR id = ?)
          ORDER BY ativa DESC, nome, id'
    );
    $stmt->bindValue(1, $soAtivas ? 1 : 0, PDO::PARAM_INT);
    $stmt->bindValue(2, $incluirId ?? 0, PDO::PARAM_INT);
    $stmt->execute();
    $grupos = ['entrada' => [], 'despesa' => []];
    foreach ($stmt->fetchAll() as $l) {
        $c = categorias_normalizar($l);
        $grupos[$c['tipo']][] = $c;
    }
    return $grupos;
}

/**
 * @return array{id: int, nome: string, tipo: string, ativa: bool}|null
 */
function categorias_buscar(int $id): ?array
{
    $stmt = db()->prepare('SELECT id, nome, tipo, ativa FROM categorias WHERE id = ?');
    $stmt->bindValue(1, $id, PDO::PARAM_INT);
    $stmt->execute();
    $l = $stmt->fetch();
    return $l === false ? null : categorias_normalizar($l);
}

function categorias_criar(string $nome, string $tipo): int
{
    $pdo = db();
    $stmt = $pdo->prepare('INSERT INTO categorias (nome, tipo) VALUES (?, ?)');
    $stmt->execute([$nome, $tipo]);
    return (int) $pdo->lastInsertId();
}

function categorias_renomear(int $id, string $nome): void
{
    $stmt = db()->prepare('UPDATE categorias SET nome = ? WHERE id = ?');
    $stmt->bindValue(1, $nome);
    $stmt->bindValue(2, $id, PDO::PARAM_INT);
    $stmt->execute();
}

function categorias_definir_ativa(int $id, bool $ativa): void
{
    $stmt = db()->prepare('UPDATE categorias SET ativa = ? WHERE id = ?');
    $stmt->bindValue(1, $ativa ? 1 : 0, PDO::PARAM_INT);
    $stmt->bindValue(2, $id, PDO::PARAM_INT);
    $stmt->execute();
}

function categorias_contar_transacoes(int $id): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM transacoes WHERE categoria_id = ?');
    $stmt->bindValue(1, $id, PDO::PARAM_INT);
    $stmt->execute();
    return (int) $stmt->fetchColumn();
}

/**
 * Exclui (a meta da categoria sai junto, ON DELETE CASCADE). Com transações
 * vinculadas a FK recusa com PDOException 1451, inclusive se uma transação
 * for lançada entre a contagem e a exclusão.
 */
function categorias_excluir(int $id): int
{
    $stmt = db()->prepare('DELETE FROM categorias WHERE id = ?');
    $stmt->bindValue(1, $id, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->rowCount();
}
