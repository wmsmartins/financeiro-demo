<?php

/*
 * Configurações: dados da empresa e troca de senha
 * (regras de senha e de sessão em trocar_senha()).
 */

declare(strict_types=1);

require __DIR__. '/_raiz.php';
require APP_RAIZ. '/src/bootstrap.php';

$metodo = exigir_metodo(['GET', 'POST']);
exigir_login();
csrf_validar_post();

$mostrar = static function (array $erros = [], ?array $empresa = null, ?array $mensagem = null, int $status = 200): void {
    $cfg = configuracoes_obter();
    render('configuracoes', [
        'titulo'     => 'Configurações',
        'menu_ativo' => 'configuracoes',
        'mensagem'   => $mensagem,
        'erros'      => $erros,
        'empresa'    => $empresa ?? [
            'nome_empresa'       => $cfg['nome_empresa'],
            'saldo_inicial'      => ($cfg['saldo_inicial_centavos'] < 0 ? '-': ''). centavos_para_numero_br(abs($cfg['saldo_inicial_centavos'])),
            'data_saldo_inicial' => $cfg['data_saldo_inicial'],
        ],
    ], $status);
};

if ($metodo === 'GET') {
    $mostrar();
    exit;
}

$acao = campo_bruto($_POST, 'acao');
if ($acao === 'empresa') {
    ['dados' => $dados, 'erros' => $erros] = validar_empresa($_POST);
    if ($dados === null) {
        $mostrar($erros, valores_digitados($_POST, ['nome_empresa', 'saldo_inicial', 'data_saldo_inicial']), [
            'tipo' => 'error', 'texto' => 'Os dados da empresa não foram salvos. Corrija os campos marcados.',
        ], 422);
        exit;
    }
    configuracoes_atualizar($dados['nome_empresa'], $dados['saldo_inicial'], $dados['data_saldo_inicial']);
    flash_definir('success', 'Dados da empresa salvos.');
    redirecionar('configuracoes.php');
}

if ($acao === 'senha') {
    // Senhas: sem trim; nunca reexibidas.
    $senha = static fn (string $campo): string => campo_bruto($_POST, $campo) ?? '';
    $r = trocar_senha($senha('senha_atual'), $senha('nova_senha'), $senha('confirmacao'));
    if (!$r['ok']) {
        $mostrar($r['erros'], null, [
            'tipo' => 'error', 'texto' => 'A senha não foi trocada. Corrija os campos marcados.',
        ], $r['status']);
        exit;
    }
    flash_definir('success', 'Senha trocada. Outros aparelhos conectados saíram do sistema.');
    redirecionar('configuracoes.php');
}

throw new ErroHttp(400, 'Ação inválida.');
