<?php

/*
 * Sessão com cookie protegido:
 * - strict mode, só cookie, sem SID na URL, nome próprio;
 * - HttpOnly, SameSite=Lax, Path=/, sem Domain;
 * - Secure quando a requisição chega por HTTPS e SEMPRE com https.exigir;
 *   com Secure o nome leva o prefixo __Host- (o navegador recusa o cookie se
 *   faltar Secure, Path=/ ou se houver Domain);
 * - arquivos de sessão em sessao.pasta (fora da raiz web), se configurada.
 *
 * A expiração (inatividade e absoluta) é controlada por carimbos na própria
 * sessão, em exigir_login() (auth.php), e não depende do gc_maxlifetime.
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

const SESSAO_NOME = 'financeiro_sid';
const SESSAO_NOME_SEGURO = '__Host-financeiro_sid';

function sessao_cookie_seguro(): bool
{
    return config('https.exigir') === true || requisicao_https();
}

function iniciar_sessao(): void
{
    $status = session_status();
    if ($status === PHP_SESSION_DISABLED) {
        throw new RuntimeException('O suporte a sessões está desabilitado no ambiente.');
    }
    if ($status === PHP_SESSION_ACTIVE) {
        throw new RuntimeException('A sessão foi iniciada antes das configurações de segurança.');
    }

    $seguro = sessao_cookie_seguro();
    $absolutaSeg = (int) config('sessao.absoluta_h') * 3600;

    $diretivas = [
        'session.use_strict_mode'  => '1',
        'session.use_only_cookies' => '1',
        'session.use_trans_sid'    => '0',
        'session.use_cookies'      => '1',
        'session.cookie_domain'    => '',
        // Sem cabeçalhos de cache automáticos da sessão: o bootstrap já envia
        // Cache-Control: no-store e o limiter padrão o substituiria.
        'session.cache_limiter'    => '',
        // O arquivo pode ser apagado pelo coletor depois da duração máxima;
        // antes disso, quem decide a expiração é exigir_login().
        'session.gc_maxlifetime'   => (string) max($absolutaSeg, 1440),
    ];
    $pasta = (string) config('sessao.pasta');
    if ($pasta !== '') {
        $diretivas['session.save_path'] = preparar_pasta_privada($pasta, 'sessao.pasta');
    }
    foreach ($diretivas as $diretiva => $valor) {
        if (ini_set($diretiva, $valor) === false) {
            throw new RuntimeException('Não foi possível aplicar uma configuração da sessão.');
        }
    }

    session_name($seguro ? SESSAO_NOME_SEGURO : SESSAO_NOME);
    if (!session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $seguro,
        'httponly' => true,
        'samesite' => 'Lax',
    ])) {
        throw new RuntimeException('Não foi possível configurar o cookie da sessão.');
    }

    if (!session_start()) {
        throw new RuntimeException('Não foi possível iniciar a sessão.');
    }
}

/**
 * Destrói a sessão no servidor e expira o cookie no navegador.
 */
function destruir_sessao(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => $p['path'],
            'secure'   => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'],
        ]);
        session_destroy();
    }
}

/**
 * Após destruir a sessão (logout, expiração ou revogação), abre uma nova e
 * limpa, só para levar a mensagem flash até a tela de login.
 */
function reiniciar_sessao_limpa(): void
{
    destruir_sessao();
    session_start();
    session_regenerate_id(true);
}
