<?php

/*
 * financeiro-demo | Testes unitários do núcleo (T3), sem banco e sem servidor.
 * Cobrem as funções puras: dinheiro e datas, política de senha
 *, validação da configuração e faixas de IP.
 *
 * Roda: php testes/unit/nucleo_test.php   (código de saída 0 = tudo passou)
 */

declare(strict_types=1);

require __DIR__. '/../qa/lib.php';

define('APP_INICIADA', true);
define('APP_RAIZ', dirname(__DIR__, 2). '/backend');

set_error_handler(static function (int $nivel, string $msg, string $arq, int $lin): bool {
    if ((error_reporting() & $nivel) === 0) {
        return false;
    }
    throw new ErrorException($msg, 0, $nivel, $arq, $lin);
});
date_default_timezone_set('America/Sao_Paulo');

require APP_RAIZ. '/src/configuracao.php';
require APP_RAIZ. '/src/formato.php';
require APP_RAIZ. '/src/validacao.php';

// =============================================================================
secao('U1. Valor digitado -> centavos');
// =============================================================================
$aceitos = [
    '1.234,56' => 123456, '1234,56' => 123456, '1234.56' => 123456, '1234' => 123400,
    '0,5' => 50, '0,05' => 5, '0.5' => 50, ',5' => null, '1.234' => 123400, '1.234.567,89' => 123456789,
    'R$ 1.234,56' => 123456, 'R$1234,56' => 123456, '  12,30  ' => 1230, '0' => 0, '0,00' => 0,
    '9.999.999.999,99' => 999999999999, '9999999999.99' => 999999999999, '007,10' => 710,
];
$recusados = [
    '', ' ', '-1', '-1,00', '1,234', '1.23.456', '1.2345', '12,345', '1e3', '1,2,3', 'abc', '1 234,56',
    '10.000.000.000,00', '99999999999', '1.234,5.6', '١٢٣', '+5', '1,', '1.', 'R$', '0x10', "1\n2",
];
$i = 0;
foreach ($aceitos as $entrada => $esperado) {
    $i++;
    $obtido = valor_br_para_centavos((string) $entrada);
    verificar(sprintf('U1-%02d', $i), "'{$entrada}' -> ". var_export($esperado, true), $obtido === $esperado, 'obtido '. var_export($obtido, true));
}
foreach ($recusados as $entrada) {
    $i++;
    $obtido = valor_br_para_centavos($entrada);
    verificar(sprintf('U1-%02d', $i), 'recusa '. json_encode($entrada, JSON_UNESCAPED_UNICODE), $obtido === null, 'obtido '. var_export($obtido, true));
}
verificar('U1-50', '0,10 + 0,20 = 0,30 exato (sem float)',
    valor_br_para_centavos('0,10') + valor_br_para_centavos('0,20') === valor_br_para_centavos('0,30'));

// =============================================================================
secao('U2. DECIMAL do banco <-> centavos e formatação pt-BR');
// =============================================================================
$casos = ['1234.56' => 123456, '-80.00' => -8000, '0.5' => 50, '0.05' => 5, '12.3400' => 1234, '0' => 0, '9999999999.99' => 999999999999];
$i = 0;
foreach ($casos as $dec => $cent) {
    $i++;
    verificar(sprintf('U2-%02d', $i), "decimal_para_centavos('{$dec}') = {$cent}", decimal_para_centavos((string) $dec) === $cent);
}
foreach (['1.234', 'abc', '1.2345', '', '1,00'] as $ruim) {
    $i++;
    $lancou = false;
    try {
        decimal_para_centavos($ruim);
    } catch (UnexpectedValueException) {
        $lancou = true;
    }
    verificar(sprintf('U2-%02d', $i), "decimal_para_centavos recusa '{$ruim}'", $lancou);
}
verificar('U2-20', 'centavos_para_decimal(123456) = 1234.56', centavos_para_decimal(123456) === '1234.56');
verificar('U2-21', 'centavos_para_decimal(-5) = -0.05', centavos_para_decimal(-5) === '-0.05');
verificar('U2-22', 'centavos_para_decimal(0) = 0.00', centavos_para_decimal(0) === '0.00');
verificar('U2-23', 'formatar_reais(123456) = R$ 1.234,56', formatar_reais(123456) === 'R$ 1.234,56');
verificar('U2-24', 'formatar_reais(-123456) = -R$ 1.234,56', formatar_reais(-123456) === '-R$ 1.234,56');
verificar('U2-25', 'formatar_reais(5) = R$ 0,05', formatar_reais(5) === 'R$ 0,05');
verificar('U2-26', 'formatar_reais(100000) = R$ 1.000,00', formatar_reais(100000) === 'R$ 1.000,00');
verificar('U2-27', 'formatar_reais(999999999999) = R$ 9.999.999.999,99', formatar_reais(999999999999) === 'R$ 9.999.999.999,99');
verificar('U2-28', 'centavos_para_numero_br(-123456789) = -1.234.567,89', centavos_para_numero_br(-123456789) === '-1.234.567,89');
verificar('U2-29', 'centavos_para_campo(123456) = 1234,56', centavos_para_campo(123456) === '1234,56');
verificar('U2-30', 'ida e volta: campo -> centavos -> campo', valor_br_para_centavos(centavos_para_campo(98765)) === 98765);

// =============================================================================
secao('U3. Datas');
// =============================================================================
verificar('U3-01', "data_iso('2026-12-10') válida", data_iso('2026-12-10')?->format('Y-m-d') === '2026-12-10');
foreach (['2026-02-30', '2026-13-01', '2026-1-1', '10/12/2026', '2026-12-10 ', '', '0000-00-00', '2025-02-29'] as $k => $ruim) {
    verificar(sprintf('U3-%02d', $k + 2), "data_iso recusa '{$ruim}'", data_iso($ruim) === null);
}
verificar('U3-20', "data_iso('2024-02-29') (bissexto) válida", data_iso('2024-02-29') !== null);
verificar('U3-21', 'formatar_data_br', formatar_data_br('2026-01-05') === '05/01/2026');
verificar('U3-22', 'mes_por_extenso', mes_por_extenso(new DateTimeImmutable('2026-12-10')) === 'dezembro/2026');
verificar('U3-23', 'mes_abreviado com acento', mes_abreviado(new DateTimeImmutable('2026-03-01')) === 'mar/26');
verificar('U3-24', 'hoje() é meia-noite no fuso configurado',
    hoje()->format('H:i:s') === '00:00:00' && hoje()->getTimezone()->getName() === 'America/Sao_Paulo');

// =============================================================================
secao('U4. Política de senha');
// =============================================================================
$ok = ['Doce#Caixa2026', 'senha bem longa com espaços', 'Ação-Café-Açúcar', str_repeat('a', 9). 'b', str_repeat('x', 71). 'y'];
foreach ($ok as $k => $s) {
    verificar(sprintf('U4-%02d', $k + 1), 'aceita senha válida #'. ($k + 1), problema_da_senha($s, 'admin@example.com') === null, (string) problema_da_senha($s, 'admin@example.com'));
}
$ruins = [
    ''                            => 'obrigatória',
    'curta1234'                   => 'pelo menos 10',
    str_repeat('a', 72). 'b'     => 'longa demais',
    str_repeat('ç', 37)           => 'longa demais',
    'admin@example.com'        => 'igual ao e-mail',
    'ADMIN@EXAMPLE.COM'        => 'igual ao e-mail',
    'demo123456'                  => 'fácil demais',
    'DEMO123456'                  => 'fácil demais',
    '1234567890'                  => 'fácil demais',
    'aaaaaaaaaaaa'                => 'fácil demais',
    "\xC3\x28invalid-utf8"        => 'inválidos',
];
$k = 20;
foreach ($ruins as $s => $trecho) {
    $k++;
    $p = problema_da_senha((string) $s, 'admin@example.com');
    verificar("U4-{$k}", "recusa ({$trecho})", $p !== null && str_contains($p, $trecho), (string) $p);
}
verificar('U4-40', 'usuário do e-mail ("adminfinanceiro") recusado como senha',
    problema_da_senha('adminfinanceiro', 'adminfinanceiro@example.com') !== null);
verificar('U4-41', 'senha com espaço nas pontas NÃO é aparada (10 caracteres contando espaços)',
    problema_da_senha('  abcdefg9', null) === null && problema_da_senha(' abcdefg9', null) !== null);
verificar('U4-42', 'mensagem de erro nunca repete a senha',
    !str_contains((string) problema_da_senha('demo123456', null), 'demo123456'));

// =============================================================================
secao('U5. validar_valor (mensagens por campo)');
// =============================================================================
$e = [];
verificar('U5-01', "'1.234,56' -> 123456", validar_valor(['v' => '1.234,56'], 'v', 'Valor', $e) === 123456 && $e === []);
$e = [];
validar_valor(['v' => '0,00'], 'v', 'Valor', $e);
verificar('U5-02', 'zero -> "maior que zero"', str_contains($e['v'] ?? '', 'maior que zero'));
$e = [];
validar_valor(['v' => '-5'], 'v', 'Valor', $e);
verificar('U5-03', 'negativo -> "maior que zero"', str_contains($e['v'] ?? '', 'maior que zero'));
$e = [];
validar_valor(['v' => '1,234'], 'v', 'Valor', $e);
verificar('U5-04', '3 casas -> "no máximo 2 casas"', str_contains($e['v'] ?? '', '2 casas'));
$e = [];
validar_valor(['v' => 'abc'], 'v', 'Valor', $e);
verificar('U5-05', 'texto -> "informe um valor válido"', str_contains($e['v'] ?? '', 'valor válido'));
$e = [];
validar_valor(['v' => ['1']], 'v', 'Valor', $e);
verificar('U5-06', 'array no campo -> erro, sem exceção', isset($e['v']));
$e = [];
validar_valor([], 'v', 'Valor', $e);
verificar('U5-07', 'ausente -> obrigatório', str_contains($e['v'] ?? '', 'obrigatório'));

// =============================================================================
secao('U6. Validação da configuração e faixas de IP');
// =============================================================================
$base = require APP_RAIZ. '/config/config.example.php';
$validaSemErro = static function (array $cfg): ?string {
    try {
        validar_config($cfg);
        return null;
    } catch (RuntimeException $e) {
        return $e->getMessage();
    }
};
verificar('U6-01', 'config.example.php é válido', $validaSemErro($base) === null, (string) $validaSemErro($base));
$mut = [
    'app.fuso inválido'              => ['app', 'fuso', 'Marte/Olympus'],
    'app.debug string'               => ['app', 'debug', 'false'],
    'db.porta string'                => ['db', 'porta', '3306'],
    'sessao.absoluta_h zero'         => ['sessao', 'absoluta_h', 0],
    'metas.atencao_pct 100'          => ['metas', 'atencao_pct', 100],
    'https.exigir sem host'          => ['https', 'exigir', true],
    'sessao.pasta relativa'          => ['sessao', 'pasta', 'var/sessoes'],
    'app.error_log relativo'         => ['app', 'error_log', 'logs/php.log'],
    'proxies com lixo'               => ['rede', 'proxies_confiaveis', ['10.0.0.0/33']],
    'proxies não lista'              => ['rede', 'proxies_confiaveis', ['a' => '10.0.0.1']],
    'moeda USD'                      => ['app', 'moeda', 'USD'],
];
$k = 1;
foreach ($mut as $desc => [$g, $c, $v]) {
    $k++;
    $cfg = $base;
    $cfg[$g][$c] = $v;
    $msg = $validaSemErro($cfg);
    verificar(sprintf('U6-%02d', $k), "recusa {$desc} (mensagem sem o valor)", $msg !== null && (is_array($v) || is_bool($v) || is_int($v) || !str_contains($msg, (string) $v)), (string) $msg);
}
$cfg = $base;
unset($cfg['db']['senha']);
verificar('U6-20', 'recusa db.senha ausente', $validaSemErro($cfg) !== null);
$cfg = $base;
$cfg['https']['exigir'] = true;
$cfg['https']['host'] = 'financeiro.example.com';
verificar('U6-21', 'aceita https.exigir com host válido', $validaSemErro($cfg) === null);
foreach (['https://x.com', 'x.com/a', 'X.COM', 'a b.com', ''] as $k2 => $hostRuim) {
    $cfg['https']['host'] = $hostRuim;
    verificar(sprintf('U6-%02d', 22 + $k2), "recusa https.host '{$hostRuim}'", $validaSemErro($cfg) !== null);
}
$cfg = $base;
$cfg['sessao']['pasta'] = 'C:\\app\\var\\sessoes';
$cfg['app']['error_log'] = '/home/conta/financeiro/var/log/php.log';
verificar('U6-30', 'aceita caminhos absolutos Windows e Linux', $validaSemErro($cfg) === null);

verificar('U6-40', 'ip_na_lista: IP exato', ip_na_lista('203.0.113.7', ['203.0.113.7']));
verificar('U6-41', 'ip_na_lista: CIDR /24', ip_na_lista('173.245.48.10', ['173.245.48.0/20']));
verificar('U6-42', 'ip_na_lista: fora do CIDR', !ip_na_lista('173.245.64.1', ['173.245.48.0/20']));
verificar('U6-43', 'ip_na_lista: IPv6 CIDR', ip_na_lista('2400:cb00::1', ['2400:cb00::/32']));
verificar('U6-44', 'ip_na_lista: IPv4 não casa com faixa IPv6', !ip_na_lista('10.0.0.1', ['2400:cb00::/32']));
verificar('U6-45', 'ip_na_lista: IP inválido', !ip_na_lista('10.0.0.1, 1.1.1.1', ['10.0.0.0/8']));
verificar('U6-46', 'ip_na_lista: /0 casa tudo do mesmo tipo', ip_na_lista('8.8.8.8', ['0.0.0.0/0']));

// =============================================================================
secao('U7. Metas: limiares exatos e percentuais');
// =============================================================================
require APP_RAIZ. '/src/indicadores.php';
require APP_RAIZ. '/src/csv.php';
$casosMeta = [
    [799999, 1000000, 'dentro', '79,99%'], [800000, 1000000, 'atencao', '80%'], [1000000, 1000000, 'atencao', '100%'],
    [1000100, 1000000, 'ultrapassado', '100,01%'], [0, 90000, 'dentro', '0%'], [654000, 600000, 'ultrapassado', '109%'],
    [68000, 80000, 'atencao', '85%'], [15000, 50000, 'dentro', '30%'], [100000000001, 100000000000, 'ultrapassado', 'acima de 100%'],
];
foreach ($casosMeta as $k => [$gasto, $limite, $estado, $texto]) {
    $s = meta_situacao($gasto, $limite, 80);
    verificar(sprintf('U7-%02d', $k + 1), "gasto {$gasto} / limite {$limite} -> {$estado} ({$texto})",
        $s['estado'] === $estado && $s['texto_pct'] === $texto && $s['barra'] <= 100, json_encode($s));
}
verificar('U7-20', 'décimos de %: 1/3 -> 33,3%', formatar_decimos_percentual(decimos_de_percentual(1, 3)) === '33,3%');
verificar('U7-21', 'décimos de %: 2/3 -> 66,7% (arredonda)', formatar_decimos_percentual(decimos_de_percentual(2, 3)) === '66,7%');
verificar('U7-22', 'décimos de %: total -> 100%', formatar_decimos_percentual(decimos_de_percentual(5, 5)) === '100%');
verificar('U7-23', 'décimos de %: total zero -> 0%', formatar_decimos_percentual(decimos_de_percentual(5, 0)) === '0%');
verificar('U7-24', 'formatar_resultado: +, − (U+2212) e zero sem sinal',
    formatar_resultado(27820) === '+ R$ 278,20' && formatar_resultado(-123450) === "\u{2212} R$ 1.234,50" && formatar_resultado(0) === 'R$ 0,00');
verificar('U7-25', 'formatar_valor_transacao por tipo', formatar_valor_transacao(190000, 'entrada') === '+ R$ 1.900,00'
    && formatar_valor_transacao(334000, 'despesa') === "\u{2212} R$ 3.340,00");
verificar('U7-26', 'saldo com sinal digitado: "-500,00" e "−500,00"', valor_br_com_sinal_para_centavos('-500,00') === -50000
    && valor_br_com_sinal_para_centavos("\u{2212}500,00") === -50000 && valor_br_com_sinal_para_centavos('-1,234') === null);
$json = json_para_script(['meses' => [['mes' => '2026-01', 'rotulo' => "</script><b>&'\"", 'entradas_centavos' => 1, 'despesas_centavos' => 2]]]);
verificar('U7-27', 'JSON do gráfico com JSON_HEX_*: nenhum < > & \' " cru', !preg_match('/[<>&\']/', $json) && substr_count($json, chr(92). 'u0022') === 1
    && json_decode($json, true)['meses'][0]['rotulo'] === "</script><b>&'\"");

// =============================================================================
secao('U8. CSV');
// =============================================================================
$neutros = ['=1+1' => "'=1+1", '  =1+1' => "'  =1+1", '+55' => "'+55", '-2' => "'-2", '@A' => "'@A", "\tX" => "'\tX",
    "\rX" => "'\rX", "\u{00A0}=X" => "'\u{00A0}=X", 'normal' => 'normal', 'a=b' => 'a=b', '' => ''];
$k = 0;
foreach ($neutros as $de => $para) {
    $k++;
    verificar(sprintf('U8-%02d', $k), 'neutraliza '. json_encode($de, JSON_UNESCAPED_UNICODE), csv_neutralizar_formula((string) $de) === $para);
}
verificar('U8-20', 'aspas RFC 4180', csv_campo('a;b') === '"a;b"' && csv_campo('d "x"') === '"d ""x"""' && csv_campo("l\nm") === "\"l\nm\"" && csv_campo('ok') === 'ok');
// =============================================================================
secao('U9. Vitrine: reescrita e varredura');
// =============================================================================
require APP_RAIZ. '/src/vitrine.php';
$variantes = ['transacoes.php?de=2026-01-01&ate=2026-12-10&tipo=despesa' => 'transacoes-despesas.html'];
$mapa = [
    'painel.php' => 'painel.html', 'transacoes.php?de=2026-12-01&ate=2026-12-10' => 'transacoes.html',
    'transacoes.php?de=2026-01-01&ate=2026-12-10&tipo=despesa' => 'transacoes-despesas.html',
    'transacao.php?voltar=transacoes.php' => 'transacao.html', 'transacao.php?id=131&voltar=x' => 'transacao-editar.html',
    'relatorio-csv.php?de=2026-12-01&ate=2026-12-10' => 'relatorio.csv', 'metas.php?mes=2026-11' => 'metas.html',
    'login.php' => 'painel.html', 'index.php' => 'index.html', 'desconhecida.php' => 'painel.html',
    '#conteudo' => '#conteudo', 'assets/css/app.css' => 'assets/css/app.css',
];
$k = 0;
foreach ($mapa as $de => $para) {
    $k++;
    verificar(sprintf('U9-%02d', $k), "link {$de} -> {$para}", vitrine_mapear_link($de, $variantes) === $para, vitrine_mapear_link($de, $variantes));
}
$entrada = '<head><meta charset="UTF-8"><title>x</title></head><body>'
. '<form class="cartao formulario" method="post" action="transacao.php" id="f"><input type="hidden" name="csrf" value="'. str_repeat('a', 64). '">'
. '<input type="hidden" name="voltar" value="transacoes.php?de=1"><label for="d">D</label><input id="d" name="d"><button type="submit">Salvar</button></form>'
. '<form method="post" action="logout.php"><input type="hidden" name="csrf" value="b"><button type="submit">Sair</button></form>'
. '<a class="atalho" data-periodo="mes-atual" data-de="2026-12-01" data-ate="2026-12-10" href="transacoes.php?de=2026-12-01&amp;ate=2026-12-10">Este mês</a>'
. '<a href="transacao.php?id=5&amp;voltar=transacoes.php%3Fde%3D1">Editar</a></body>';
$saidaVit = vitrine_transformar_html($entrada, $variantes);
verificar('U9-20', 'CSP em meta logo após o charset, com form-action none e sem frame-ancestors',
    str_contains($saidaVit, '<meta charset="UTF-8">'. "\n". '    <meta http-equiv="Content-Security-Policy" content="default-src &#039;self&#039;;')
    && str_contains($saidaVit, "form-action &#039;none&#039;") && !str_contains($saidaVit, 'frame-ancestors'));
verificar('U9-21', 'nenhum campo oculto, action ou method', !str_contains($saidaVit, 'type="hidden"') && !preg_match('/\s(action|method)=/', $saidaVit));
verificar('U9-22', 'formulário com classe formulario: fieldset.grupo-opcoes[disabled] > div.formulario',
    str_contains($saidaVit, '<form class="cartao formulario" id="f"><fieldset class="grupo-opcoes" disabled><div class="formulario"><label for="d">')
    && str_contains($saidaVit, '<button type="submit">Salvar</button></div></fieldset></form>'));
verificar('U9-23', 'outros formulários: só o fieldset desabilitado', str_contains($saidaVit, '<form><fieldset class="grupo-opcoes" disabled><button type="submit">Sair</button></fieldset></form>'));
verificar('U9-24', 'atalho sem data-periodo/data-de/data-ate e com link estático',
    str_contains($saidaVit, '<a class="atalho" href="transacoes.html">Este mês</a>'));
verificar('U9-25', 'link de edição vai para o exemplo estático', str_contains($saidaVit, '<a href="transacao-editar.html">Editar</a>'));
verificar('U9-26', 'varredura do resultado: nenhum achado', vitrine_varrer($saidaVit, 't.html') === [], implode(' | ', vitrine_varrer($saidaVit, 't.html')));
$sujos = [
    'csrf' => 'name="csrf"', '.php' => 'href="painel.php"', 'sessão' => 'PHPSESSID=abc', 'sessão 2' => 'financeiro_sid',
    'C:\\' => 'C:\\xampp\\htdocs', 'C:/' => 'C:/Users/x', '/home/' => '/home/conta/financeiro', 'host' => 'http://127.0.0.1:8199/',
    'e-mail' => 'fulano@example.com', 'senha demo' => 'demo123456', 'hex64' => str_repeat('ab', 32), 'form' => '<form method="get">',
    'oculto' => '<input type="hidden" name="x">', 'CPF' => '123.456.789-09', 'versão' => 'PHP/8.2.12',
];
$k = 30;
foreach ($sujos as $desc => $trechoSujo) {
    $k++;
    verificar("U9-{$k}", "varredura acusa {$desc}", vitrine_varrer('<p>'. $trechoSujo. '</p>', 'x.html') !== []);
}
verificar('U9-60', 'varredura aceita o e-mail demo e https://', vitrine_varrer('<p>demo@example.com https://example.com/a</p>', 'x.html') === []);
// 11 dígitos seguidos (formato de CPF e do usuário Windows da máquina).
verificar('U9-61', 'varredura acusa 11 dígitos seguidos', vitrine_varrer('log em C-Users-12345678901-AppData', 'x.html') !== []);
verificar('U9-62', '...mas não 10 nem 12 dígitos (centavos do JSON até 12 dígitos)',
    vitrine_varrer('{"entradas_centavos":1234567890,"x":999999999999}', 'x.html') === []);
verificar('U9-63', 'modo asset: comentário sem dado sensível não é achado',
    vitrine_varrer('/* Contrato com o layout das páginas */', 'app.css', ['demo@example.com'], true) === []);
verificar('U9-64', 'modo asset: caminho, e-mail, host e 11 dígitos são achados',
    count(vitrine_varrer("/* C:\\Users\\x fulano@example.com 127.0.0.1 12345678901 */", 'app.js', ['demo@example.com'], true)) === 4);
verificar('U9-65', 'modo asset: menção a arquivo .php também é achado',
    count(vitrine_varrer('/* ver views/layout.php */', 'app.css', ['demo@example.com'], true)) === 1);
verificar('U9-66', 'padrões extras da configuração local: acusa o termo fictício, em página e em asset',
    vitrine_varrer('<p>Organizacao Ficticia</p>', 'x.html', ['demo@example.com'], false, ['#organizacao ficticia#i']) !== []
    && vitrine_varrer('/* organizacao ficticia */', 'a.css', ['demo@example.com'], true, ['#organizacao ficticia#i']) !== []);
verificar('U9-67', 'sem padrões extras o mesmo termo passa (a regra só vem da configuração local)',
    vitrine_varrer('<p>Organizacao Ficticia</p>', 'x.html') === []);
verificar('U9-68', 'padrão extra inválido: falha fechada (vira achado)',
    vitrine_varrer('<p>x</p>', 'x.html', ['demo@example.com'], false, ['#(sem fechar']) !== []);

$ex = vitrine_extras_normalizar(null);
verificar('U9-69', 'extras ausente: lista vazia + aviso de configuração inválida',
    $ex['extras'] === [] && count($ex['avisos']) === 1 && str_contains($ex['avisos'][0], 'configuração inválida, usando lista vazia'));
$ex = vitrine_extras_normalizar('#x#');
verificar('U9-70', 'extras que não é lista (string): lista vazia + aviso de configuração inválida',
    $ex['extras'] === [] && count($ex['avisos']) === 1 && str_contains($ex['avisos'][0], 'configuração inválida'));
$ex = vitrine_extras_normalizar(['a' => '#x#']);
verificar('U9-71', 'extras que não é lista (chaves): lista vazia + aviso',
    $ex['extras'] === [] && str_contains($ex['avisos'][0] ?? '', 'configuração inválida'));
$ex = vitrine_extras_normalizar([]);
verificar('U9-72', 'extras vazio: aviso de que a varredura não verá termos institucionais, citando VITRINE_EXTRAS_JSON',
    $ex['extras'] === [] && count($ex['avisos']) === 1
    && str_contains($ex['avisos'][0], 'NÃO verá termos institucionais') && str_contains($ex['avisos'][0], 'VITRINE_EXTRAS_JSON'));
$ex = vitrine_extras_normalizar(['#organizacao#i', '#(sem fechar', 5]);
verificar('U9-73', 'item inválido (regex quebrada, não-string): ignorado com aviso, válido preservado, sem warning vazando',
    $ex['extras'] === ['#organizacao#i'] && count($ex['avisos']) === 2 && !str_contains(implode('|', $ex['avisos']), 'NÃO verá'));
$ex = vitrine_extras_normalizar(['#(sem fechar']);
verificar('U9-74', 'só itens inválidos: ignora e também avisa que a varredura fica sem termos',
    $ex['extras'] === [] && count($ex['avisos']) === 2 && str_contains($ex['avisos'][1], 'NÃO verá'));
$ex = vitrine_extras_normalizar(['#organizacao#i']);
verificar('U9-75', 'extras válido: sem avisos', $ex === ['extras' => ['#organizacao#i'], 'avisos' => []]);

// =============================================================================
secao('U10. Participação nos relatórios (D-T7-03)');
// =============================================================================
$part = [[1, 1000000, '<0,1%'], [0, 1000000, '0%'], [999999, 1000000, '>99,9%'], [5, 5, '100%'], [1, 3, '33,3%'],
    [1, 2000, '0,1%'], [1, 2001, '<0,1%'], [0, 0, '0%'], [788, 1000, '78,8%']];
foreach ($part as $k => [$a, $b, $esperado]) {
    verificar(sprintf('U10-%02d', $k + 1), "{$a} de {$b} -> {$esperado}", formatar_participacao($a, $b) === $esperado, formatar_participacao($a, $b));
}

verificar('U8-21', 'linha de despesa: valor positivo e com sinal, data BR, CRLF',
    csv_linha_transacao(['data' => '2026-12-04', 'tipo' => 'despesa', 'categoria' => 'Ingredientes', 'descricao' => '=x', 'valor' => 334000])
    === "04/12/2026;Despesa;Ingredientes;'=x;3340,00;-3340,00\r\n");

resumo_e_sair();
