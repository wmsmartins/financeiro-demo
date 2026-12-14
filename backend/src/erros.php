<?php

/*
 * Tratamento central de erros: o usuário vê só mensagem genérica; o detalhe
 * técnico vai para o error_log, sem senha, token ou dados de formulário.
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

// Códigos de erro do MySQL/MariaDB tratados com mensagem amigável.
const ERRO_DB_DUPLICIDADE = 1062;
const ERRO_DB_FK_PAI = 1451;
const ERRO_DB_FK_FILHO = 1452;
const ERRO_DB_CHECK_MARIADB = 4025;
const ERRO_DB_CHECK_MYSQL = 3819;
const ERRO_DB_TEXTO_LONGO = 1406;
const ERRO_DB_FORA_DO_INTERVALO = 1264;

/**
 * Exceção de requisição: vira uma página de erro com o status indicado.
 * A mensagem é mostrada ao usuário; nunca coloque detalhe técnico nela.
 */
final class ErroHttp extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        string $mensagemUsuario,
    ) {
        parent::__construct($mensagemUsuario);
    }
}

function registrar_tratamento_de_erros(): void
{
    // Avisos e notices viram exceção: nada de seguir com estado inconsistente.
    // Avisos de recurso obsoleto (deprecated) só vão para o log, para não
    // derrubar a página após atualizar o PHP.
    set_error_handler(static function (int $nivel, string $mensagem, string $arquivo, int $linha): bool {
        if ((error_reporting() & $nivel) === 0) {
            return false;
        }
        if ($nivel === E_DEPRECATED || $nivel === E_USER_DEPRECATED) {
            error_log(sprintf('[financeiro-demo] Deprecated: %s em %s:%d', $mensagem, $arquivo, $linha));
            return true;
        }
        throw new ErrorException($mensagem, 0, $nivel, $arquivo, $linha);
    });

    set_exception_handler(static function (Throwable $e): void {
        if ($e instanceof ErroHttp) {
            responder_erro($e->status, $e->getMessage());
            return;
        }
        registrar_log_excecao($e);
        responder_erro(500, 'Não foi possível concluir a operação. Tente novamente mais tarde.');
    });
}

/**
 * Registra a exceção no error_log com contexto mínimo: classe, mensagem,
 * arquivo e linha. A mensagem de PDOException pode conter valores digitados
 * ou o host do banco, por isso só os códigos SQLSTATE/driver são registrados
 * nesse caso.
 */
function registrar_log_excecao(Throwable $e): void
{
    try {
        $detalhe = $e instanceof PDOException
            ? 'SQLSTATE ' . (string) $e->getCode() . ' driver ' . (string) (erro_pdo_codigo($e) ?? '-')
            : $e->getMessage();
        error_log(sprintf(
            '[financeiro-demo] %s: %s em %s:%d',
            $e::class,
            $detalhe,
            $e->getFile(),
            $e->getLine()
        ));
    } catch (Throwable) {
        // Falha de log nunca substitui a falha original.
    }
}

/**
 * Código de erro do driver (ex.: 1062) de uma PDOException, se houver.
 */
function erro_pdo_codigo(PDOException $e): ?int
{
    $info = $e->errorInfo;
    if (is_array($info) && isset($info[1]) && is_numeric($info[1])) {
        return (int) $info[1];
    }
    return null;
}

function erro_pdo_eh_duplicidade(PDOException $e): bool
{
    return erro_pdo_codigo($e) === ERRO_DB_DUPLICIDADE;
}

/**
 * Dado recusado pelo banco (CHECK, texto longo, número fora do intervalo).
 * A validação da aplicação já barra esses casos; isto é a segunda barreira.
 */
function erro_pdo_eh_dado_invalido(PDOException $e): bool
{
    return in_array(
        erro_pdo_codigo($e),
        [ERRO_DB_CHECK_MARIADB, ERRO_DB_CHECK_MYSQL, ERRO_DB_TEXTO_LONGO, ERRO_DB_FORA_DO_INTERVALO],
        true
    );
}

/**
 * Descarta qualquer saída parcial e mostra a página de erro.
 */
function responder_erro(int $status, string $mensagem): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
    }
    $titulo = match (true) {
        $status === 404 => 'Página não encontrada',
        $status >= 500  => 'Erro',
        default         => 'Aviso',
    };
    render_pagina_erro($titulo, $mensagem);
}
