<?php

/*
 * Inicialização das páginas web. Toda página de public/ começa com:
 *
 *     require __DIR__ . '/_raiz.php';
 *     require APP_RAIZ . '/src/bootstrap.php';
 *
 * Ordem: guarda contra acesso direto -> buffer de saída -> tratamento de
 * erros -> cabeçalhos de segurança -> configuração e fuso -> módulos ->
 * log de erros fora da raiz web -> política HTTPS -> sessão. O tratamento
 * de erros vem antes da configuração para que uma configuração ausente ou
 * inválida também termine numa página de erro genérica.
 */

declare(strict_types=1);

// Este arquivo só pode ser incluído, nunca executado diretamente pela web.
if (count(get_included_files()) === 1) {
    http_response_code(404);
    exit;
}

// APP_RAIZ vem de public/_raiz.php. Sem ela (ou apontando para lugar
// errado), não há como carregar nada: resposta mínima, sem detalhes.
if (!defined('APP_RAIZ') || !is_file(APP_RAIZ . '/src/nucleo.php')) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    error_log('[financeiro-demo] APP_RAIZ ausente ou inválida: confira public/_raiz.php.');
    echo 'Aplicação mal instalada. Avise o responsável técnico.';
    exit;
}

define('APP_INICIADA', true);

// Buffer de saída: permite descartar HTML parcial se ocorrer um erro e
// enviar cabeçalhos (redirecionamentos) depois de começar a montar a página.
ob_start();

// Fuso provisório até a configuração ser lida (o definitivo é app.fuso).
date_default_timezone_set('America/Sao_Paulo');

require APP_RAIZ . '/src/configuracao.php';
require APP_RAIZ . '/src/view.php';
require APP_RAIZ . '/src/erros.php';

// --- Erros -------------------------------------------------------------------
error_reporting(E_ALL);
ini_set('log_errors', '1');
ini_set('display_errors', '0');
registrar_tratamento_de_erros();

// --- Cabeçalhos de segurança -------------------------------------------------
// Enviados pelo PHP em toda resposta, sem depender do .htaccess do provedor
//. Nenhum script ou estilo inline nas views.
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; "
    . "object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: DENY');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header('Cache-Control: no-store');
header_remove('X-Powered-By');

// --- Configuração e fuso -----------------------------------------------------
// A primeira chamada a config() carrega e valida config/config.php.
// app.debug liga display_errors só para erros fatais que o tratamento central
// não intercepta; exceções continuam com mensagem genérica e detalhe no log.
if (config('app.debug') === true) {
    ini_set('display_errors', '1');
}
date_default_timezone_set((string) config('app.fuso'));

require APP_RAIZ . '/src/nucleo.php';

aplicar_log_de_erros();
aplicar_politica_https();
iniciar_sessao();
