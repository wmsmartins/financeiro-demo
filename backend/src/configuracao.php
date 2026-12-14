<?php

/*
 * Carga e validação da configuração (config/config.php, fora da raiz web).
 * Falta de item obrigatório ou valor fora do domínio interrompe a aplicação
 * de forma controlada. As mensagens citam só a chave e o tipo esperado,
 * nunca o valor (que pode ser a senha do banco).
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

/**
 * Lê, valida e devolve config/config.php. Chamada uma única vez, por
 * config(), na primeira leitura de configuração.
 *
 * @return array<string, mixed>
 */
function carregar_config(): array
{
    $arquivo = APP_RAIZ . '/config/config.php';
    if (!is_file($arquivo)) {
        throw new RuntimeException(
            'Arquivo config/config.php não encontrado. Copie config.example.php para config.php.'
        );
    }

    $cfg = require $arquivo;
    if (!is_array($cfg)) {
        throw new RuntimeException('config.php deve retornar um array.');
    }

    validar_config($cfg);
    return $cfg;
}

/**
 * @param array<string, mixed> $cfg
 */
function validar_config(array $cfg): void
{
    // 'int' = inteiro positivo; 'int0' = inteiro >= 0; 'texto' = string não
    // vazia; 'string' = pode ser vazia; 'lista' = lista de strings.
    $obrigatorios = [
        'db.host'                => 'texto',
        'db.porta'               => 'int',
        'db.nome'                => 'texto',
        'db.usuario'             => 'texto',
        'db.senha'               => 'string',
        'app.debug'              => 'bool',
        'app.fuso'               => 'texto',
        'app.moeda'              => 'texto',
        'app.error_log'          => 'string',
        'sessao.inatividade_min' => 'int',
        'sessao.absoluta_h'      => 'int',
        'sessao.pasta'           => 'string',
        'https.exigir'           => 'bool',
        'https.host'             => 'string',
        'https.hsts_max_age'     => 'int0',
        'rede.proxies_confiaveis' => 'lista',
        'login.max_tentativas'   => 'int',
        'login.janela_min'       => 'int',
        'metas.atencao_pct'      => 'int',
        'csv.max_linhas'         => 'int',
        'lista.por_pagina'       => 'int',
        'vitrine.ativa'          => 'bool',
    ];

    foreach ($obrigatorios as $chave => $tipo) {
        $valor = config_ler($cfg, $chave);
        $ok = match ($tipo) {
            'string' => is_string($valor),
            'texto'  => is_string($valor) && $valor !== '',
            'int'    => is_int($valor) && $valor > 0,
            'int0'   => is_int($valor) && $valor >= 0,
            'bool'   => is_bool($valor),
            'lista'  => is_array($valor) && array_is_list($valor)
                && array_filter($valor, static fn ($v): bool => !is_string($v)) === [],
        };
        if (!$ok) {
            throw new RuntimeException("Configuração inválida ou ausente: {$chave} ({$tipo}).");
        }
    }

    $faixas = [
        'db.porta'               => [1, 65535],
        'sessao.inatividade_min' => [1, 24 * 60],
        'sessao.absoluta_h'      => [1, 24 * 7],
        'login.max_tentativas'   => [1, 100],
        'login.janela_min'       => [1, 24 * 60],
        'metas.atencao_pct'      => [1, 99],
        'csv.max_linhas'         => [1, 1000000],
        'lista.por_pagina'       => [1, 200],
        'https.hsts_max_age'     => [0, 63072000],
    ];
    foreach ($faixas as $chave => [$min, $max]) {
        $valor = config_ler($cfg, $chave);
        if ($valor < $min || $valor > $max) {
            throw new RuntimeException("Configuração fora da faixa: {$chave} (de {$min} a {$max}).");
        }
    }

    if (!in_array(config_ler($cfg, 'app.fuso'), DateTimeZone::listIdentifiers(), true)) {
        throw new RuntimeException('Configuração inválida: app.fuso (use um identificador IANA, ex.: America/Sao_Paulo).');
    }
    if (config_ler($cfg, 'app.moeda') !== 'BRL') {
        throw new RuntimeException('Configuração inválida: app.moeda (só BRL é suportado).');
    }
    if (config_ler($cfg, 'https.exigir') === true
        && !preg_match('/^(?=.{1,253}$)[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*(:\d{1,5})?$/', (string) config_ler($cfg, 'https.host'))) {
        throw new RuntimeException('Configuração inválida: https.host (domínio em minúsculas, sem esquema nem barra) é obrigatório com https.exigir = true.');
    }
    foreach (config_ler($cfg, 'rede.proxies_confiaveis') as $faixa) {
        if (!faixa_ip_valida($faixa)) {
            throw new RuntimeException('Configuração inválida: rede.proxies_confiaveis (use IP ou faixa CIDR).');
        }
    }
    foreach (['app.error_log', 'sessao.pasta'] as $chave) {
        $caminho = (string) config_ler($cfg, $chave);
        if ($caminho !== '' && !caminho_absoluto($caminho)) {
            throw new RuntimeException("Configuração inválida: {$chave} deve ser um caminho absoluto.");
        }
    }
}

function caminho_absoluto(string $caminho): bool
{
    return str_starts_with($caminho, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $caminho) === 1;
}

/**
 * IP (v4 ou v6) ou faixa CIDR válida.
 */
function faixa_ip_valida(string $faixa): bool
{
    [$ip, $prefixo] = array_pad(explode('/', $faixa, 2), 2, null);
    $binario = @inet_pton((string) $ip);
    if ($binario === false || filter_var($ip, FILTER_VALIDATE_IP) === false) {
        return false;
    }
    if ($prefixo === null) {
        return true;
    }
    $max = strlen($binario) * 8;
    return preg_match('/^\d{1,3}$/', $prefixo) === 1 && (int) $prefixo <= $max;
}

/**
 * Indica se o IP pertence a uma das faixas (IP exato ou CIDR).
 *
 * @param list<string> $faixas
 */
function ip_na_lista(string $ip, array $faixas): bool
{
    if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
        return false;
    }
    $alvo = inet_pton($ip);
    foreach ($faixas as $faixa) {
        [$base, $prefixo] = array_pad(explode('/', $faixa, 2), 2, null);
        $rede = inet_pton($base);
        if ($rede === false || strlen($rede) !== strlen($alvo)) {
            continue;
        }
        $bits = $prefixo === null ? strlen($rede) * 8 : (int) $prefixo;
        $bytes = intdiv($bits, 8);
        $resto = $bits % 8;
        if (substr($alvo, 0, $bytes) !== substr($rede, 0, $bytes)) {
            continue;
        }
        if ($resto === 0) {
            return true;
        }
        $mascara = (0xFF << (8 - $resto)) & 0xFF;
        if ((ord($alvo[$bytes]) & $mascara) === (ord($rede[$bytes]) & $mascara)) {
            return true;
        }
    }
    return false;
}

/**
 * Lê uma chave no formato "grupo.item". A primeira chamada carrega e valida
 * o arquivo; as seguintes reutilizam o resultado (uma carga por requisição).
 */
function config(string $chave): mixed
{
    static $cfg = null;
    $cfg ??= carregar_config();
    return config_ler($cfg, $chave);
}

/**
 * @param array<string, mixed> $cfg
 */
function config_ler(array $cfg, string $chave): mixed
{
    $valor = $cfg;
    foreach (explode('.', $chave) as $parte) {
        if (!is_array($valor) || !array_key_exists($parte, $valor)) {
            return null;
        }
        $valor = $valor[$parte];
    }
    return $valor;
}
