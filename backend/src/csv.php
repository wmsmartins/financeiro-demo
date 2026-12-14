<?php

/*
 * CSV de transações: UTF-8 com BOM, separador
 * ";", decimal com vírgula, CRLF, aspas da RFC 4180.
 *
 * Injeção de fórmula: todo campo de TEXTO que comece com =, +, -, @, tab ou
 * CR, inclusive depois de espaços iniciais, recebe um apóstrofo à frente.
 * Números e datas são gerados pelo servidor e não passam por isso.
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

const CSV_SEPARADOR = ';';
const CSV_FIM_LINHA = "\r\n";
const CSV_BOM = "\xEF\xBB\xBF";

/**
 * Neutraliza fórmula em campo de texto. Espaços iniciais incluem os
 * Unicode (\p{Zs}, ex.: espaço não separável), que alguns programas ignoram.
 */
function csv_neutralizar_formula(string $texto): string
{
    return preg_match('/^[\p{Zs}]*[=+\-@\t\r]/u', $texto) === 1 ? "'". $texto: $texto;
}

/**
 * Aspas da RFC 4180: duplica aspas e envolve o campo se tiver separador,
 * aspas, CR ou LF.
 */
function csv_campo(string $valor): string
{
    if (strpbrk($valor, CSV_SEPARADOR. "\"\r\n") === false) {
        return $valor;
    }
    return '"'. str_replace('"', '""', $valor). '"';
}

/**
 * @param list<string> $campos já neutralizados quando forem texto livre
 */
function csv_linha(array $campos): string
{
    return implode(CSV_SEPARADOR, array_map('csv_campo', $campos)). CSV_FIM_LINHA;
}

/**
 * Linha de uma transação: Data, Tipo, Categoria, Descrição, Valor, Valor com sinal.
 *
 * @param array{data: string, tipo: string, categoria: string, descricao: string, valor: int} $t
 */
function csv_linha_transacao(array $t): string
{
    $positivo = centavos_para_campo($t['valor']);
    return csv_linha([
        formatar_data_br($t['data']),
        $t['tipo'] === 'despesa' ? 'Despesa': 'Entrada',
        csv_neutralizar_formula($t['categoria']),
        csv_neutralizar_formula($t['descricao']),
        $positivo,
        $t['tipo'] === 'despesa' ? '-'. $positivo: $positivo,
    ]);
}

function csv_cabecalho(): string
{
    return csv_linha(['Data', 'Tipo', 'Categoria', 'Descrição', 'Valor', 'Valor com sinal']);
}
