<?php

/*
 * Módulos compartilhados entre as páginas web (bootstrap.php) e os scripts
 * de linha de comando (bootstrap_cli.php). Só definições: nada aqui envia
 * saída, abre sessão ou conecta ao banco.
 *
 * configuracao.php, view.php e erros.php são carregados antes, por cada
 * bootstrap, porque o tratamento de erros depende deles.
 *
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

require APP_RAIZ . '/src/requisicao.php';
require APP_RAIZ . '/src/db.php';
require APP_RAIZ . '/src/formato.php';
require APP_RAIZ . '/src/validacao.php';
require APP_RAIZ . '/src/sessao.php';
require APP_RAIZ . '/src/csrf.php';
require APP_RAIZ . '/src/auth.php';
require APP_RAIZ . '/src/repositorios/usuarios.php';
require APP_RAIZ . '/src/repositorios/tentativas_login.php';
require APP_RAIZ . '/src/repositorios/configuracoes.php';
require APP_RAIZ . '/src/repositorios/categorias.php';
require APP_RAIZ . '/src/repositorios/transacoes.php';
require APP_RAIZ . '/src/repositorios/metas.php';
require APP_RAIZ . '/src/filtros.php';
require APP_RAIZ . '/src/indicadores.php';
require APP_RAIZ . '/src/formularios.php';
require APP_RAIZ . '/src/html.php';
