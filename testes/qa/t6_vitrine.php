<?php

/*
 * financeiro-demo | QA T6 - gerador da vitrine estática: travas do gerador, geração válida e VARREDURA
 * INDEPENDENTE da pasta gerada (não usa as funções do próprio gerador).
 *
 * Pré-condições (run_t3.sh): banco de QA recém-reimportado com o seed demo;
 * QA_APP_VITRINE = cópia do backend com vitrine.ativa = true; QA_APP = cópia
 * com vitrine.ativa = false. Grava a vitrine em QA_VITRINE_SAIDA.
 *
 * Roda: php testes/qa/t6_vitrine.php   (código de saída 0 = tudo passou)
 */

declare(strict_types=1);

require __DIR__. '/lib.php';

$APP = getenv('QA_APP') ?: '';
$APPV = getenv('QA_APP_VITRINE') ?: '';
$SAIDA = getenv('QA_VITRINE_SAIDA') ?: '';
$PHP = getenv('PHP_BIN_QA') ?: PHP_BINARY;
$RAIZ = dirname(__DIR__, 2);
if ($APPV === '' || $SAIDA === '' || !is_file($APPV. '/bin/gerar-vitrine.php')) {
    fwrite(STDERR, "QA_APP_VITRINE/QA_VITRINE_SAIDA inválidos\n");
    exit(2);
}

/**
 * @param list<string> $args
 * @return array{codigo: int, saida: string, erro: string}
 */
function gerar(string $app, array $args, ?string $entrada = "demo123456\n"): array
{
    global $PHP;
    $p = proc_open(array_merge([$PHP, $app. '/bin/gerar-vitrine.php'], $args), [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if ($entrada !== null) {
        fwrite($pipes[0], $entrada);
    }
    fclose($pipes[0]);
    $saida = (string) stream_get_contents($pipes[1]);
    $erro = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return ['codigo' => proc_close($p), 'saida' => $saida, 'erro' => $erro];
}

/** @return list<string> */
function arquivos(string $raiz): array
{
    $lista = [];
    if (!is_dir($raiz)) {
        return $lista;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $lista[] = str_replace('\\', '/', substr($f->getPathname(), strlen($raiz) + 1));
    }
    sort($lista);
    return $lista;
}

// =============================================================================
secao('VA. Travas do gerador');
// =============================================================================
$tmpSaida = $SAIDA. '-travas';
$r = gerar($APP, ['--saida='. $tmpSaida]);
verificar('VA01', 'vitrine.ativa = false -> código 2, nada gravado', $r['codigo'] === 2 && !is_dir($tmpSaida) && str_contains($r['erro'], 'vitrine.ativa'), trim($r['erro']));
$r = gerar($APPV, ['--saida='. $tmpSaida, '--senha=demo123456'], null);
verificar('VA02', 'senha por argumento recusada -> código 2', $r['codigo'] === 2);
$r = gerar($APPV, ['--saida='. $tmpSaida], "senha errada 123\n");
verificar('VA03', 'senha errada -> código 2, nada gravado', $r['codigo'] === 2 && !is_dir($tmpSaida), trim($r['erro']));
limpar_tentativas();
db_exec("INSERT INTO usuarios (nome, email, senha_hash) VALUES ('Cliente', 'admin@cliente.test', '\$2y\$10\$abcdefghijklmnopqrstuv')");
$r = gerar($APPV, ['--saida='. $tmpSaida]);
verificar('VA04', 'banco com outro usuário (não é o seed demo) -> recusado', $r['codigo'] === 2 && !is_dir($tmpSaida) && str_contains($r['erro'], 'seed demo'));
db_exec("DELETE FROM usuarios WHERE email = 'admin@cliente.test'");
$cfg = $APPV. '/config/config.php';
$cfgOriginal = (string) file_get_contents($cfg);
file_put_contents($cfg, str_replace("'host' => '127.0.0.1'", "'host' => '10.20.30.40'", $cfgOriginal));
$r = gerar($APPV, ['--saida='. $tmpSaida]);
verificar('VA05', 'db.host não local -> recusado antes de conectar', $r['codigo'] === 2 && str_contains($r['erro'], 'não é local'), trim($r['erro']));
file_put_contents($cfg, $cfgOriginal);
mkdir($tmpSaida, 0700, true);
file_put_contents($tmpSaida. '/importante.txt', 'não apagar');
$r = gerar($APPV, ['--saida='. $tmpSaida]);
verificar('VA06', 'pasta de saída com conteúdo alheio -> recusada e preservada',
    $r['codigo'] === 2 && file_get_contents($tmpSaida. '/importante.txt') === 'não apagar');
unlink($tmpSaida. '/importante.txt');
rmdir($tmpSaida);

// Assets copiados também passam pela varredura do gerador.
$plantado = $APPV. '/public/assets/js/plantado.js';
foreach ([
    'VA07' => ['// log em C:/Users/x/AppData/Local/Temp/log.txt', 'caminho Windows num asset'],
    'VA08' => ['var usuario = "12345678901";', '11 dígitos seguidos num asset'],
    'VA09' => ['/* contato: fulano@example.com */', 'e-mail real num asset'],
] as $id => [$conteudo, $desc]) {
    file_put_contents($plantado, $conteudo. "\n");
    $r = gerar($APPV, ['--saida='. $tmpSaida]);
    verificar($id, "{$desc} -> código 3, nada gravado, achado citado", $r['codigo'] === 3 && !is_dir($tmpSaida)
        && str_contains($r['erro'], 'assets/js/plantado.js') && glob($tmpSaida. '.gerando-*') === [], trim($r['erro']));
}
unlink($plantado);
limpar_tentativas();

// Padrões proibidos extras (config local, não versionada): termo fictício num asset.
$cfgOriginal = (string) file_get_contents($cfg);
$comExtra = preg_replace('/return (array \(.*\));\s*$/s',
    '$c = $1; $c["vitrine"]["padroes_proibidos_extras"] = ["#organizacao-ficticia#i"]; return $c;', $cfgOriginal);
file_put_contents($cfg, (string) $comExtra);
file_put_contents($plantado, "/* organizacao-ficticia */". PHP_EOL);
$r = gerar($APPV, ['--saida='. $tmpSaida]);
verificar('VA10', 'padrão extra da config local acusa termo fictício num asset -> código 3, nada gravado',
    $comExtra !== null && $comExtra !== $cfgOriginal && $r['codigo'] === 3 && !is_dir($tmpSaida) && str_contains($r['erro'], 'padrão local proibido'), trim($r['erro']));
verificar('VA10b', 'com 1 padrão extra válido o gerador NÃO imprime aviso de lista vazia/inválida', !str_contains($r['erro'], 'AVISO:'), trim($r['erro']));
file_put_contents($cfg, $cfgOriginal);
unlink($plantado);
limpar_tentativas();

// QA R3 (T8R-B1): item inválido é ignorado COM aviso (não aborta) e o válido continua valendo.
$comInvalido = preg_replace('/return (array \(.*\));\s*$/s',
    '$c = $1; $c["vitrine"]["padroes_proibidos_extras"] = ["#(sem fechar", "#organizacao-ficticia#i"]; return $c;', $cfgOriginal);
file_put_contents($cfg, (string) $comInvalido);
file_put_contents($plantado, "/* organizacao-ficticia */". PHP_EOL);
$r = gerar($APPV, ['--saida='. $tmpSaida]);
verificar('VA11', 'item extra inválido -> aviso "item #1 ... não é uma expressão regular válida"; o válido ainda acusa o termo (código 3, nada gravado)',
    $comInvalido !== null && $r['codigo'] === 3 && !is_dir($tmpSaida) && str_contains($r['erro'], 'item #1')
    && str_contains($r['erro'], 'padrão local proibido') && !str_contains($r['erro'], 'NÃO verá'), trim($r['erro']));
file_put_contents($cfg, $cfgOriginal);
unlink($plantado);
limpar_tentativas();

// QA R3 (T8-A2): CSS e SVG copiados também são varridos (VA07-09 cobrem JS).
foreach ([
    'VA12' => ['/assets/css/plantado.css', '/* build em /home/conta/app */', 'caminho de servidor num CSS'],
    'VA13' => ['/assets/img/plantado.svg', '<svg><!-- 127.0.0.1 --></svg>', 'host local num SVG'],
    'VA14' => ['/assets/css/plantado2.css', '/* ver views/layout.php */', 'menção a .php num CSS (modo asset)'],
] as $id => [$rel, $conteudo, $desc]) {
    file_put_contents($APPV. '/public'. $rel, $conteudo. "\n");
    $r = gerar($APPV, ['--saida='. $tmpSaida]);
    verificar($id, "{$desc} -> código 3, nada gravado, achado citado", $r['codigo'] === 3 && !is_dir($tmpSaida)
        && str_contains($r['erro'], ltrim(substr($rel, 1), '/')) && glob($tmpSaida. '.gerando-*') === [], trim($r['erro']));
    unlink($APPV. '/public'. $rel);
    limpar_tentativas();
}

// =============================================================================
secao('VB. Geração válida');
// =============================================================================
$r = gerar($APPV, ['--saida='. $SAIDA]);
verificar('VB01', 'geração -> código 0 com a pasta informada e aviso de que nada foi publicado',
    $r['codigo'] === 0 && str_contains($r['saida'], 'Nada foi publicado'), trim($r['erro']. $r['saida']));
// QA R3 (T8R-B1): os avisos do gerador ficam visíveis e coerentes com VITRINE_EXTRAS_JSON do run_t3.sh.
$nExtras = (int) (getenv('QA_VITRINE_EXTRAS_N') ?: '0');
if ($nExtras > 0) {
    verificar('VB01b', "com {$nExtras} padrões extras vindos de VITRINE_EXTRAS_JSON: nenhum AVISO na saída de erro do gerador",
        !str_contains($r['erro'], 'AVISO:'), trim($r['erro']));
} else {
    verificar('VB01b', 'sem VITRINE_EXTRAS_JSON: o gerador avisa que a varredura NÃO verá termos institucionais (e não aborta)',
        str_contains($r['erro'], 'NÃO verá termos institucionais') && $r['codigo'] === 0, trim($r['erro']));
}
if (trim($r['erro']) !== '') {
    echo '  [INFO] saída de erro do gerador na geração válida: ', trim($r['erro']), PHP_EOL;
}
$lista = arquivos($SAIDA);
$htmls = array_values(array_filter($lista, static fn (string $f): bool => str_ends_with($f, '.html')));
$esperadas = ['ajuda.html', 'categorias.html', 'configuracoes.html', 'index.html', 'metas.html', 'painel.html', 'relatorios.html',
    'transacao-editar.html', 'transacao.html', 'transacoes-despesas.html', 'transacoes.html'];
verificar('VB02', '11 páginas HTML esperadas', $htmls === $esperadas, implode(',', $htmls));
verificar('VB03', 'assets copiados idênticos (CSS, JS, ícone)',
    in_array('assets/css/app.css', $lista, true) && in_array('assets/js/app.js', $lista, true) && in_array('assets/js/grafico.js', $lista, true)
    && in_array('assets/img/icone.svg', $lista, true)
    && sha1_file($SAIDA. '/assets/js/app.js') === sha1_file($RAIZ. '/backend/public/assets/js/app.js')
    && sha1_file($SAIDA. '/assets/css/app.css') === sha1_file($RAIZ. '/backend/public/assets/css/app.css'));
verificar('VB04', '.nojekyll, marcador e relatorio.csv presentes', in_array('.nojekyll', $lista, true) && in_array('.vitrine-gerada', $lista, true) && in_array('relatorio.csv', $lista, true));
verificar('VB04b', 'marcador sem caminho nem nome de arquivo .php', !preg_match('#\.php|[A-Za-z]:[\\/]|/home/#', (string) file_get_contents($SAIDA. '/.vitrine-gerada')));
verificar('VB05', 'nenhum arquivo .php/.phtml/.phar/.inc nem .htaccess', preg_grep('/\.(php|phtml|phar|inc)$|\.htaccess$/i', $lista) === []);
verificar('VB06', 'só extensões de site estático', preg_grep('/\.(html|css|js|svg|csv|png|jpg|webp|ico|woff2)$|^\.nojekyll$|^\.vitrine-gerada$/', $lista) === $lista);
verificar('VB07', 'sessão do gerador encerrada (logout) e nenhuma tentativa de login pendente', contagem('tentativas_login') === 0);

// =============================================================================
secao('VC. Varredura independente da vitrine');
// =============================================================================
$cspEsperada = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'none'; form-action 'none'";
$proibidos = [
    '.php'          => '#\.php\b#i',
    'csrf'          => '#csrf#i',
    'PHPSESSID'     => '#PHPSESSID#i',
    'financeiro_sid' => '#financeiro_sid#i',
    'C:\\ ou C:/'   => '#\b[A-Za-z]:[\\\\/](?!/)#',
    '/home/'        => '#/home/|/var/www/|/tmp/#',
    '127.0.0.1'     => '#127\.0\.0\.1|localhost#i',
    'token 64 hex'  => '#\b[0-9a-f]{64}\b#i',
    'senha demo'    => '#demo123456#',
    'campo oculto'  => '#type="hidden"#i',
    'chave'         => '#name="chave"#',
    'scratchpad/QA' => '#scratchpad|qa-t\d|mysql-qa#i',
    '11 dígitos'    => '#(?<!\d)\d{11}(?!\d)#',
];
$i = 0;
foreach ($lista as $arquivo) {
    $conteudo = (string) file_get_contents($SAIDA. '/'. $arquivo);
    $ehTexto = preg_match('/\.(html|csv)$/', $arquivo) === 1;
    if (!$ehTexto && !preg_match('/\.(css|js|svg)$/', $arquivo) && $arquivo !== '.vitrine-gerada') {
        continue;
    }
    $regras = $ehTexto ? $proibidos: array_intersect_key($proibidos, array_flip(['C:\\ ou C:/', '/home/', '127.0.0.1', 'csrf', 'PHPSESSID', 'senha demo', 'scratchpad/QA', '11 dígitos', 'token 64 hex', 'financeiro_sid']));
    foreach ($regras as $nome => $regex) {
        $i++;
        if (preg_match($regex, $conteudo, $m) === 1) {
            verificar(sprintf('VC%03d', $i), "{$arquivo} sem {$nome}", false, 'achado: '. $m[0]);
        }
    }
    if (preg_match_all('#[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}#', $conteudo, $em) > 0) {
        verificar("VC-email-{$arquivo}", "{$arquivo} sem e-mail real", false, implode(',', array_unique($em[0])));
    }
}
verificar('VC900', 'varredura completa dos arquivos de texto sem nenhum achado (itens reprovados aparecem acima)', true);
$js = (string) file_get_contents($SAIDA. '/assets/js/app.js');
if (preg_match_all('#\b[a-z_]+\.php\b#', $js, $mjs) > 0) {
    echo '  [INFO] assets/js/app.js cita nomes de arquivo PHP só em comentários: ', implode(', ', array_unique($mjs[0])), PHP_EOL;
}

foreach ($htmls as $arquivo) {
    $h = (string) file_get_contents($SAIDA. '/'. $arquivo);
    $erros = [];
    if (!str_contains($h, '<p class="faixa-demo" role="note"><strong>Demonstração somente leitura com dados fictícios.</strong>')) {
        $erros[] = 'sem faixa';
    }
    if (!preg_match('#<meta http-equiv="Content-Security-Policy" content="([^"]*)">#', $h, $m)
        || html_entity_decode($m[1], ENT_QUOTES) !== $cspEsperada) {
        $erros[] = 'CSP ausente ou diferente';
    }
    $forms = preg_match_all('#<form\b[^>]*>#', $h);
    $fieldsets = preg_match_all('#<form\b[^>]*><fieldset class="grupo-opcoes" disabled>#', $h);
    if ($forms !== $fieldsets) {
        $erros[] = "formulários sem fieldset desabilitado ({$fieldsets}/{$forms})";
    }
    if (preg_match('#<form\b[^>]*\b(action|method)=#', $h)) {
        $erros[] = 'form com action/method';
    }
    if (preg_match('#\bdata-periodo=#', $h)) {
        $erros[] = 'atalho com data-periodo';
    }
    if (preg_match('#<script(?![^>]*\bsrc=)(?![^>]*type="application/json")[^>]*>#', $h) || preg_match('#\s(on[a-z]+|style)=#i', $h)) {
        $erros[] = 'script/estilo inline';
    }
    preg_match_all('#\b(?:href|src)="([^"]*)"#', $h, $links);
    foreach (array_unique($links[1]) as $link) {
        if ($link === '' || str_starts_with($link, '#')) {
            continue;
        }
        if (preg_match('#^[a-z]+:#i', $link) || str_starts_with($link, '/')) {
            $erros[] = "link absoluto/externo {$link}";
            continue;
        }
        if (!is_file($SAIDA. '/'. explode('#', explode('?', $link)[0])[0])) {
            $erros[] = "link quebrado {$link}";
        }
    }
    verificar('VD-'. $arquivo, "{$arquivo}: faixa, CSP em meta, formulários desabilitados, sem inline, todos os links internos existem",
        $erros === [], implode('; ', $erros));
}
$painel = (string) file_get_contents($SAIDA. '/painel.html');
verificar('VE01', 'painel da vitrine traz o oráculo do seed (R$ 9.848,20 / R$ 9.570,00 / + R$ 278,20) e o JSON do gráfico',
    str_contains($painel, 'R$ 9.848,20') && str_contains($painel, 'R$ 9.570,00') && str_contains($painel, '+ R$ 278,20')
    && str_contains($painel, '<script type="application/json" id="dados-fluxo">{"meses":['));
verificar('VE02', 'index.html = painel.html', (string) file_get_contents($SAIDA. '/index.html') === $painel);
verificar('VE03', 'exemplo filtrado só com despesas', !str_contains((string) file_get_contents($SAIDA. '/transacoes-despesas.html'), 'etiqueta--entrada">Entrada'));
verificar('VE04', 'links "Exportar CSV" apontam para relatorio.csv e atalhos para páginas estáticas',
    str_contains((string) file_get_contents($SAIDA. '/relatorios.html'), 'id="exportar-csv" href="relatorio.csv"')
    && str_contains((string) file_get_contents($SAIDA. '/transacoes.html'), '<a class="atalho" href="transacoes.html"'));
$csv = (string) file_get_contents($SAIDA. '/relatorio.csv');
verificar('VE05', 'relatorio.csv com BOM e cabeçalho esperado', str_starts_with($csv, "\xEF\xBB\xBFData;Tipo;Categoria;Descrição;Valor;Valor com sinal\r\n"));
verificar('VE06', 'configurações: saldo inicial com data-valor="com-sinal" (pedido do javascript)',
    str_contains((string) file_get_contents($SAIDA. '/configuracoes.html'), 'data-valor="com-sinal"'));
verificar('VE07', 'usuário do cabeçalho é o demo fictício e não há e-mail', str_contains($painel, '<span>Usuário Demonstração</span>'));

// =============================================================================
secao('VF. Regerar por cima de uma vitrine anterior');
// =============================================================================
$antes = sha1_file($SAIDA. '/ajuda.html');
$r = gerar($APPV, ['--saida='. $SAIDA]);
verificar('VF01', 'regerar sobre vitrine com marcador -> código 0, mesma lista de arquivos', $r['codigo'] === 0 && arquivos($SAIDA) === $lista);
verificar('VF02', 'nenhuma pasta de trabalho sobrando ao lado da saída', glob($SAIDA. '.gerando-*') === []);
verificar('VF03', 'ajuda estável entre gerações', sha1_file($SAIDA. '/ajuda.html') === $antes);

resumo_e_sair();
