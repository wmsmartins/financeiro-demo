<?php

/*
 * Metas: limite mensal por categoria de despesa
 * ativa, uso no mês escolhido (mes=AAAA-MM, padrão o atual) e gravação em
 * lote numa transação (vazio = remover a meta).
 */

declare(strict_types=1);

require __DIR__. '/_raiz.php';
require APP_RAIZ. '/src/bootstrap.php';

$metodo = exigir_metodo(['GET', 'POST']);
exigir_login();
csrf_validar_post();

/**
 * Mês pedido, limitado entre o mês do saldo inicial e o mês atual.
 *
 * @return array{0: DateTimeImmutable, 1: ?string} [primeiro dia do mês, aviso]
 */
function mes_das_metas(mixed $bruto): array
{
    $atual = hoje()->modify('first day of this month');
    $minimo = (new DateTimeImmutable(configuracoes_obter()['data_saldo_inicial']))->modify('first day of this month');
    if ($bruto === null || $bruto === '') {
        return [$atual, null];
    }
    $mes = is_string($bruto) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bruto) === 1
        ? data_iso($bruto. '-01'): null;
    if ($mes === null) {
        return [$atual, 'Mês inválido. Mostrando o mês atual.'];
    }
    if ($mes > $atual) {
        return [$atual, 'Esse mês ainda não começou. Mostrando o mês atual.'];
    }
    if ($mes < $minimo) {
        return [$minimo, 'Não há lançamentos antes da data do saldo inicial. Mostrando o primeiro mês disponível.'];
    }
    return [$mes, null];
}

$fonte = $metodo === 'POST' ? $_POST: $_GET;
[$mes, $aviso] = mes_das_metas($fonte['mes'] ?? null);

$mostrar = static function (array $erros = [], array $digitados = [], ?array $mensagem = null, int $status = 200) use ($mes): void {
    $hoje = hoje();
    $atual = $hoje->modify('first day of this month');
    $ehAtual = $mes->format('Y-m') === $atual->format('Y-m');
    $fim = $ehAtual ? $hoje: $mes->modify('last day of this month');
    $minimo = (new DateTimeImmutable(configuracoes_obter()['data_saldo_inicial']))->modify('first day of this month');
    render('metas', [
        'titulo'     => 'Metas',
        'menu_ativo' => 'metas',
        'mensagem'   => $mensagem,
        'mes'        => $mes,
        'fim'        => $fim,
        'ehAtual'    => $ehAtual,
        'temAnterior' => $mes > $minimo,
        'itens'      => metas_do_mes($mes->format('Y-m-d'), $fim->format('Y-m-d')),
        'erros'      => $erros,
        'digitados'  => $digitados,
        'atencaoPct' => (int) config('metas.atencao_pct'),
    ], $status);
};

if ($metodo === 'GET') {
    $mostrar([], [], $aviso !== null ? ['tipo' => 'atencao', 'texto' => $aviso]: flash_obter());
    exit;
}

$validacao = validar_metas($_POST);
if ($validacao['limites'] === null) {
    $erros = $validacao['erros'];
    $resumo = isset($erros['geral']) ? [$erros['geral']]: ['As metas não foram salvas. Corrija os limites marcados.'];
    $mostrar($erros, $validacao['digitados'], ['tipo' => 'error', 'texto' => $resumo], 422);
    exit;
}

$alterou = transacao(static function (PDO $pdo) use ($validacao): bool {
    $atuais = metas_listar();
    $alteracoes = [];
    foreach ($validacao['limites'] as $categoriaId => $limite) {
        if (($atuais[$categoriaId] ?? null) !== $limite) {
            $alteracoes[$categoriaId] = $limite;
        }
    }
    metas_aplicar($pdo, $alteracoes);
    return $alteracoes !== [];
});

flash_definir($alterou ? 'success': 'info', $alterou ? 'Metas salvas.': 'Nenhuma meta foi alterada.');
redirecionar('metas.php', ['mes' => $mes->format('Y-m')]);
