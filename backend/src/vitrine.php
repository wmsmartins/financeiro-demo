<?php

/*
 * Vitrine estática somente leitura. Funções puras usadas por bin/gerar-vitrine.php: recebem o
 * HTML que a própria aplicação gerou e devolvem a versão estática.
 *
 * - links .php viram .html (ou o CSV de exemplo);
 * - todo campo oculto sai (token CSRF, chave de idempotência, "voltar" com
 *   caminho .php, ids);
 * - todo formulário perde action/method e ganha um fieldset desabilitado
 *   (marcação de frontend/prototipo/estados.html);
 * - os atalhos de período perdem data-periodo/data-de/data-ate, para o
 *   app.js não tentar enviar o filtro;
 * - a CSP vai em <meta> (o GitHub Pages não deixa enviar cabeçalho), igual à
 *   da aplicação, menos frame-ancestors (não funciona em meta) e com
 *   form-action 'none' (nenhum formulário pode enviar).
 *
 * A marcação da aplicação é conhecida e gerada pelas views deste projeto, por
 * isso a reescrita usa expressões regulares sobre ela; a varredura final
 * (vitrine_varrer) confere o resultado de forma independente.
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

const VITRINE_CSP = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; "
. "object-src 'none'; base-uri 'none'; form-action 'none'";

/** Página .php => arquivo estático. */
const VITRINE_PAGINAS = [
    'index.php'         => 'index.html',
    'login.php'         => 'painel.html',
    'painel.php'        => 'painel.html',
    'transacoes.php'    => 'transacoes.html',
    'transacao.php'     => 'transacao.html',
    'categorias.php'    => 'categorias.html',
    'relatorios.php'    => 'relatorios.html',
    'relatorio-csv.php' => 'relatorio.csv',
    'metas.php'         => 'metas.html',
    'configuracoes.php' => 'configuracoes.html',
    'ajuda.php'         => 'ajuda.html',
];

/**
 * Destino estático de um link da aplicação.
 *
 * @param array<string, string> $variantes "pagina.php?query exata" => arquivo
 *        (ex.: o exemplo filtrado de transações)
 */
function vitrine_mapear_link(string $href, array $variantes = []): string
{
    if ($href === '' || str_starts_with($href, '#') || str_starts_with($href, 'assets/')) {
        return $href;
    }
    if (isset($variantes[$href])) {
        return $variantes[$href];
    }
    $pagina = explode('?', $href, 2)[0];
    $query = [];
    parse_str(explode('?', $href, 2)[1] ?? '', $query);
    if ($pagina === 'transacao.php' && isset($query['id'])) {
        return 'transacao-editar.html';
    }
    if (isset(VITRINE_PAGINAS[$pagina])) {
        return VITRINE_PAGINAS[$pagina];
    }
    // Qualquer outro destino interno (não deveria existir) cai no painel.
    return preg_match('#^[a-z][a-z0-9-]*\.php#', $href) === 1 ? 'painel.html': $href;
}

/**
 * Converte uma página da aplicação em página da vitrine.
 *
 * @param array<string, string> $variantes ver vitrine_mapear_link()
 */
function vitrine_transformar_html(string $html, array $variantes = []): string
{
    // CSP em <meta>, logo depois do charset.
    $html = preg_replace(
        '#(<meta charset="UTF-8">)#',
        '$1'. "\n". '    <meta http-equiv="Content-Security-Policy" content="'. htmlspecialchars(VITRINE_CSP, ENT_QUOTES, 'UTF-8'). '">',
        $html,
        1
    ) ?? $html;

    // Campos ocultos: token CSRF, chave de idempotência, "voltar", ids, ação.
    $html = preg_replace('#\s*<input type="hidden"[^>]*>#', '', $html) ?? $html;

    // Formulários: sem action/method, conteúdo num fieldset desabilitado.
    $html = preg_replace_callback('#<form\b([^>]*)>(.*?)</form>#s', static function (array $m): string {
        $atributos = preg_replace('#\s(?:action|method)="[^"]*"#', '', $m[1]) ?? $m[1];
        $ehFormulario = preg_match('#\bclass="[^"]*\bformulario\b#', $atributos) === 1;
        $abre = '<fieldset class="grupo-opcoes" disabled>'. ($ehFormulario ? '<div class="formulario">': '');
        $fecha = ($ehFormulario ? '</div>': ''). '</fieldset>';
        return '<form'. $atributos. '>'. $abre. $m[2]. $fecha. '</form>';
    }, $html) ?? $html;

    // Atalhos de período: só o link (o app.js enviaria o filtro).
    $html = preg_replace('#\s(?:data-periodo|data-de|data-ate)="[^"]*"#', '', $html) ?? $html;

    // Links internos .php -> .html.
    $html = preg_replace_callback('#\bhref="([^"]*)"#', static function (array $m) use ($variantes): string {
        $original = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return 'href="'. htmlspecialchars(vitrine_mapear_link($original, $variantes), ENT_QUOTES, 'UTF-8'). '"';
    }, $html) ?? $html;

    return $html;
}

/**
 * Normaliza vitrine.padroes_proibidos_extras e devolve os avisos a exibir.
 * Nunca falha: lista ausente/inválida ou vazia gera aviso e segue (a lista
 * vazia é o padrão do config.example.php). Item que não é string ou não é
 * expressão regular válida é ignorado com aviso.
 *
 * @return array{extras: list<string>, avisos: list<string>}
 */
function vitrine_extras_normalizar(mixed $bruto): array
{
    $avisos = [];
    if (!is_array($bruto) || !array_is_list($bruto)) {
        return ['extras' => [], 'avisos' => [
            'AVISO: vitrine.padroes_proibidos_extras ausente ou não é uma lista: configuração inválida, usando lista vazia.',
        ]];
    }
    $extras = [];
    foreach ($bruto as $i => $item) {
        if (!is_string($item) || $item === '' || @preg_match($item, '') === false) {
            $avisos[] = 'AVISO: item #'. ($i + 1). ' de vitrine.padroes_proibidos_extras não é uma expressão regular válida; ignorado.';
            continue;
        }
        $extras[] = $item;
    }
    if ($extras === []) {
        $avisos[] = 'AVISO: nenhum padrão proibido extra configurado: a varredura NÃO verá termos institucionais. '
            . 'Passe os termos em vitrine.padroes_proibidos_extras do config.php local (ou VITRINE_EXTRAS_JSON em testes/qa/run_t3.sh).';
    }
    return ['extras' => $extras, 'avisos' => $avisos];
}

/**
 * Varredura de publicação. Devolve a lista de achados;
 * vazia = pode publicar. $permitirEmails: e-mails fictícios aceitos (o do
 * usuário demo, se aparecer).
 *
 * $ehAsset = true (CSS, JS, SVG, marcador): valem todas as regras de dado
 * sensível, inclusive a de menção a arquivo ".php"; ficam de fora só as duas
 * estruturais de página HTML (campo oculto, formulário que envia).
 *
 * $padroesExtras: expressões regulares proibidas adicionais, vindas da
 * configuração local não versionada (vitrine.padroes_proibidos_extras).
 *
 * @param list<string> $permitirEmails
 * @param list<string> $padroesExtras
 * @return list<string>
 */
function vitrine_varrer(string $conteudo, string $arquivo, array $permitirEmails = ['demo@example.com'], bool $ehAsset = false, array $padroesExtras = []): array
{
    $regras = [
        'menção a arquivo .php'                 => '#\.php\b#i',
        'token ou campo CSRF'                   => '#csrf#i',
        'cookie/id de sessão'                   => '#PHPSESSID|financeiro_sid|\bsess_[a-z0-9]{8,}#i',
        'chave de idempotência'                 => '#name="chave"#',
        'valor hexadecimal de 64 caracteres'    => '#\b[0-9a-f]{64}\b#i',
        'caminho Windows'                       => '#\b[A-Za-z]:[\\\\/](?!/)#',
        'caminho de servidor Linux'             => '#/(?:home|var/www|var/lib|tmp|root|usr)/#',
        'host local ou porta de desenvolvimento' => '#127\.0\.0\.1|localhost|:\d{4,5}/#i',
        'versão do PHP/servidor'                => '#PHP/\d|X-Powered-By|Apache/\d|nginx/\d#i',
        'senha do usuário demo'                 => '#demo123456#',
        'formulário que envia'                  => '#<form\b[^>]*\b(?:action|method)=#i',
        'campo oculto'                          => '#<input type="hidden"#i',
        'CPF'                                   => '#\b\d{3}\.\d{3}\.\d{3}-\d{2}\b#',
        // 11 dígitos seguidos: formato de CPF sem pontuação; também é o
        // formato do usuário Windows da máquina de geração, que aparece em
        // caminhos de log.
        '11 dígitos seguidos (CPF ou usuário)'  => '#(?<!\d)\d{11}(?!\d)#',
    ];
    if ($ehAsset) {
        unset($regras['campo oculto'], $regras['formulário que envia']);
    }
    foreach (array_values($padroesExtras) as $i => $padrao) {
        $regras['padrão local proibido #'. ($i + 1)] = (string) $padrao;
    }
    $achados = [];
    foreach ($regras as $descricao => $regex) {
        $r = @preg_match($regex, $conteudo, $m);
        if ($r === false) {
            $achados[] = "{$arquivo}: {$descricao} (expressão inválida na configuração)";
        } elseif ($r === 1) {
            $achados[] = "{$arquivo}: {$descricao} (\"". mb_substr($m[0], 0, 40, 'UTF-8'). '")';
        }
    }
    if (preg_match_all('#[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}#', $conteudo, $emails) > 0) {
        foreach (array_unique($emails[0]) as $email) {
            if (!in_array(strtolower($email), $permitirEmails, true)) {
                $achados[] = "{$arquivo}: e-mail ({$email})";
            }
        }
    }
    return $achados;
}
