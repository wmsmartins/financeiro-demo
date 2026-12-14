<?php

/*
 * Nova transação (sem id) e edição (com id).
 * - "voltar" só leva de volta à lista com um filtro revalidado.
 * - Nova transação usa chave de idempotência: clique duplo ou reenvio não
 *   duplica o lançamento (filtros.php, form_chave_*).
 */

declare(strict_types=1);

require __DIR__. '/_raiz.php';
require APP_RAIZ. '/src/bootstrap.php';

$metodo = exigir_metodo(['GET', 'POST']);
exigir_login();
csrf_validar_post();

$fonte = $metodo === 'POST' ? $_POST: $_GET;
$voltarQ = voltar_validado($fonte['voltar'] ?? null);

$atual = null;
$idTxt = $fonte['id'] ?? null;
if ($idTxt !== null && $idTxt !== '') {
    if (!is_string($idTxt) || preg_match('/^[1-9]\d{0,9}$/', $idTxt) !== 1) {
        throw new ErroHttp(404, 'O endereço pode estar errado ou o registro foi excluído.');
    }
    $atual = transacoes_buscar((int) $idTxt);
    if ($atual === null) {
        throw new ErroHttp(404, 'O endereço pode estar errado ou o registro foi excluído.');
    }
}

$renderizar = static function (array $valores, array $erros, ?string $chave, ?array $mensagem = null, int $status = 200) use ($atual, $voltarQ): void {
    render('transacao', [
        'titulo'     => $atual === null ? 'Nova transação': 'Editar transação',
        'menu_ativo' => 'transacoes',
        'atual'      => $atual,
        'valores'    => $valores,
        'erros'      => $erros,
        'chave'      => $chave,
        'voltar'     => url_interna('transacoes.php', $voltarQ),
        'categorias' => categorias_para_select(true, $atual['categoria_id'] ?? null),
        'config'     => configuracoes_obter(),
        'mensagem'   => $mensagem,
    ], $status);
};

if ($metodo === 'GET') {
    $valores = $atual === null
        ? ['tipo' => '', 'data' => hoje()->format('Y-m-d'), 'valor' => '', 'categoria_id' => '', 'descricao' => '']
: [
            'tipo'         => $atual['tipo'],
            'data'         => $atual['data'],
            'valor'        => centavos_para_campo($atual['valor']),
            'categoria_id' => (string) $atual['categoria_id'],
            'descricao'    => $atual['descricao'],
        ];
    $renderizar($valores, [], $atual === null ? form_chave_emitir(): null);
    exit;
}

$digitados = valores_digitados($_POST, ['tipo', 'data', 'valor', 'categoria_id', 'descricao']);

$chave = null;
if ($atual === null) {
    $chave = $_POST['chave'] ?? null;
    $situacao = form_chave_situacao($chave);
    if ($situacao === 'usada') {
        // Reenvio do mesmo formulário: mesmo resultado, nenhum lançamento novo.
        flash_definir('success', 'Transação salva.');
        redirecionar('transacoes.php', $voltarQ);
    }
    if ($situacao === 'desconhecida') {
        $renderizar($digitados, [], form_chave_emitir(), [
            'tipo'  => 'error',
            'texto' => 'Este formulário expirou e nada foi salvo. Confira os dados e toque em Salvar transação de novo.',
        ], 409);
        exit;
    }
}

['dados' => $dados, 'erros' => $erros] = validar_transacao($_POST, $atual);
if ($dados === null) {
    $renderizar($digitados, $erros, $chave, null, 422);
    exit;
}

try {
    if ($atual === null) {
        $novoId = transacoes_criar($dados);
        form_chave_consumir((string) $chave, $novoId);
    } else {
        transacoes_atualizar($atual['id'], $dados);
    }
} catch (PDOException $e) {
    // Categoria excluída ou trocada de tipo entre a validação e a gravação
    // (FK composta, 1452), ou dado recusado pelo banco (segunda barreira).
    if (erro_pdo_codigo($e) !== ERRO_DB_FK_FILHO && !erro_pdo_eh_dado_invalido($e)) {
        throw $e;
    }
    registrar_log_excecao($e);
    $renderizar($digitados, ['categoria_id' => 'A categoria mudou enquanto você preenchia. Escolha de novo.'], $chave, null, 409);
    exit;
}

flash_definir('success', 'Transação salva.');
redirecionar('transacoes.php', $voltarQ);
