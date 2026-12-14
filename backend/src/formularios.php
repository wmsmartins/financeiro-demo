<?php

/*
 * Validação dos formulários de escrita. Mensagens por
 * campo, sem o rótulo (o resumo de erros acrescenta o rótulo). Nada aqui
 * grava no banco.
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

const ROTULOS_TRANSACAO = [
    'tipo' => 'Tipo', 'data' => 'Data', 'valor' => 'Valor', 'categoria_id' => 'Categoria', 'descricao' => 'Descrição',
];

/**
 * Valor em reais > 0: centavos ou mensagem.
 *
 * @return array{0: ?int, 1: ?string}
 */
function validar_dinheiro_positivo(?string $bruto, string $obrigatorioMsg): array
{
    $texto = trim((string) $bruto);
    if ($bruto === null) {
        return [null, 'Informe um valor válido.'];
    }
    if ($texto === '') {
        return [null, $obrigatorioMsg];
    }
    if (str_starts_with($texto, '-') || str_starts_with($texto, SINAL_MENOS)) {
        return [null, 'Informe um valor maior que zero, com até 2 casas decimais. Exemplo: 1.234,56'];
    }
    $centavos = valor_br_para_centavos($texto);
    if ($centavos === null) {
        $tresCasas = preg_match('/[,.]\d{3,}$/', $texto) === 1 && preg_match('/^(R\$\s*)?\d{1,3}(\.\d{3})+$/u', $texto) !== 1;
        return [null, $tresCasas
            ? 'Use no máximo 2 casas decimais. Exemplo: 1.234,56'
: 'Informe um valor válido, até 9.999.999.999,99. Exemplo: 1.234,56'];
    }
    if ($centavos <= 0) {
        return [null, 'Informe um valor maior que zero, com até 2 casas decimais. Exemplo: 1.234,56'];
    }
    return [$centavos, null];
}

/**
 * Data civil entre $min e $max (inclusive), com mensagens por campo.
 *
 * @return array{0: ?string, 1: ?string}
 */
function validar_data_lancamento(?string $bruto, string $min, string $max, string $msgMin): array
{
    $texto = trim((string) $bruto);
    if ($texto === '') {
        return [null, 'Informe a data.'];
    }
    $data = data_iso($texto);
    if ($data === null) {
        return [null, 'Informe uma data válida.'];
    }
    if ($texto > $max) {
        return [null, 'A data não pode ser depois de hoje ('. formatar_data_br($max). ').'];
    }
    if ($texto < $min) {
        return [null, $msgMin];
    }
    return [$texto, null];
}

/**
 * Transação. $atual = transação em edição (ou null na criação): a
 * categoria atual pode continuar sendo usada mesmo inativa.
 *
 * @param array<string, mixed> $post
 * @param array<string, mixed>|null $atual
 * @return array{dados: ?array{tipo: string, data: string, valor: int, categoria_id: int, descricao: string}, erros: array<string, string>}
 */
function validar_transacao(array $post, ?array $atual): array
{
    $erros = [];
    $cfg = configuracoes_obter();
    $hoje = hoje()->format('Y-m-d');

    $tipo = campo_bruto($post, 'tipo');
    if (!in_array($tipo, TIPOS_TRANSACAO, true)) {
        $erros['tipo'] = 'Escolha se é entrada ou despesa.';
        $tipo = null;
    }

    [$data, $erroData] = validar_data_lancamento(
        campo_bruto($post, 'data'),
        $cfg['data_saldo_inicial'],
        $hoje,
        'A data não pode ser anterior à data do saldo inicial ('. formatar_data_br($cfg['data_saldo_inicial']). ').'
    );
    if ($erroData !== null) {
        $erros['data'] = $erroData;
    }

    [$valor, $erroValor] = validar_dinheiro_positivo(campo_bruto($post, 'valor'), 'Informe o valor.');
    if ($erroValor !== null) {
        $erros['valor'] = $erroValor;
    }

    $categoriaId = null;
    $catTxt = trim((string) campo_bruto($post, 'categoria_id'));
    if ($catTxt === '') {
        $erros['categoria_id'] = 'Escolha uma categoria.';
    } else {
        $cat = preg_match('/^[1-9]\d{0,9}$/', $catTxt) === 1 ? categorias_buscar((int) $catTxt): null;
        if ($cat === null) {
            $erros['categoria_id'] = 'Categoria não encontrada. Escolha outra.';
        } elseif (!$cat['ativa'] && ($atual === null || $atual['categoria_id'] !== $cat['id'])) {
            $erros['categoria_id'] = 'Esta categoria está inativa. Escolha outra ou ative-a em Categorias.';
        } elseif ($tipo !== null && $cat['tipo'] !== $tipo) {
            $erros['categoria_id'] = $tipo === 'entrada'
                ? 'A categoria escolhida é de despesa. Para uma entrada, escolha uma categoria de entrada.'
: 'A categoria escolhida é de entrada. Para uma despesa, escolha uma categoria de despesa.';
        } else {
            $categoriaId = $cat['id'];
        }
    }

    $descricao = '';
    $descBruta = campo_bruto($post, 'descricao');
    if ($descBruta === null) {
        $erros['descricao'] = 'Descrição inválida.';
    } else {
        $descricao = trim($descBruta);
        if (texto_tem_controle($descricao)) {
            $erros['descricao'] = 'A descrição não pode ter quebra de linha nem caracteres de controle.';
        } elseif (mb_strlen($descricao, 'UTF-8') > TRANSACAO_DESCRICAO_MAX) {
            $erros['descricao'] = 'A descrição pode ter no máximo '. TRANSACAO_DESCRICAO_MAX. ' caracteres.';
        }
    }

    if ($erros !== []) {
        return ['dados' => null, 'erros' => $erros];
    }
    return ['dados' => [
        'tipo'         => (string) $tipo,
        'data'         => (string) $data,
        'valor'        => (int) $valor,
        'categoria_id' => (int) $categoriaId,
        'descricao'    => $descricao,
    ], 'erros' => []];
}

/**
 * Dados da empresa (acao=empresa).
 *
 * @param array<string, mixed> $post
 * @return array{dados: ?array{nome_empresa: string, saldo_inicial: int, data_saldo_inicial: string}, erros: array<string, string>}
 */
function validar_empresa(array $post): array
{
    $erros = [];
    $nome = campo_bruto($post, 'nome_empresa');
    $nome = $nome === null ? null: trim($nome);
    if ($nome === null || $nome === '') {
        $erros['nome_empresa'] = 'Informe o nome da empresa.';
    } elseif (texto_tem_controle($nome)) {
        $erros['nome_empresa'] = 'O nome não pode ter quebra de linha nem caracteres de controle.';
    } elseif (mb_strlen($nome, 'UTF-8') > 80) {
        $erros['nome_empresa'] = 'O nome pode ter no máximo 80 caracteres.';
    }

    $saldoTxt = trim((string) campo_bruto($post, 'saldo_inicial'));
    $saldo = null;
    if ($saldoTxt === '') {
        $erros['saldo_inicial'] = 'Informe o saldo inicial (use 0,00 se não havia nada em caixa).';
    } else {
        $saldo = valor_br_com_sinal_para_centavos($saldoTxt);
        if ($saldo === null) {
            $erros['saldo_inicial'] = 'Informe um valor válido, com até 2 casas decimais. Exemplo: 8.500,00 ou -500,00';
        }
    }

    $hoje = hoje()->format('Y-m-d');
    $primeira = transacoes_primeira_data();
    $dataTxt = trim((string) campo_bruto($post, 'data_saldo_inicial'));
    $data = data_iso($dataTxt);
    if ($dataTxt === '') {
        $erros['data_saldo_inicial'] = 'Informe a data do saldo inicial.';
    } elseif ($data === null) {
        $erros['data_saldo_inicial'] = 'Informe uma data válida.';
    } elseif ($dataTxt > $hoje) {
        $erros['data_saldo_inicial'] = 'A data não pode ser depois de hoje ('. formatar_data_br($hoje). ').';
    } elseif ($primeira !== null && $dataTxt > $primeira) {
        // Decisão do backend: mover a data para depois de lançamentos já
        // existentes os tiraria do saldo em silêncio.
        $erros['data_saldo_inicial'] = 'Há transações antes desta data (a primeira é de '. formatar_data_br($primeira)
. '). Escolha uma data igual ou anterior.';
    }

    if ($erros !== []) {
        return ['dados' => null, 'erros' => $erros];
    }
    return ['dados' => ['nome_empresa' => (string) $nome, 'saldo_inicial' => (int) $saldo, 'data_saldo_inicial' => $dataTxt], 'erros' => []];
}

/**
 * Limites das metas (limite[categoria_id], vazio = remover). Só aceita
 * categorias de despesa ativas; qualquer outra chave invalida o envio.
 *
 * @param array<string, mixed> $post
 * @return array{limites: ?array<int, ?int>, erros: array<string, string>, digitados: array<int, string>}
 */
function validar_metas(array $post): array
{
    $bruto = $post['limite'] ?? null;
    if (!is_array($bruto)) {
        return ['limites' => null, 'erros' => ['geral' => 'Nenhum limite foi enviado.'], 'digitados' => []];
    }
    $permitidas = [];
    foreach (categorias_para_select(true)['despesa'] as $c) {
        $permitidas[$c['id']] = $c['nome'];
    }
    $erros = [];
    $limites = [];
    $digitados = [];
    foreach ($bruto as $chave => $valor) {
        $id = is_int($chave) ? $chave: (preg_match('/^[1-9]\d{0,9}$/', (string) $chave) === 1 ? (int) $chave: 0);
        if (!isset($permitidas[$id])) {
            return ['limites' => null, 'erros' => ['geral' => 'Uma das categorias enviadas não existe ou não é de despesa ativa. Recarregue a página.'], 'digitados' => []];
        }
        if (!is_string($valor) || !mb_check_encoding($valor, 'UTF-8')) {
            $erros['limite-'. $id] = 'Informe um valor válido.';
            continue;
        }
        $digitados[$id] = trim($valor);
        if (trim($valor) === '') {
            $limites[$id] = null;
            continue;
        }
        [$centavos, $erro] = validar_dinheiro_positivo($valor, 'Informe o limite.');
        if ($erro !== null) {
            $erros['limite-'. $id] = $erro;
        } else {
            $limites[$id] = $centavos;
        }
    }
    return ['limites' => $erros === [] ? $limites: null, 'erros' => $erros, 'digitados' => $digitados];
}
