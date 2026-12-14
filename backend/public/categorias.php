<?php

/*
 * Categorias: criar, renomear, ativar, desativar, excluir.
 * "acao" só de lista permitida; tipo só na criação (a FK composta impede
 * trocar o tipo de categoria com transações). Excluir com transações é
 * recusado com a contagem; a FK (1451) é a segunda barreira.
 */

declare(strict_types=1);

require __DIR__. '/_raiz.php';
require APP_RAIZ. '/src/bootstrap.php';

const ACOES_CATEGORIA = ['criar', 'renomear', 'ativar', 'desativar', 'excluir'];

$metodo = exigir_metodo(['GET', 'POST']);
exigir_login();
csrf_validar_post();

$mostrar = static function (?array $mensagem = null, array $erros = [], array $novaValores = ['nome' => '', 'tipo' => ''], int $status = 200): void {
    render('categorias', [
        'titulo'      => 'Categorias',
        'menu_ativo'  => 'categorias',
        'lista'       => categorias_listar_com_uso(),
        'erros'       => $erros,
        'novaValores' => $novaValores,
        'mensagem'    => $mensagem,
    ], $status);
};

if ($metodo === 'GET') {
    $mostrar();
    exit;
}

$acao = campo_bruto($_POST, 'acao');
if (!in_array($acao, ACOES_CATEGORIA, true)) {
    throw new ErroHttp(400, 'Ação inválida.');
}

/** Nome validado (1 a 60 caracteres, uma linha) ou mensagem. */
$validarNome = static function (): array {
    $erros = [];
    $nome = validar_texto($_POST, 'nome', 'Nome', CATEGORIA_NOME_MAX, true, $erros);
    if ($nome === null) {
        $msg = $erros['nome'] ?? 'Nome inválido.';
        return [null, str_contains($msg, 'obrigatório') ? 'Informe o nome da categoria.': $msg];
    }
    return [$nome, null];
};

$rotuloTipo = static fn (string $tipo): string => $tipo === 'entrada' ? 'entrada': 'despesa';

if ($acao === 'criar') {
    $digitados = valores_digitados($_POST, ['nome', 'tipo']);
    $erros = [];
    [$nome, $erroNome] = $validarNome();
    if ($erroNome !== null) {
        $erros['nova-nome'] = $erroNome;
    }
    $tipo = campo_bruto($_POST, 'tipo');
    if (!in_array($tipo, TIPOS_TRANSACAO, true)) {
        $erros['nova-tipo'] = 'Escolha se a categoria é de entrada ou de despesa.';
    }
    if ($erros === []) {
        try {
            categorias_criar((string) $nome, (string) $tipo);
            flash_definir('success', 'Categoria “'. $nome. '” criada.');
            redirecionar('categorias.php');
        } catch (PDOException $e) {
            if (!erro_pdo_eh_duplicidade($e)) {
                throw $e;
            }
            $erros['nova-nome'] = 'Já existe uma categoria de '. $rotuloTipo((string) $tipo). ' com esse nome.';
        }
    }
    $mostrar(['tipo' => 'error', 'texto' => array_values($erros)], $erros, $digitados, 422);
    exit;
}

$idTxt = campo_bruto($_POST, 'id') ?? '';
$categoria = preg_match('/^[1-9]\d{0,9}$/', $idTxt) === 1 ? categorias_buscar((int) $idTxt): null;
if ($categoria === null) {
    flash_definir('error', 'Categoria não encontrada. Ela pode ter sido excluída.');
    redirecionar('categorias.php');
}

switch ($acao) {
    case 'renomear':
        [$nome, $erroNome] = $validarNome();
        if ($erroNome !== null) {
            flash_definir('error', 'O nome de “'. $categoria['nome']. '” não foi alterado: '. primeira_minuscula($erroNome));
            break;
        }
        try {
            categorias_renomear($categoria['id'], (string) $nome);
            flash_definir('success', 'Categoria renomeada para “'. $nome. '”.');
        } catch (PDOException $e) {
            if (!erro_pdo_eh_duplicidade($e)) {
                throw $e;
            }
            flash_definir('error', 'Já existe uma categoria de '. $rotuloTipo($categoria['tipo']). ' com esse nome.');
        }
        break;

    case 'ativar':
    case 'desativar':
        categorias_definir_ativa($categoria['id'], $acao === 'ativar');
        flash_definir('success', 'Categoria “'. $categoria['nome']. '” '. ($acao === 'ativar' ? 'ativada.': 'desativada.'));
        break;

    case 'excluir':
        $qtd = categorias_contar_transacoes($categoria['id']);
        $mensagemUso = static fn (int $n): string => 'Esta categoria tem '. $n. ($n === 1 ? ' transação': ' transações')
. '. Desative em vez de excluir.';
        if ($qtd > 0) {
            flash_definir('error', $mensagemUso($qtd));
            break;
        }
        try {
            categorias_excluir($categoria['id']);
            flash_definir('success', 'Categoria “'. $categoria['nome']. '” excluída.');
        } catch (PDOException $e) {
            if (erro_pdo_codigo($e) !== ERRO_DB_FK_PAI) {
                throw $e;
            }
            flash_definir('error', $mensagemUso(max(1, categorias_contar_transacoes($categoria['id']))));
        }
        break;
}

redirecionar('categorias.php');
