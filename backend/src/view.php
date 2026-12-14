<?php

/*
 * Apresentação: escape HTML, renderização de views dentro do layout,
 * mensagens flash (padrão PRG), redirecionamento interno e método HTTP.
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

/** Nome do sistema quando o nome da empresa ainda não está disponível. */
const APP_NOME = 'Controle financeiro';

/**
 * Escape HTML para conteúdo e atributos (sempre entre aspas).
 */
function e(string|int|null $valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Renderiza views/<view>.php dentro de views/layout.php.
 *
 * Variáveis do layout (opcionais em $dados):
 *   titulo         string  título da página
 *   classe_pagina  string  classe CSS do <body> (ex.: 'login', 'interna')
 *   menu_ativo     string  página do menu marcada com aria-current (ex.: 'painel')
 *   scripts        list<string> scripts extras de assets/js (ex.: ['grafico.js'])
 *   mensagem       array{tipo: string, texto: string|list<string>}|null
 *                  tipo: 'success' | 'error' | 'atencao' | 'info'
 *
 * @param array<string, mixed> $dados
 */
function render(string $view, array $dados = [], int $status = 200): void
{
    if (!preg_match('/^[a-z][a-z0-9_-]*$/', $view)) {
        throw new InvalidArgumentException('Nome de view inválido.');
    }

    $dados += [
        'titulo'        => APP_NOME,
        'classe_pagina' => 'interna',
        'menu_ativo'    => '',
        'scripts'       => [],
        'mensagem'      => null,
    ];
    if ($dados['mensagem'] === null && session_status() === PHP_SESSION_ACTIVE) {
        $dados['mensagem'] = flash_obter();
    }

    $conteudo = (static function (string $__arquivo, array $__dados): string {
        extract($__dados, EXTR_SKIP);
        ob_start();
        require $__arquivo;
        return (string) ob_get_clean();
    })(APP_RAIZ . '/views/' . $view . '.php', $dados);

    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    render_layout($conteudo, $dados);
}

/**
 * @param array<string, mixed> $dados
 */
function render_layout(string $conteudo, array $dados): void
{
    // A página de erro pode ser montada antes de auth.php ser carregado (ex.:
    // falha na configuração, no início do bootstrap); nesse caso, ninguém
    // está logado e o layout sai sem menu nem token CSRF.
    $logado = function_exists('usuario_logado') && session_status() === PHP_SESSION_ACTIVE && usuario_logado();
    $usuarioNome = $logado ? (string) ($_SESSION['usuario_nome'] ?? '') : '';
    $tokenCsrf = $logado ? csrf_token() : '';
    // A página de erro não consulta o banco (pode estar sendo mostrada porque
    // ele caiu); as demais usam o nome da empresa das Configurações.
    $nomeEmpresa = empty($dados['sem_menu']) && function_exists('nome_empresa_para_layout')
        ? nome_empresa_para_layout() : APP_NOME;
    $vitrine = function_exists('config') && config_segura('vitrine.ativa') === true;

    (static function (string $__arquivo, array $__vars): void {
        extract($__vars, EXTR_SKIP);
        require $__arquivo;
    })(APP_RAIZ . '/views/layout.php', $dados + [
        'titulo'        => APP_NOME,
        'classe_pagina' => 'interna',
        'menu_ativo'    => '',
        'scripts'       => [],
        'mensagem'      => null,
        'sem_menu'      => false,
        'conteudo'      => $conteudo,
        'logado'        => $logado,
        'usuarioNome'   => $usuarioNome,
        'tokenCsrf'     => $tokenCsrf,
        'nomeEmpresa'   => $nomeEmpresa,
        'vitrine'       => $vitrine,
    ]);
}

/**
 * Lê configuração sem lançar exceção (a página de erro pode ser montada
 * justamente porque a configuração falhou).
 */
function config_segura(string $chave): mixed
{
    try {
        return config($chave);
    } catch (Throwable) {
        return null;
    }
}

/**
 * Página de erro (protótipo erro.html): sem menu, sem depender da sessão.
 * O nome da empresa no título usa o banco se ele estiver no ar; senão, o nome
 * genérico.
 */
function render_pagina_erro(string $titulo, string $mensagem): void
{
    $conteudo = '<section class="erro"><h1>' . e($titulo) . '</h1>'
        . '<p>' . e($mensagem) . '</p>'
        . '<p><a href="index.php">Voltar ao início</a></p></section>';
    render_layout($conteudo, [
        'titulo'        => $titulo,
        'classe_pagina' => 'erro',
        'mensagem'      => null,
        'sem_menu'      => true,
    ]);
}

/**
 * Guarda uma mensagem para a próxima página (após redirecionamento).
 *
 * @param 'success'|'error'|'atencao'|'info' $tipo
 */
function flash_definir(string $tipo, string $texto): void
{
    $_SESSION['flash'] = ['tipo' => $tipo, 'texto' => $texto];
}

/**
 * @return array{tipo: string, texto: string}|null
 */
function flash_obter(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    if (!is_array($flash) || !isset($flash['tipo'], $flash['texto'])) {
        return null;
    }
    return ['tipo' => (string) $flash['tipo'], 'texto' => (string) $flash['texto']];
}

/**
 * Redireciona (302) para uma página interna e encerra. Só aceita nome de
 * arquivo fixo do próprio sistema (sem barra, sem esquema, sem host: não há
 * redirecionamento aberto). Parâmetros de consulta são codificados aqui.
 *
 * @param array<string, string|int> $parametros
 */
function redirecionar(string $pagina, array $parametros = []): never
{
    if (!preg_match('/^[a-z][a-z0-9_-]*\.php$/', $pagina)) {
        throw new InvalidArgumentException('Destino de redirecionamento inválido.');
    }
    $destino = $pagina;
    if ($parametros !== []) {
        $destino .= '?' . http_build_query($parametros, '', '&', PHP_QUERY_RFC3986);
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Location: ' . $destino, true, 302);
    exit;
}

/**
 * Garante o método HTTP da página; caso contrário responde 405.
 *
 * @param list<string> $permitidos
 */
function exigir_metodo(array $permitidos): string
{
    $metodo = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (!in_array($metodo, $permitidos, true)) {
        header('Allow: ' . implode(', ', $permitidos));
        throw new ErroHttp(405, 'Método não permitido para esta página.');
    }
    return $metodo;
}
