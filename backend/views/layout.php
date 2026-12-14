<?php

/*
 * Layout comum, marcação dos protótipos da T2 (frontend/prototipo/*.html).
 * Variáveis: $titulo, $classe_pagina, $menu_ativo, $scripts, $mensagem,
 * $sem_menu, $conteudo (HTML já escapado pela view), $logado, $usuarioNome,
 * $tokenCsrf, $nomeEmpresa, $vitrine.
 * Nenhum script ou estilo inline (CSP da aplicação).
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

$menuPrincipal = [
    'painel'        => 'Painel',
    'transacoes'    => 'Transações',
    'categorias'    => 'Categorias',
    'relatorios'    => 'Relatórios',
    'metas'         => 'Metas',
    'configuracoes' => 'Configurações',
    'ajuda'         => 'Ajuda',
];
$classeMensagem = ['success' => 'sucesso', 'error' => 'erro', 'atencao' => 'atencao', 'info' => 'info'];

$simbolo = mb_strtoupper(mb_substr(trim($nomeEmpresa), 0, 1, 'UTF-8'), 'UTF-8');
$mostrarTopo = $logado && !$sem_menu;
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titulo) ?> - <?= e($nomeEmpresa) ?></title>
    <link rel="icon" href="assets/img/icone.svg" type="image/svg+xml">
    <link rel="stylesheet" href="assets/css/app.css">
    <script src="assets/js/app.js" defer></script>
<?php foreach ($scripts as $script): ?>
<?php if (preg_match('/^[a-z][a-z0-9-]*\.js$/', $script) === 1): ?>
    <script src="assets/js/<?= e($script) ?>" defer></script>
<?php endif; ?>
<?php endforeach; ?>
</head>
<body class="pagina-<?= e($classe_pagina) ?>">
    <a class="pular-conteudo" href="#conteudo">Ir para o conteúdo</a>
<?php if ($vitrine): ?>
    <p class="faixa-demo" role="note"><strong>Demonstração somente leitura com dados fictícios.</strong> Nada aqui pode ser salvo. A versão real roda em PHP + MySQL.</p>
<?php endif; ?>
<?php if ($mostrarTopo): ?>
    <header class="topo" id="topo">
        <a class="marca" href="painel.php">
            <span class="marca-simbolo" aria-hidden="true"><?= e($simbolo) ?></span>
            <span class="marca-textos">
                <span class="marca-nome"><?= e($nomeEmpresa) ?></span>
                <span class="marca-sistema">Controle financeiro</span>
            </span>
        </a>
        <button type="button" class="botao-menu" data-alternar-menu aria-controls="menu-principal" aria-expanded="false" hidden>
            <span class="botao-menu-icone" aria-hidden="true"></span>
            Menu
        </button>
        <nav class="menu" id="menu-principal" aria-label="Menu principal">
            <ul>
<?php foreach ($menuPrincipal as $pagina => $rotulo): ?>
                <li><a href="<?= e($pagina) ?>.php"<?= $menu_ativo === $pagina ? ' aria-current="page"' : '' ?>><?= e($rotulo) ?></a></li>
<?php endforeach; ?>
            </ul>
        </nav>
        <div class="menu-usuario">
            <span><?= e($usuarioNome) ?></span>
            <form method="post" action="logout.php">
                <input type="hidden" name="csrf" value="<?= e($tokenCsrf) ?>">
                <button type="submit">Sair</button>
            </form>
        </div>
    </header>
<?php endif; ?>

    <main class="conteudo" id="conteudo" tabindex="-1">
<?php if (is_array($mensagem)): ?>
<?php $textos = is_array($mensagem['texto']) ? $mensagem['texto'] : [$mensagem['texto']]; ?>
<?php $tipoMsg = $classeMensagem[$mensagem['tipo']] ?? 'info'; ?>
        <div class="mensagem mensagem-<?= e($tipoMsg) ?>" role="<?= $tipoMsg === 'erro' ? 'alert' : 'status' ?>">
<?php foreach ($textos as $t): ?>
            <p><?= e($t) ?></p>
<?php endforeach; ?>
        </div>
<?php endif; ?>
<?= $conteudo ?>
    </main>
</body>
</html>
