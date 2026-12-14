<?php

/*
 * Acesso a dados: transacoes (migration 0001). Só prepared statements.
 *
 * - Valores trafegam em centavos (int) na aplicação e como DECIMAL no SQL;
 *   somas são feitas no banco.
 * - Filtro "todos" vira tipo IN ('entrada','despesa') para o otimizador usar
 *   os índices que começam por tipo (recomendação do db/README.md).
 * - Busca na descrição: LIKE com '!' como caractere de escape declarado
 *   (ESCAPE '!'), e '!', '%' e '_' do texto digitado escapados. A barra
 *   invertida não é especial com ESCAPE '!' e o valor vai por parâmetro,
 *   então também é procurada literalmente.
 * - "Hoje" e os períodos vêm do PHP (fuso da aplicação), nunca de CURDATE().
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

const TRANSACAO_DESCRICAO_MAX = 200;

/**
 * Padrão LIKE "contém" com os curingas do usuário neutralizados.
 */
function like_contem(string $texto): string
{
    return '%'. strtr($texto, ['!' => '!!', '%' => '!%', '_' => '!_']). '%';
}

/**
 * @param array{de: string, ate: string, tipo: string, categoria: ?int, q: string} $f
 * @return array{0: string, 1: list<array{0: mixed, 1: int}>}
 */
function transacoes_where(array $f): array
{
    $sql = ' WHERE t.data BETWEEN ? AND ?';
    $p = [[$f['de'], PDO::PARAM_STR], [$f['ate'], PDO::PARAM_STR]];
    if ($f['tipo'] === 'entrada' || $f['tipo'] === 'despesa') {
        $sql .= ' AND t.tipo = ?';
        $p[] = [$f['tipo'], PDO::PARAM_STR];
    } else {
        $sql .= " AND t.tipo IN ('entrada', 'despesa')";
    }
    if ($f['categoria'] !== null) {
        $sql .= ' AND t.categoria_id = ?';
        $p[] = [$f['categoria'], PDO::PARAM_INT];
    }
    if ($f['q'] !== '') {
        $sql .= " AND t.descricao LIKE ? ESCAPE '!'";
        $p[] = [like_contem($f['q']), PDO::PARAM_STR];
    }
    return [$sql, $p];
}

/**
 * @param list<array{0: mixed, 1: int}> $params
 */
function executar_com_params(string $sql, array $params): PDOStatement
{
    $stmt = db()->prepare($sql);
    foreach ($params as $i => [$valor, $tipo]) {
        $stmt->bindValue($i + 1, $valor, $tipo);
    }
    $stmt->execute();
    return $stmt;
}

/**
 * Quantidade e totais do filtro.
 *
 * @param array{de: string, ate: string, tipo: string, categoria: ?int, q: string} $f
 * @return array{quantidade: int, entradas: int, despesas: int}
 */
function transacoes_totais_filtro(array $f): array
{
    [$where, $p] = transacoes_where($f);
    $l = executar_com_params(
        "SELECT COUNT(*) AS quantidade,
                COALESCE(SUM(CASE WHEN t.tipo = 'entrada' THEN t.valor END), 0) AS entradas,
                COALESCE(SUM(CASE WHEN t.tipo = 'despesa' THEN t.valor END), 0) AS despesas
           FROM transacoes t". $where,
        $p
    )->fetch();
    return [
        'quantidade' => (int) $l['quantidade'],
        'entradas'   => decimal_para_centavos((string) $l['entradas']),
        'despesas'   => decimal_para_centavos((string) $l['despesas']),
    ];
}

/**
 * @param array<string, mixed> $l
 * @return array{id: int, tipo: string, data: string, valor: int, categoria_id: int, categoria_nome: string, categoria_ativa: bool, descricao: string}
 */
function transacoes_normalizar(array $l): array
{
    return [
        'id'              => (int) $l['id'],
        'tipo'            => (string) $l['tipo'],
        'data'            => (string) $l['data'],
        'valor'           => decimal_para_centavos((string) $l['valor']),
        'categoria_id'    => (int) $l['categoria_id'],
        'categoria_nome'  => (string) $l['categoria_nome'],
        'categoria_ativa' => (int) $l['categoria_ativa'] === 1,
        'descricao'       => (string) $l['descricao'],
    ];
}

const TRANSACOES_COLUNAS = 't.id, t.tipo, t.data, t.valor, t.categoria_id, t.descricao,
                            c.nome AS categoria_nome, c.ativa AS categoria_ativa';

/**
 * Página do filtro, ordem data desc, id desc.
 *
 * @param array{de: string, ate: string, tipo: string, categoria: ?int, q: string} $f
 * @return list<array{id: int, tipo: string, data: string, valor: int, categoria_id: int, categoria_nome: string, categoria_ativa: bool, descricao: string}>
 */
function transacoes_listar(array $f, int $limite, int $deslocamento): array
{
    [$where, $p] = transacoes_where($f);
    $p[] = [$limite, PDO::PARAM_INT];
    $p[] = [$deslocamento, PDO::PARAM_INT];
    $linhas = executar_com_params(
        'SELECT '. TRANSACOES_COLUNAS. '
           FROM transacoes t JOIN categorias c ON c.id = t.categoria_id'. $where. '
          ORDER BY t.data DESC, t.id DESC
          LIMIT ? OFFSET ?',
        $p
    )->fetchAll();
    return array_map('transacoes_normalizar', $linhas);
}

/**
 * @return list<array{id: int, tipo: string, data: string, valor: int, categoria_id: int, categoria_nome: string, categoria_ativa: bool, descricao: string}>
 */
function transacoes_ultimas(int $quantidade, string $ate): array
{
    $stmt = db()->prepare(
        'SELECT '. TRANSACOES_COLUNAS. '
           FROM transacoes t JOIN categorias c ON c.id = t.categoria_id
          WHERE t.data <= ?
          ORDER BY t.data DESC, t.id DESC
          LIMIT ?'
    );
    $stmt->bindValue(1, $ate);
    $stmt->bindValue(2, $quantidade, PDO::PARAM_INT);
    $stmt->execute();
    return array_map('transacoes_normalizar', $stmt->fetchAll());
}

/**
 * @return array{id: int, tipo: string, data: string, valor: int, categoria_id: int, categoria_nome: string, categoria_ativa: bool, descricao: string}|null
 */
function transacoes_buscar(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT '. TRANSACOES_COLUNAS. '
           FROM transacoes t JOIN categorias c ON c.id = t.categoria_id
          WHERE t.id = ?'
    );
    $stmt->bindValue(1, $id, PDO::PARAM_INT);
    $stmt->execute();
    $l = $stmt->fetch();
    return $l === false ? null: transacoes_normalizar($l);
}

/**
 * @param array{tipo: string, data: string, valor: int, categoria_id: int, descricao: string} $d
 */
function transacoes_criar(array $d): int
{
    $pdo = db();
    $stmt = $pdo->prepare(
        'INSERT INTO transacoes (tipo, data, valor, categoria_id, descricao) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->bindValue(1, $d['tipo']);
    $stmt->bindValue(2, $d['data']);
    $stmt->bindValue(3, centavos_para_decimal($d['valor']));
    $stmt->bindValue(4, $d['categoria_id'], PDO::PARAM_INT);
    $stmt->bindValue(5, $d['descricao']);
    $stmt->execute();
    return (int) $pdo->lastInsertId();
}

/**
 * @param array{tipo: string, data: string, valor: int, categoria_id: int, descricao: string} $d
 */
function transacoes_atualizar(int $id, array $d): int
{
    $stmt = db()->prepare(
        'UPDATE transacoes SET tipo = ?, data = ?, valor = ?, categoria_id = ?, descricao = ? WHERE id = ?'
    );
    $stmt->bindValue(1, $d['tipo']);
    $stmt->bindValue(2, $d['data']);
    $stmt->bindValue(3, centavos_para_decimal($d['valor']));
    $stmt->bindValue(4, $d['categoria_id'], PDO::PARAM_INT);
    $stmt->bindValue(5, $d['descricao']);
    $stmt->bindValue(6, $id, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->rowCount();
}

function transacoes_excluir(int $id): int
{
    $stmt = db()->prepare('DELETE FROM transacoes WHERE id = ?');
    $stmt->bindValue(1, $id, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->rowCount();
}

/**
 * Soma por tipo no período (datas inclusivas).
 *
 * @return array{entrada: int, despesa: int}
 */
function transacoes_somas_por_tipo(string $de, string $ate): array
{
    $stmt = db()->prepare(
        "SELECT tipo, SUM(valor) AS soma FROM transacoes
          WHERE tipo IN ('entrada', 'despesa') AND data BETWEEN ? AND ?
          GROUP BY tipo"
    );
    $stmt->execute([$de, $ate]);
    $somas = ['entrada' => 0, 'despesa' => 0];
    foreach ($stmt->fetchAll() as $l) {
        $somas[(string) $l['tipo']] = decimal_para_centavos((string) $l['soma']);
    }
    return $somas;
}

/**
 * Somas por mês (AAAA-MM) e tipo no período.
 *
 * @return array<string, array{entrada: int, despesa: int}>
 */
function transacoes_somas_mensais(string $de, string $ate): array
{
    $stmt = db()->prepare(
        "SELECT DATE_FORMAT(data, '%Y-%m') AS mes, tipo, SUM(valor) AS soma FROM transacoes
          WHERE tipo IN ('entrada', 'despesa') AND data BETWEEN ? AND ?
          GROUP BY mes, tipo"
    );
    $stmt->execute([$de, $ate]);
    $meses = [];
    foreach ($stmt->fetchAll() as $l) {
        $mes = (string) $l['mes'];
        $meses[$mes] ??= ['entrada' => 0, 'despesa' => 0];
        $meses[$mes][(string) $l['tipo']] = decimal_para_centavos((string) $l['soma']);
    }
    return $meses;
}

/**
 * Totais por categoria no período (com ou sem filtro de categoria). Inclui
 * categorias inativas que tenham lançamentos.
 *
 * @return list<array{categoria_id: int, nome: string, tipo: string, ativa: bool, total: int}>
 */
function transacoes_totais_por_categoria(string $de, string $ate, ?int $categoriaId): array
{
    $sql = "SELECT c.id, c.nome, c.tipo, c.ativa, SUM(t.valor) AS total
              FROM transacoes t JOIN categorias c ON c.id = t.categoria_id
             WHERE t.tipo IN ('entrada', 'despesa') AND t.data BETWEEN ? AND ?";
    $p = [[$de, PDO::PARAM_STR], [$ate, PDO::PARAM_STR]];
    if ($categoriaId !== null) {
        $sql .= ' AND t.categoria_id = ?';
        $p[] = [$categoriaId, PDO::PARAM_INT];
    }
    $sql .= ' GROUP BY c.id, c.nome, c.tipo, c.ativa ORDER BY total DESC, c.nome';
    return array_map(static fn (array $l): array => [
        'categoria_id' => (int) $l['id'],
        'nome'         => (string) $l['nome'],
        'tipo'         => (string) $l['tipo'],
        'ativa'        => (int) $l['ativa'] === 1,
        'total'        => decimal_para_centavos((string) $l['total']),
    ], executar_com_params($sql, $p)->fetchAll());
}

/**
 * Despesas por categoria no período: categoria_id => centavos.
 *
 * @return array<int, int>
 */
function transacoes_despesas_por_categoria(string $de, string $ate): array
{
    $stmt = db()->prepare(
        "SELECT categoria_id, SUM(valor) AS soma FROM transacoes
          WHERE tipo = 'despesa' AND data BETWEEN ? AND ?
          GROUP BY categoria_id"
    );
    $stmt->execute([$de, $ate]);
    $r = [];
    foreach ($stmt->fetchAll() as $l) {
        $r[(int) $l['categoria_id']] = decimal_para_centavos((string) $l['soma']);
    }
    return $r;
}

/**
 * Linhas da exportação CSV (ordem cronológica). Gerador: não monta tudo em
 * memória na aplicação.
 *
 * @return Generator<int, array{data: string, tipo: string, categoria: string, descricao: string, valor: int}>
 */
function transacoes_para_exportar(string $de, string $ate, ?int $categoriaId): Generator
{
    $sql = "SELECT t.data, t.tipo, c.nome AS categoria, t.descricao, t.valor
              FROM transacoes t JOIN categorias c ON c.id = t.categoria_id
             WHERE t.tipo IN ('entrada', 'despesa') AND t.data BETWEEN ? AND ?";
    $p = [[$de, PDO::PARAM_STR], [$ate, PDO::PARAM_STR]];
    if ($categoriaId !== null) {
        $sql .= ' AND t.categoria_id = ?';
        $p[] = [$categoriaId, PDO::PARAM_INT];
    }
    $stmt = executar_com_params($sql. ' ORDER BY t.data, t.id', $p);
    while (($l = $stmt->fetch()) !== false) {
        yield [
            'data'      => (string) $l['data'],
            'tipo'      => (string) $l['tipo'],
            'categoria' => (string) $l['categoria'],
            'descricao' => (string) $l['descricao'],
            'valor'     => decimal_para_centavos((string) $l['valor']),
        ];
    }
}

function transacoes_contar_exportacao(string $de, string $ate, ?int $categoriaId): int
{
    $sql = "SELECT COUNT(*) FROM transacoes t WHERE t.tipo IN ('entrada', 'despesa') AND t.data BETWEEN ? AND ?";
    $p = [[$de, PDO::PARAM_STR], [$ate, PDO::PARAM_STR]];
    if ($categoriaId !== null) {
        $sql .= ' AND t.categoria_id = ?';
        $p[] = [$categoriaId, PDO::PARAM_INT];
    }
    return (int) executar_com_params($sql, $p)->fetchColumn();
}

function transacoes_existe_alguma(): bool
{
    return db()->query('SELECT 1 FROM transacoes LIMIT 1')->fetchColumn() !== false;
}

/**
 * Data da transação mais antiga, ou null se não houver nenhuma.
 */
function transacoes_primeira_data(): ?string
{
    $v = db()->query('SELECT MIN(data) FROM transacoes')->fetchColumn();
    return $v === null || $v === false ? null: (string) $v;
}
