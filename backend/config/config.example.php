<?php

/*
 * Configuração de EXEMPLO do financeiro-demo.
 *
 * Copie este arquivo para "config.php" (mesma pasta) e ajuste os valores.
 * O config.php NÃO é versionado (está no .gitignore) e fica FORA da raiz web
 * (ver backend/public/_raiz.php e o layout B de hospedagem compartilhada).
 *
 * Versões: o código é compatível com PHP 8.1+ (extensões pdo_mysql e
 * mbstring), mas INSTALAÇÃO EM CLIENTE exige uma versão com suporte de
 * segurança (hoje, PHP 8.3 ou superior) e banco com suporte. Confira em php.net/supported-versions.
 *
 * Em instalação de cliente, obrigatoriamente: https.exigir = true com
 * https.host; sessao.pasta e app.error_log fora da raiz web; usuário de banco
 * só com SELECT, INSERT, UPDATE e DELETE (db/README.md).
 *
 * Os valores de banco abaixo são o padrão do XAMPP local (usuário root sem
 * senha) e NÃO são segredo. Em qualquer uso além de demonstração local, crie
 * um usuário MySQL próprio, com senha forte e permissão só no banco da
 * aplicação. Os demais valores são parâmetros de demonstração, não metas
 * validadas.
 */

declare(strict_types=1);

// Só é lido pela aplicação; executado direto não faz nada.
defined('APP_INICIADA') || exit;

return [
    'db' => [
        'host'    => '127.0.0.1',
        'porta'   => 3306,
        'nome'    => 'financeiro_demo',
        'usuario' => 'root',
        'senha'   => '',
    ],
    'app' => [
        // true só em desenvolvimento: mostra na tela os erros fatais do PHP
        // que o tratamento central não intercepta. Erros de banco e de
        // aplicação continuam com mensagem genérica na tela e detalhe no log.
        'debug' => false,
        // Fuso de "hoje" e "mês atual" (identificador IANA). O banco recebe o
        // mesmo deslocamento na conexão.
        'fuso'  => 'America/Sao_Paulo',
        'moeda' => 'BRL',
        // Arquivo de log de erros do PHP. '' = padrão do servidor. Em
        // hospedagem compartilhada (cPanel) defina um caminho ABSOLUTO FORA da
        // raiz web, senão o servidor pode gravar um "error_log" legível por URL.
        // Ex.: '/home/<conta>/financeiro/var/log/php-error.log'
        'error_log' => '',
    ],
    'sessao' => [
        // Minutos sem atividade até a sessão expirar.
        'inatividade_min' => 30,
        // Duração máxima da sessão em horas, mesmo com atividade contínua.
        'absoluta_h'      => 8,
        // Pasta dos arquivos de sessão. '' = padrão do servidor. Em
        // hospedagem compartilhada defina um caminho ABSOLUTO FORA da raiz web
        // (permissão 700), para não dividir o /tmp com outras contas.
        // Ex.: '/home/<conta>/financeiro/var/sessoes'
        'pasta'           => '',
    ],
    'https' => [
        // true é OBRIGATÓRIO em instalação de cliente: redireciona HTTP para
        // HTTPS, cookie de sessão sempre Secure (nome com prefixo __Host-) e
        // envia HSTS. false só para uso local em http:// (php -S, XAMPP).
        'exigir'        => false,
        // Domínio canônico usado no redirecionamento (nunca o Host enviado
        // pelo navegador). Obrigatório quando exigir = true. Ex.: 'financeiro.example.com'
        'host'          => '',
        // Strict-Transport-Security em segundos (só com exigir = true).
        // Comece curto (ex.: 300) e aumente depois de confirmar o HTTPS.
        'hsts_max_age'  => 300,
    ],
    'rede' => [
        // Proxies reversos/CDN confiáveis (IP ou faixa CIDR). Só quando a
        // requisição vier de um deles o X-Forwarded-For e o
        // X-Forwarded-Proto são considerados. Vazio = só REMOTE_ADDR.
        'proxies_confiaveis' => [],
    ],
    'login' => [
        // Falhas permitidas por e-mail e por IP dentro da janela.
        'max_tentativas' => 5,
        'janela_min'     => 15,
    ],
    'metas' => [
        // A partir deste percentual de uso a meta fica em "Atenção".
        'atencao_pct' => 80,
    ],
    'csv' => [
        // Máximo de linhas numa exportação; acima disso, pedir período menor.
        'max_linhas' => 20000,
    ],
    'lista' => [
        'por_pagina' => 20,
    ],
    'vitrine' => [
        // Só o gerador da vitrine estática (bin/gerar-vitrine.php) usa.
        'ativa' => false,
        // Opcional. Expressões regulares (com delimitadores, ex.: '#termo#i')
        // que a varredura de publicação do gerador trata como proibidas, além
        // das regras genéricas do código (e-mail, caminho, host, segredo).
        // Use para nomes de organização, clientes ou domínios que não podem
        // aparecer na vitrine. Fica só neste config.php local (não versionado).
        'padroes_proibidos_extras' => [],
    ],
];
