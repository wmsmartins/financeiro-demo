<?php

/*
 * Dinheiro e datas no padrão brasileiro.
 *
 * Dinheiro NUNCA passa por float: na aplicação é sempre inteiro de centavos;
 * no banco é DECIMAL(12,2), trocado como string "1234.56". As funções daqui
 * são puras (não leem requisição, sessão nem banco).
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

/** Maior valor aceito: 9.999.999.999,99 (cabe em DECIMAL(12,2)). */
const VALOR_MAX_CENTAVOS = 999999999999;

/**
 * Converte o valor digitado em centavos. Aceita, com espaços e "R$" opcionais:
 *   "1.234,56"  "1234,56"  "1234.56"  "1234"  "0,5"  "1.234" (= mil duzentos
 *   e trinta e quatro: ponto com grupos de 3 dígitos é separador de milhar).
 * Recusa (null): vazio, sinal, letras, mais de 2 casas ("1,234"), grupos de
 * milhar malformados ("1.23.456"), notação científica e valores acima de
 * VALOR_MAX_CENTAVOS. Zero é aceito aqui; a regra "> 0" é de quem valida.
 */
function valor_br_para_centavos(string $texto): ?int
{
    $t = trim($texto);
    $t = preg_replace('/^R\$\s*/u', '', $t) ?? '';
    if ($t === '' || strlen($t) > 20) {
        return null;
    }

    if (str_contains($t, ',')) {
        // Vírgula = decimal; pontos (se houver) = milhar.
        if (!preg_match('/^(\d{1,3}(?:\.\d{3})+|\d+),(\d{1,2})$/', $t, $m)) {
            return null;
        }
        $inteiro = str_replace('.', '', $m[1]);
        $decimal = $m[2];
    } elseif (preg_match('/^(\d+)\.(\d{1,2})$/', $t, $m)) {
        // Um único ponto seguido de 1 ou 2 dígitos = decimal ("1234.56").
        $inteiro = $m[1];
        $decimal = $m[2];
    } elseif (preg_match('/^\d{1,3}(?:\.\d{3})+$/', $t) || preg_match('/^\d+$/', $t)) {
        // Só milhar ("1.234") ou só dígitos.
        $inteiro = str_replace('.', '', $t);
        $decimal = '';
    } else {
        return null;
    }

    $inteiro = ltrim($inteiro, '0');
    if ($inteiro === '') {
        $inteiro = '0';
    }
    if (strlen($inteiro) > 10) {
        return null;
    }
    $centavos = (int) $inteiro * 100 + (int) str_pad($decimal, 2, '0');
    return $centavos <= VALOR_MAX_CENTAVOS ? $centavos: null;
}

/**
 * DECIMAL vindo do banco ("1234.56", "-80.00", "0.5") em centavos. Valor
 * fora do formato esperado é erro de programação/dados (exceção).
 */
function decimal_para_centavos(string|int $decimal): int
{
    $texto = (string) $decimal;
    if (!preg_match('/^(-?)(\d{1,16})(?:\.(\d+))?$/', $texto, $m)) {
        throw new UnexpectedValueException('Valor decimal inválido vindo do banco.');
    }
    $decimais = $m[3] ?? '';
    // SUM/AVG podem vir com mais casas ("12.3400"): só zeros são aceitos além da 2ª.
    if (rtrim(substr($decimais, 2), '0') !== '') {
        throw new UnexpectedValueException('Valor decimal com mais de 2 casas vindo do banco.');
    }
    $centavos = (int) $m[2] * 100 + (int) str_pad(substr($decimais, 0, 2), 2, '0');
    return $m[1] === '-' ? -$centavos: $centavos;
}

/**
 * Centavos em string DECIMAL para gravar no banco ("1234.56", "-0.05").
 */
function centavos_para_decimal(int $centavos): string
{
    $sinal = $centavos < 0 ? '-': '';
    $abs = abs($centavos);
    return $sinal. intdiv($abs, 100). '.'. str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
}

/**
 * Número com milhar e 2 casas, sem símbolo: 123456 -> "1.234,56";
 * -5 -> "-0,05". Usado na tela e no CSV.
 */
function centavos_para_numero_br(int $centavos): string
{
    $sinal = $centavos < 0 ? '-': '';
    $abs = abs($centavos);
    $inteiro = (string) intdiv($abs, 100);
    $comMilhar = ltrim(strrev(implode('.', str_split(strrev($inteiro), 3))), '.');
    return $sinal. $comMilhar. ','. str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
}

/**
 * Moeda: 123456 -> "R$ 1.234,56"; -123456 -> "-R$ 1.234,56" (o sinal vem
 * antes do símbolo, para não depender da cor).
 */
function formatar_reais(int $centavos): string
{
    $sinal = $centavos < 0 ? '-': '';
    return $sinal. 'R$ '. centavos_para_numero_br(abs($centavos));
}

/**
 * Valor para reexibir num campo de formulário: 123456 -> "1234,56".
 */
function centavos_para_campo(int $centavos): string
{
    $abs = abs($centavos);
    return ($centavos < 0 ? '-': ''). intdiv($abs, 100). ','. str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
}

/**
 * Data civil AAAA-MM-DD estritamente válida (sem normalizar 2026-02-30).
 */
function data_iso(string $texto): ?DateTimeImmutable
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $texto)) {
        return null;
    }
    $data = DateTimeImmutable::createFromFormat('!Y-m-d', $texto);
    $avisos = DateTimeImmutable::getLastErrors();
    $temAvisos = is_array($avisos) && ($avisos['warning_count'] > 0 || $avisos['error_count'] > 0);
    if ($data === false || $temAvisos || $data->format('Y-m-d') !== $texto) {
        return null;
    }
    return $data;
}

/**
 * "2026-12-10" -> "10/12/2026". Entrada inválida é erro de programação.
 */
function formatar_data_br(string $iso): string
{
    $data = data_iso($iso);
    if ($data === null) {
        throw new UnexpectedValueException('Data inválida para formatação.');
    }
    return $data->format('d/m/Y');
}

/**
 * Hoje (meia-noite) no fuso da aplicação (app.fuso, aplicado no bootstrap).
 * Ponto único de "hoje": "mês atual", data máxima de lançamento e o painel
 * partem daqui.
 */
function hoje(): DateTimeImmutable
{
    return new DateTimeImmutable('today');
}

const MESES_PT = [
    1 => 'janeiro', 2 => 'fevereiro', 3 => 'março', 4 => 'abril', 5 => 'maio', 6 => 'junho',
    7 => 'julho', 8 => 'agosto', 9 => 'setembro', 10 => 'outubro', 11 => 'novembro', 12 => 'dezembro',
];

/**
 * "dezembro/2026" (texto de apoio do painel).
 */
function mes_por_extenso(DateTimeImmutable $data): string
{
    return MESES_PT[(int) $data->format('n')]. '/'. $data->format('Y');
}

/**
 * "dez/26" (rótulo curto do gráfico).
 */
function mes_abreviado(DateTimeImmutable $data): string
{
    return mb_substr(MESES_PT[(int) $data->format('n')], 0, 3, 'UTF-8'). '/'. $data->format('y');
}

/** Sinal de menos tipográfico (U+2212), como nos protótipos da T2. */
const SINAL_MENOS = "\u{2212}";

/**
 * Valor de transação com o sinal dado pelo tipo: "+ R$ 1.900,00" (entrada)
 * ou "− R$ 3.340,00" (despesa). O sinal está no texto, não só na cor.
 */
function formatar_valor_transacao(int $centavos, string $tipo): string
{
    return ($tipo === 'despesa' ? SINAL_MENOS: '+'). ' '. formatar_reais(abs($centavos));
}

/**
 * Resultado (pode ser negativo): "+ R$ 278,20", "− R$ 1.234,50", "R$ 0,00".
 */
function formatar_resultado(int $centavos): string
{
    if ($centavos === 0) {
        return formatar_reais(0);
    }
    return ($centavos < 0 ? SINAL_MENOS: '+'). ' '. formatar_reais(abs($centavos));
}

/**
 * Saldo: "R$ 42.318,64" ou "− R$ 500,00".
 */
function formatar_saldo(int $centavos): string
{
    return ($centavos < 0 ? SINAL_MENOS. ' ': ''). formatar_reais(abs($centavos));
}

/**
 * Valor com sinal digitado ("-500,00" para saldo inicial negativo). Retorna
 * null se o formato for inválido (mesmas regras de valor_br_para_centavos).
 */
function valor_br_com_sinal_para_centavos(string $texto): ?int
{
    $t = trim($texto);
    $negativo = false;
    if (str_starts_with($t, '-') || str_starts_with($t, SINAL_MENOS)) {
        $negativo = true;
        $t = ltrim(substr($t, str_starts_with($t, '-') ? 1: strlen(SINAL_MENOS)));
    }
    $centavos = valor_br_para_centavos($t);
    if ($centavos === null) {
        return null;
    }
    return $negativo ? -$centavos: $centavos;
}

/**
 * Parte/total em décimos de por cento, arredondado (metade para cima), só com
 * inteiros: (1, 3) -> 333 (33,3%). Total zero -> 0.
 */
function decimos_de_percentual(int $parte, int $total): int
{
    if ($total <= 0) {
        return 0;
    }
    return intdiv(2 * $parte * 1000 + $total, 2 * $total);
}

/**
 * Décimos de por cento para texto: 788 -> "78,8%", 1000 -> "100%".
 */
function formatar_decimos_percentual(int $decimos): string
{
    if ($decimos % 10 === 0) {
        return intdiv($decimos, 10). '%';
    }
    return intdiv($decimos, 10). ','. ($decimos % 10). '%';
}

/**
 * Participação de uma parte no total, com uma casa (relatórios). Nunca mostra
 * "0%" para parte não nula nem "100%" para parte menor que o total: nesses
 * casos usa "<0,1%" e ">99,9%" (QA T7, D-T7-03).
 */
function formatar_participacao(int $parte, int $total): string
{
    $decimos = decimos_de_percentual($parte, $total);
    if ($parte > 0 && $decimos === 0) {
        return '<0,1%';
    }
    if ($parte < $total && $decimos >= 1000) {
        return '>99,9%';
    }
    return formatar_decimos_percentual($decimos);
}

/**
 * "10/12/2026 às 14:30" (cabeçalho de impressão).
 */
function formatar_data_hora_br(DateTimeImmutable $momento): string
{
    return $momento->format('d/m/Y'). ' às '. $momento->format('H:i');
}
