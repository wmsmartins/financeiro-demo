<?php

/*
 * Indicadores do painel e das metas. Somas no banco, contas só
 * com inteiros de centavos; "hoje" e o mês vêm de hoje() (fuso da aplicação).
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

const ESTADO_META_ORDEM = ['ultrapassado' => 0, 'atencao' => 1, 'dentro' => 2, 'sem-meta' => 3];
const ESTADO_META_TEXTO = [
    'ultrapassado' => 'Limite ultrapassado',
    'atencao'      => 'Atenção',
    'dentro'       => 'Dentro do limite',
    'sem-meta'     => 'Sem meta',
];

/**
 * @return array{
 *   hoje: DateTimeImmutable, inicio_mes: DateTimeImmutable, saldo: int,
 *   entradas_mes: int, despesas_mes: int, resultado_mes: int,
 *   fluxo: list<array{mes: string, rotulo: string, entradas_centavos: int, despesas_centavos: int}>,
 *   ultimas: list<array<string, mixed>>
 * }
 */
function painel_dados(): array
{
    $cfg = configuracoes_obter();
    $hoje = hoje();
    $hojeIso = $hoje->format('Y-m-d');
    $inicioMes = $hoje->modify('first day of this month');

    // Saldo: saldo inicial + entradas - despesas, de data_saldo_inicial a hoje.
    $tudo = transacoes_somas_por_tipo($cfg['data_saldo_inicial'], $hojeIso);
    $saldo = $cfg['saldo_inicial_centavos'] + $tudo['entrada'] - $tudo['despesa'];

    $mes = transacoes_somas_por_tipo($inicioMes->format('Y-m-d'), $hojeIso);

    // Fluxo: mês corrente e os 11 anteriores, meses sem movimento com zero.
    $inicioFluxo = $inicioMes->modify('-11 months');
    $somas = transacoes_somas_mensais($inicioFluxo->format('Y-m-d'), $hojeIso);
    $fluxo = [];
    for ($i = 0; $i < 12; $i++) {
        $m = $inicioFluxo->modify("+{$i} months");
        $chave = $m->format('Y-m');
        $fluxo[] = [
            'mes'               => $chave,
            'rotulo'            => mes_abreviado($m),
            'entradas_centavos' => $somas[$chave]['entrada'] ?? 0,
            'despesas_centavos' => $somas[$chave]['despesa'] ?? 0,
        ];
    }

    return [
        'hoje'          => $hoje,
        'inicio_mes'    => $inicioMes,
        'saldo'         => $saldo,
        'entradas_mes'  => $mes['entrada'],
        'despesas_mes'  => $mes['despesa'],
        'resultado_mes' => $mes['entrada'] - $mes['despesa'],
        'fluxo'         => $fluxo,
        'ultimas'       => transacoes_ultimas(10, $hojeIso),
    ];
}

/**
 * JSON do gráfico para <script type="application/json">: os flags
 * JSON_HEX_* trocam < > & ' " por \uXXXX, então nada fecha a tag.
 *
 * @param list<array{mes: string, rotulo: string, entradas_centavos: int, despesas_centavos: int}> $fluxo
 */
function json_para_script(array $dados): string
{
    return json_encode(
        $dados,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
    );
}

/**
 * Estado da meta. Comparações exatas em inteiros:
 * - dentro:        gasto < atencao_pct% do limite;
 * - atencao:       atencao_pct% <= gasto <= 100%;
 * - ultrapassado:  gasto > limite.
 *
 * @return array{estado: string, texto_pct: string, barra: int, uso: int}
 */
function meta_situacao(int $gasto, int $limite, int $atencaoPct): array
{
    if ($gasto > $limite) {
        $estado = 'ultrapassado';
    } elseif ($gasto * 100 >= $limite * $atencaoPct) {
        $estado = 'atencao';
    } else {
        $estado = 'dentro';
    }
    // Centésimos de por cento, truncados: 79,99% não aparece como 80%.
    $centesimos = intdiv($gasto * 10000, $limite);
    if ($estado === 'ultrapassado' && $centesimos <= 10000) {
        $texto = 'acima de 100%';
    } elseif ($centesimos % 100 === 0) {
        $texto = intdiv($centesimos, 100). '%';
    } else {
        $texto = intdiv($centesimos, 100). ','. str_pad((string) ($centesimos % 100), 2, '0', STR_PAD_LEFT). '%';
    }
    return ['estado' => $estado, 'texto_pct' => $texto, 'barra' => min(100, intdiv($centesimos, 100)), 'uso' => $centesimos];
}

/**
 * Metas do mês: categorias de despesa ATIVAS, com gasto no mês e situação,
 * na ordem ultrapassado, atenção, dentro, sem meta (decisão de produto);
 * dentro de cada estado, maior uso primeiro.
 *
 * @return list<array{id: int, nome: string, gasto: int, limite: ?int, estado: string, texto_pct: string, barra: int, uso: int}>
 */
function metas_do_mes(string $de, string $ate): array
{
    $gastos = transacoes_despesas_por_categoria($de, $ate);
    $limites = metas_listar();
    $atencao = (int) config('metas.atencao_pct');
    $itens = [];
    foreach (categorias_para_select(true)['despesa'] as $c) {
        $gasto = $gastos[$c['id']] ?? 0;
        $limite = $limites[$c['id']] ?? null;
        $sit = $limite === null
            ? ['estado' => 'sem-meta', 'texto_pct' => '', 'barra' => 0, 'uso' => 0]
: meta_situacao($gasto, $limite, $atencao);
        $itens[] = ['id' => $c['id'], 'nome' => $c['nome'], 'gasto' => $gasto, 'limite' => $limite] + $sit;
    }
    usort($itens, static function (array $a, array $b): int {
        $ordem = ESTADO_META_ORDEM[$a['estado']] <=> ESTADO_META_ORDEM[$b['estado']];
        if ($ordem !== 0) {
            return $ordem;
        }
        // Com meta: maior uso (centésimos de %) primeiro; sem meta: maior gasto.
        $cmp = $a['limite'] === null ? $b['gasto'] <=> $a['gasto']: $b['uso'] <=> $a['uso'];
        return $cmp !== 0 ? $cmp: strcmp($a['nome'], $b['nome']);
    });
    return $itens;
}
