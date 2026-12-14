<?php

/*
 * Acesso a dados: metas (migration 0001). No máximo uma por categoria de
 * despesa (UNIQUE categoria_id + FK composta com categoria_tipo = 'despesa').
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

/**
 * @return array<int, int> categoria_id => limite em centavos
 */
function metas_listar(): array
{
    $r = [];
    foreach (db()->query('SELECT categoria_id, limite_mensal FROM metas')->fetchAll() as $l) {
        $r[(int) $l['categoria_id']] = decimal_para_centavos((string) $l['limite_mensal']);
    }
    return $r;
}

/**
 * Grava em lote numa transação: limite null = remover a meta.
 * Chamada só dentro de transacao() (o caso de uso controla o commit).
 *
 * @param array<int, ?int> $alteracoes categoria_id => limite em centavos ou null
 */
function metas_aplicar(PDO $pdo, array $alteracoes): void
{
    $remover = $pdo->prepare('DELETE FROM metas WHERE categoria_id = ?');
    $atualizar = $pdo->prepare('UPDATE metas SET limite_mensal = ? WHERE categoria_id = ?');
    $existe = $pdo->prepare('SELECT 1 FROM metas WHERE categoria_id = ? FOR UPDATE');
    $inserir = $pdo->prepare("INSERT INTO metas (categoria_id, categoria_tipo, limite_mensal) VALUES (?, 'despesa', ?)");
    foreach ($alteracoes as $categoriaId => $limite) {
        if ($limite === null) {
            $remover->bindValue(1, $categoriaId, PDO::PARAM_INT);
            $remover->execute();
            continue;
        }
        $existe->bindValue(1, $categoriaId, PDO::PARAM_INT);
        $existe->execute();
        $ja = $existe->fetchColumn() !== false;
        $existe->closeCursor();
        if ($ja) {
            $atualizar->bindValue(1, centavos_para_decimal($limite));
            $atualizar->bindValue(2, $categoriaId, PDO::PARAM_INT);
            $atualizar->execute();
        } else {
            $inserir->bindValue(1, $categoriaId, PDO::PARAM_INT);
            $inserir->bindValue(2, centavos_para_decimal($limite));
            $inserir->execute();
        }
    }
}
