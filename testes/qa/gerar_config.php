<?php

/*
 * financeiro-demo | QA - gera um config.php de QA a partir do
 * config.example.php, com sobrescritas. Usado só pelo run_t3.sh, sempre numa
 * cópia descartável do backend (nunca no backend/config do projeto).
 *
 * Uso: php gerar_config.php <destino> chave=valor_json [chave=valor_json ...]
 *   ex.: php gerar_config.php C:/tmp/app/config/config.php 'db.porta=3398' 'sessao.pasta="C:/tmp/s"'
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('APP_INICIADA', true);
$cfg = require dirname(__DIR__, 2) . '/backend/config/config.example.php';

$destino = $argv[1] ?? '';
if ($destino === '' || !is_dir(dirname($destino))) {
    fwrite(STDERR, "destino inválido\n");
    exit(2);
}
foreach (array_slice($argv, 2) as $par) {
    [$chave, $json] = explode('=', $par, 2) + [1 => ''];
    $valor = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
    $ref = &$cfg;
    foreach (explode('.', $chave) as $parte) {
        if (!is_array($ref) || !array_key_exists($parte, $ref)) {
            fwrite(STDERR, "chave desconhecida: {$chave}\n");
            exit(2);
        }
        $ref = &$ref[$parte];
    }
    $ref = $valor;
    unset($ref);
}

$conteudo = "<?php\n\n// Gerado por testes/qa/gerar_config.php (QA descartável).\n\ndeclare(strict_types=1);\n\n"
    . "defined('APP_INICIADA') || exit;\n\nreturn " . var_export($cfg, true) . ";\n";
file_put_contents($destino, $conteudo);
echo "config de QA gravado em {$destino}\n";
