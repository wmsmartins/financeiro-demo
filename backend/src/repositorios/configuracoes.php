<?php

/*
 * Acesso a dados: configuracoes (linha única, id = 1; migration 0001).
 * A aplicação nunca insere: a linha vem do seed (demo ou de cliente).
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

/**
 * @return array{nome_empresa: string, saldo_inicial_centavos: int, data_saldo_inicial: string}
 */
function configuracoes_obter(bool $recarregar = false): array
{
    static $cache = null;
    if ($cache !== null && !$recarregar) {
        return $cache;
    }
    $linha = db()->query(
        'SELECT nome_empresa, saldo_inicial, data_saldo_inicial FROM configuracoes WHERE id = 1'
    )->fetch();
    if ($linha === false) {
        throw new RuntimeException('Linha de configuracoes (id = 1) ausente: importe o seed demo ou o de cliente.');
    }
    $cache = [
        'nome_empresa'           => (string) $linha['nome_empresa'],
        'saldo_inicial_centavos' => decimal_para_centavos((string) $linha['saldo_inicial']),
        'data_saldo_inicial'     => (string) $linha['data_saldo_inicial'],
    ];
    return $cache;
}

function configuracoes_atualizar(string $nomeEmpresa, int $saldoInicialCentavos, string $dataSaldoInicial): void
{
    $stmt = db()->prepare(
        'UPDATE configuracoes SET nome_empresa = ?, saldo_inicial = ?, data_saldo_inicial = ? WHERE id = 1'
    );
    $stmt->execute([$nomeEmpresa, centavos_para_decimal($saldoInicialCentavos), $dataSaldoInicial]);
    configuracoes_obter(true);
}

/**
 * Nome da empresa para o cabeçalho. Se o banco estiver fora (ex.: na página
 * de erro ou no login), usa o nome genérico em vez de derrubar a página.
 */
function nome_empresa_para_layout(): string
{
    try {
        return configuracoes_obter()['nome_empresa'];
    } catch (Throwable $e) {
        registrar_log_excecao($e);
        return APP_NOME;
    }
}
