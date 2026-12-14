<?php

/*
 * Filtros vindos da URL (GET) e o parâmetro "voltar".
 *
 * Todo valor de filtro é validado contra lista permitida ou formato estrito;
 * valor inválido cai no padrão e gera um aviso em texto, nunca erro 500. As
 * datas dos atalhos são calculadas aqui, no fuso da aplicação, e entregues
 * ao JavaScript em data-de/data-ate.
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

const TIPOS_TRANSACAO = ['entrada', 'despesa'];
const TIPOS_FILTRO = ['todos', 'entrada', 'despesa'];
const BUSCA_MAX = 100;

/**
 * @return array{de: string, ate: string}
 */
function periodo_mes_atual(): array
{
    $hoje = hoje();
    return ['de' => $hoje->format('Y-m-01'), 'ate' => $hoje->format('Y-m-d')];
}

/**
 * Atalhos de período: chave => [rótulo, de, ate].
 *
 * @return array<string, array{rotulo: string, de: string, ate: string}>
 */
function atalhos_periodo(): array
{
    $hoje = hoje();
    $inicioMes = $hoje->modify('first day of this month');
    $mesAnterior = $inicioMes->modify('-1 month');
    return [
        'mes-atual'    => ['rotulo' => 'Este mês', 'de' => $inicioMes->format('Y-m-d'), 'ate' => $hoje->format('Y-m-d')],
        'mes-anterior' => ['rotulo' => 'Mês passado', 'de' => $mesAnterior->format('Y-m-d'), 'ate' => $mesAnterior->modify('last day of this month')->format('Y-m-d')],
        '12-meses'     => ['rotulo' => 'Últimos 12 meses', 'de' => $inicioMes->modify('-11 months')->format('Y-m-d'), 'ate' => $hoje->format('Y-m-d')],
        'ano-atual'    => ['rotulo' => 'Este ano', 'de' => $hoje->format('Y-01-01'), 'ate' => $hoje->format('Y-m-d')],
    ];
}

/**
 * Texto de um parâmetro GET (só string; array ou UTF-8 inválido = null).
 *
 * @param array<string, mixed> $get
 */
function get_texto(array $get, string $campo): ?string
{
    if (!array_key_exists($campo, $get)) {
        return null;
    }
    $v = $get[$campo];
    return is_string($v) && mb_check_encoding($v, 'UTF-8') ? $v: '';
}

/**
 * Filtro de transações / relatórios a partir da URL.
 *
 * @param array<string, mixed> $get
 * @return array{filtro: array{de: string, ate: string, tipo: string, categoria: ?int, q: string, pagina: int}, avisos: list<string>}
 */
function filtro_da_requisicao(array $get): array
{
    $avisos = [];
    $padrao = periodo_mes_atual();
    $deTxt = get_texto($get, 'de');
    $ateTxt = get_texto($get, 'ate');
    $de = $padrao['de'];
    $ate = $padrao['ate'];
    if (($deTxt ?? '') !== '' || ($ateTxt ?? '') !== '') {
        $deData = data_iso((string) $deTxt);
        $ateData = data_iso((string) $ateTxt);
        if ($deData === null || $ateData === null) {
            $avisos[] = 'Período inválido. Mostrando o mês atual.';
        } elseif ($deData > $ateData) {
            $de = $ateData->format('Y-m-d');
            $ate = $deData->format('Y-m-d');
            $avisos[] = 'A data “De” era depois da data “Até”. As duas foram trocadas.';
        } else {
            $de = $deData->format('Y-m-d');
            $ate = $ateData->format('Y-m-d');
        }
    }

    $tipo = get_texto($get, 'tipo') ?? 'todos';
    if (!in_array($tipo, TIPOS_FILTRO, true)) {
        $avisos[] = 'Tipo inválido. Mostrando todos os tipos.';
        $tipo = 'todos';
    }

    $categoria = null;
    $catTxt = get_texto($get, 'categoria') ?? '';
    if ($catTxt !== '') {
        $cat = preg_match('/^[1-9]\d{0,9}$/', $catTxt) === 1 ? categorias_buscar((int) $catTxt): null;
        if ($cat === null) {
            $avisos[] = 'Categoria não encontrada. Mostrando todas as categorias.';
        } else {
            $categoria = $cat['id'];
        }
    }

    $q = trim((string) (get_texto($get, 'q') ?? ''));
    if ($q !== '' && texto_tem_controle($q)) {
        $avisos[] = 'A busca tinha caracteres não permitidos e foi ignorada.';
        $q = '';
    }
    if (mb_strlen($q, 'UTF-8') > BUSCA_MAX) {
        $q = mb_substr($q, 0, BUSCA_MAX, 'UTF-8');
        $avisos[] = 'A busca foi limitada a '. BUSCA_MAX. ' caracteres.';
    }

    $paginaTxt = get_texto($get, 'pagina') ?? '1';
    $pagina = preg_match('/^[1-9]\d{0,6}$/', $paginaTxt) === 1 ? (int) $paginaTxt: 1;

    return [
        'filtro' => ['de' => $de, 'ate' => $ate, 'tipo' => $tipo, 'categoria' => $categoria, 'q' => $q, 'pagina' => $pagina],
        'avisos' => $avisos,
    ];
}

/**
 * Parâmetros de URL de um filtro (para links, paginação, CSV e "voltar").
 *
 * @param array{de: string, ate: string, tipo: string, categoria: ?int, q: string, pagina: int} $f
 * @return array<string, string|int>
 */
function filtro_para_query(array $f, bool $comPagina = false): array
{
    $q = ['de' => $f['de'], 'ate' => $f['ate']];
    if ($f['tipo'] !== 'todos') {
        $q['tipo'] = $f['tipo'];
    }
    if ($f['categoria'] !== null) {
        $q['categoria'] = $f['categoria'];
    }
    if ($f['q'] !== '') {
        $q['q'] = $f['q'];
    }
    if ($comPagina && $f['pagina'] > 1) {
        $q['pagina'] = $f['pagina'];
    }
    return $q;
}

function url_interna(string $pagina, array $query = []): string
{
    return $query === [] ? $pagina: $pagina. '?'. http_build_query($query, '', '&', PHP_QUERY_RFC3986);
}

/**
 * "voltar": só aceita "transacoes.php" com query string opcional,
 * e a query é reinterpretada pelo mesmo validador dos filtros (chaves fora da
 * lista são descartadas). Qualquer outra coisa (URL externa, "//host", "\",
 * esquema, outra página) cai no padrão: a lista do mês atual.
 *
 * @return array<string, string|int> parâmetros para redirecionar('transacoes.php', ...)
 */
function voltar_validado(mixed $bruto): array
{
    if (!is_string($bruto) || !mb_check_encoding($bruto, 'UTF-8')
        || preg_match('/^transacoes\.php(?:\?([^#\\\\\s]*))?$/', $bruto, $m) !== 1) {
        return [];
    }
    $consulta = [];
    parse_str($m[1] ?? '', $consulta);
    $permitidos = array_intersect_key($consulta, array_flip(['de', 'ate', 'tipo', 'categoria', 'q', 'pagina']));
    if ($permitidos === []) {
        return [];
    }
    return filtro_para_query(filtro_da_requisicao($permitidos)['filtro'], true);
}

/**
 * Chave de idempotência do formulário de nova transação (operação
 * financeira não pode duplicar por clique duplo ou reenvio).
 *
 * A chave é emitida ao mostrar o formulário e guardada na sessão. No POST:
 * - chave pendente: a operação roda e a chave passa a apontar para o id
 *   criado;
 * - chave já usada: nada é gravado de novo; a resposta é a mesma da primeira
 *   (redireciona com "Transação salva.");
 * - chave desconhecida: formulário expirado, nada é gravado.
 * A sessão em arquivo do PHP é travada por requisição, então dois POSTs
 * simultâneos da mesma sessão são atendidos um depois do outro.
 */
const FORM_CHAVES_MAX = 30;

function form_chave_emitir(): string
{
    $chave = bin2hex(random_bytes(16));
    $pendentes = is_array($_SESSION['form_pendentes'] ?? null) ? $_SESSION['form_pendentes']: [];
    $pendentes[$chave] = time();
    $_SESSION['form_pendentes'] = array_slice($pendentes, -FORM_CHAVES_MAX, null, true);
    return $chave;
}

/**
 * @return 'pendente'|'usada'|'desconhecida'
 */
function form_chave_situacao(mixed $chave): string
{
    if (!is_string($chave) || preg_match('/^[0-9a-f]{32}$/', $chave) !== 1) {
        return 'desconhecida';
    }
    if (isset($_SESSION['form_usadas'][$chave])) {
        return 'usada';
    }
    return isset($_SESSION['form_pendentes'][$chave]) ? 'pendente': 'desconhecida';
}

function form_chave_consumir(string $chave, int $resultadoId): void
{
    unset($_SESSION['form_pendentes'][$chave]);
    $usadas = is_array($_SESSION['form_usadas'] ?? null) ? $_SESSION['form_usadas']: [];
    $usadas[$chave] = $resultadoId;
    $_SESSION['form_usadas'] = array_slice($usadas, -FORM_CHAVES_MAX, null, true);
}
