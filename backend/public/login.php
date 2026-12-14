<?php

declare(strict_types=1);

require __DIR__. '/_raiz.php';
require APP_RAIZ. '/src/bootstrap.php';

$metodo = exigir_metodo(['GET', 'POST']);

// CSRF antes de qualquer efeito, inclusive no login.
csrf_validar_post();

if (usuario_logado()) {
    redirecionar('painel.php');
}

if ($metodo === 'GET') {
    render('login', [
        'titulo'           => 'Entrar',
        'classe_pagina'    => 'login',
        'valores'          => ['email' => ''],
        'nomeEmpresaLogin' => nome_empresa_para_layout(),
    ]);
    exit;
}

$email = campo_bruto($_POST, 'email') ?? '';
$senha = campo_bruto($_POST, 'senha') ?? '';

$retorno = tentar_login($email, $senha);

if ($retorno['resultado'] === LOGIN_OK) {
    redirecionar('painel.php');
}

if ($retorno['resultado'] === LOGIN_BLOQUEADO) {
    $texto = 'Muitas tentativas de login. Aguarde '. $retorno['minutos']. ' minutos e tente novamente.';
    $status = 429;
} else {
    $texto = 'E-mail ou senha inválidos.';
    $status = 422;
}

render('login', [
    'titulo'        => 'Entrar',
    'classe_pagina' => 'login',
    'valores'       => ['email' => mb_substr(trim($email), 0, USUARIO_EMAIL_MAX, 'UTF-8')],
    'nomeEmpresaLogin' => nome_empresa_para_layout(),
    'mensagem'      => ['tipo' => 'error', 'texto' => $texto],
], $status);
