<?php

/*
 * Dados confiáveis da requisição e do ambiente:
 * - HTTPS e IP do cliente: só REMOTE_ADDR, salvo quando a conexão vem de um
 *   proxy listado em rede.proxies_confiaveis;
 * - redirecionamento HTTP -> HTTPS e HSTS quando https.exigir;
 * - log de erros e sessões em pastas fora da raiz web.
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

function remote_addr(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
}

function veio_de_proxy_confiavel(): bool
{
    $faixas = config('rede.proxies_confiaveis');
    return $faixas !== [] && ip_na_lista(remote_addr(), $faixas);
}

/**
 * A requisição chegou por HTTPS? X-Forwarded-Proto só vale vindo de proxy
 * confiável; vindo direto do cliente, é ignorado.
 */
function requisicao_https(): bool
{
    $https = (string) ($_SERVER['HTTPS'] ?? '');
    if ($https !== '' && strtolower($https) !== 'off') {
        return true;
    }
    if (veio_de_proxy_confiavel()) {
        $proto = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
        return $proto === 'https';
    }
    return false;
}

/**
 * IP usado no limite de tentativas. Sem proxy confiável: REMOTE_ADDR. Com
 * proxy confiável: o endereço mais à direita do X-Forwarded-For que não seja
 * de um proxy confiável (os da esquerda podem ter sido forjados pelo cliente).
 */
function ip_cliente(): string
{
    $ip = remote_addr();
    if (veio_de_proxy_confiavel()) {
        $cadeia = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        $faixas = config('rede.proxies_confiaveis');
        foreach (array_reverse(explode(',', $cadeia)) as $candidato) {
            $candidato = trim($candidato);
            if (filter_var($candidato, FILTER_VALIDATE_IP) === false) {
                break;
            }
            $ip = $candidato;
            if (!ip_na_lista($candidato, $faixas)) {
                break;
            }
        }
    }
    return $ip === '' ? 'desconhecido': substr($ip, 0, 45);
}

/**
 * Com https.exigir: HTTP vira 301 para https://<https.host><caminho> (o host
 * vem da configuração, nunca do cabeçalho Host, então não há redirecionamento
 * aberto) e HTTPS recebe HSTS.
 */
function aplicar_politica_https(): void
{
    if (config('https.exigir') !== true) {
        return;
    }
    if (!requisicao_https()) {
        $caminho = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        if (!str_starts_with($caminho, '/') || str_starts_with($caminho, '//')) {
            $caminho = '/';
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Location: https://'. config('https.host'). $caminho, true, 301);
        exit;
    }
    $maxAge = (int) config('https.hsts_max_age');
    if ($maxAge > 0) {
        header('Strict-Transport-Security: max-age='. $maxAge);
    }
}

/**
 * Pasta privada (sessões ou log): cria se não existir (700), exige escrita e
 * recusa caminho dentro da raiz web da requisição atual.
 */
function preparar_pasta_privada(string $pasta, string $chave): string
{
    if (!is_dir($pasta) && !@mkdir($pasta, 0700, true) && !is_dir($pasta)) {
        throw new RuntimeException("Configuração {$chave}: não foi possível criar a pasta.");
    }
    $real = realpath($pasta);
    if ($real === false || !is_writable($real)) {
        throw new RuntimeException("Configuração {$chave}: a pasta não tem permissão de escrita.");
    }
    if (caminho_dentro_da_raiz_web($real)) {
        throw new RuntimeException("Configuração {$chave}: a pasta não pode ficar dentro da raiz web.");
    }
    return $real;
}

function caminho_dentro_da_raiz_web(string $real): bool
{
    $raizWeb = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
    if ($raizWeb === '' || ($raizWebReal = realpath($raizWeb)) === false) {
        return false;
    }
    $normalizar = static fn (string $c): string => rtrim(str_replace('\\', '/', strtolower($c)), '/'). '/';
    return str_starts_with($normalizar($real), $normalizar($raizWebReal));
}

/**
 * Aplica app.error_log. Chamada logo após a configuração ser lida,
 * antes de qualquer outra coisa que possa registrar erro.
 */
function aplicar_log_de_erros(): void
{
    $arquivo = (string) config('app.error_log');
    if ($arquivo === '') {
        return;
    }
    preparar_pasta_privada(dirname($arquivo), 'app.error_log');
    if (ini_set('error_log', $arquivo) === false) {
        throw new RuntimeException('Não foi possível aplicar app.error_log.');
    }
}
