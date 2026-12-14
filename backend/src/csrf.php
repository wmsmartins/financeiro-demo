<?php

/*
 * Token CSRF: um por sessão, gerado com random_bytes, comparado com
 * hash_equals e renovado no login (e, na T4, na troca de senha). Todo POST
 * passa por csrf_validar_post() antes de qualquer outra coisa.
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token']) || $_SESSION['csrf_token'] === '') {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_renovar(): void
{
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Campo oculto para os formulários.
 */
function csrf_campo(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/**
 * Se a requisição for POST, exige token válido; caso contrário, HTTP 403
 * com mensagem genérica e sem nenhum efeito.
 */
function csrf_validar_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return;
    }
    $enviado = $_POST['csrf'] ?? '';
    $esperado = $_SESSION['csrf_token'] ?? '';
    if (!is_string($enviado) || !is_string($esperado) || $esperado === '' || !hash_equals($esperado, $enviado)) {
        throw new ErroHttp(403, 'Sessão expirada ou formulário inválido. Volte, recarregue a página e tente novamente.');
    }
}
