<?php

/*
 * Inicialização dos scripts de linha de comando (bin/). Sem sessão, sem
 * cabeçalhos HTTP e sem buffer de saída. Recusa execução fora do CLI.
 *
 *     require __DIR__ . '/../src/bootstrap_cli.php';
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('APP_INICIADA', true);
define('APP_RAIZ', dirname(__DIR__));

require APP_RAIZ . '/src/configuracao.php';
require APP_RAIZ . '/src/view.php';
require APP_RAIZ . '/src/erros.php';

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// Avisos e notices viram exceção, como na web.
set_error_handler(static function (int $nivel, string $mensagem, string $arquivo, int $linha): bool {
    if ((error_reporting() & $nivel) === 0) {
        return false;
    }
    if ($nivel === E_DEPRECATED || $nivel === E_USER_DEPRECATED) {
        error_log(sprintf('[financeiro-demo] Deprecated: %s em %s:%d', $mensagem, $arquivo, $linha));
        return true;
    }
    throw new ErrorException($mensagem, 0, $nivel, $arquivo, $linha);
});

date_default_timezone_set('America/Sao_Paulo');
try {
    date_default_timezone_set((string) config('app.fuso'));
} catch (Throwable $e) {
    // As mensagens de carregar_config() são da própria aplicação (nome da
    // chave e tipo esperado, nunca o valor): podem ir para o operador.
    fwrite(STDERR, 'Erro de configuração: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

require APP_RAIZ . '/src/nucleo.php';

try {
    aplicar_log_de_erros();
} catch (Throwable $e) {
    fwrite(STDERR, 'Erro de configuração: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

/**
 * Saída padrão e de erro dos scripts.
 */
function cli_saida(string $texto): void
{
    fwrite(STDOUT, $texto . PHP_EOL);
}

function cli_erro(string $texto): void
{
    fwrite(STDERR, $texto . PHP_EOL);
}

/**
 * Lê opções no formato --nome=valor ou --flag. Opção desconhecida, repetida
 * ou argumento solto é erro de uso (retorna null).
 *
 * @param list<string> $argv       argumentos (sem o nome do script)
 * @param list<string> $comValor   opções que exigem valor
 * @param list<string> $semValor   opções booleanas
 * @return array<string, string|true>|null
 */
function cli_opcoes(array $argv, array $comValor, array $semValor): ?array
{
    $opcoes = [];
    foreach ($argv as $arg) {
        if (!preg_match('/^--([a-z][a-z-]*)(?:=(.*))?$/s', $arg, $m)) {
            return null;
        }
        $nome = $m[1];
        if (array_key_exists($nome, $opcoes)) {
            return null;
        }
        if (in_array($nome, $comValor, true) && isset($m[2])) {
            $opcoes[$nome] = $m[2];
        } elseif (in_array($nome, $semValor, true) && !isset($m[2])) {
            $opcoes[$nome] = true;
        } else {
            return null;
        }
    }
    return $opcoes;
}

/**
 * Lê uma senha SEM ECO e nunca por argumento.
 *
 * - Terminal interativo: pede a senha e a confirmação com o eco desligado
 *   (stty no Linux/macOS; Read-Host -AsSecureString do PowerShell no
 *   Windows). Se não for possível desligar o eco, recusa (null) em vez de
 *   mostrar a senha na tela.
 * - Entrada redirecionada (ex.: < arquivo, usado em automação e testes): lê a
 *   primeira linha, sem confirmação.
 *
 * Remove só a quebra de linha final; não faz trim.
 *
 * @return array{senha: ?string, erro: ?string}
 */
function cli_ler_senha_nova(): array
{
    if (!stream_isatty(STDIN)) {
        $linha = fgets(STDIN, 4096);
        if ($linha === false) {
            return ['senha' => null, 'erro' => 'Nenhuma senha recebida na entrada padrão.'];
        }
        return ['senha' => rtrim($linha, "\r\n"), 'erro' => null];
    }

    $senha = cli_ler_sem_eco('Nova senha: ');
    if ($senha === null) {
        return ['senha' => null, 'erro' => 'Não foi possível ler a senha sem eco neste terminal. '
            . 'Use outro terminal (PowerShell, cmd ou bash do Linux) ou redirecione a entrada de um arquivo protegido.'];
    }
    $confirmacao = cli_ler_sem_eco('Repita a senha: ');
    if ($confirmacao === null || !hash_equals($senha, $confirmacao)) {
        return ['senha' => null, 'erro' => 'As senhas digitadas não conferem.'];
    }
    return ['senha' => $senha, 'erro' => null];
}

/**
 * Uma linha do terminal com o eco desligado, ou null se não for possível.
 */
function cli_ler_sem_eco(string $prompt): ?string
{
    if (PHP_OS_FAMILY === 'Windows') {
        return cli_ler_sem_eco_windows($prompt);
    }

    $estado = shell_exec('stty -g 2>/dev/null');
    if (!is_string($estado) || !preg_match('/^[0-9A-Za-z:=;-]+$/', trim($estado))) {
        return null;
    }
    fwrite(STDOUT, $prompt);
    shell_exec('stty -echo 2>/dev/null');
    try {
        $linha = fgets(STDIN, 4096);
    } finally {
        shell_exec('stty ' . escapeshellarg(trim($estado)) . ' 2>/dev/null');
        fwrite(STDOUT, PHP_EOL);
    }
    return $linha === false ? null : rtrim($linha, "\r\n");
}

/**
 * Windows: o PowerShell lê do console com Read-Host -AsSecureString (sem eco)
 * e devolve o texto pela saída padrão (pipe, não aparece na tela). O comando
 * é fixo; nenhum dado externo entra nele.
 */
function cli_ler_sem_eco_windows(string $prompt): ?string
{
    fwrite(STDOUT, $prompt);
    $script = '[Console]::OutputEncoding=[Text.Encoding]::UTF8;'
        . '$s=Read-Host -AsSecureString;'
        . '$b=[Runtime.InteropServices.Marshal]::SecureStringToBSTR($s);'
        . 'try{[Console]::Out.Write([Runtime.InteropServices.Marshal]::PtrToStringBSTR($b))}'
        . 'finally{[Runtime.InteropServices.Marshal]::ZeroFreeBSTR($b)}';
    $processo = proc_open(
        ['powershell.exe', '-NoProfile', '-Command', $script],
        [0 => STDIN, 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes
    );
    if (!is_resource($processo)) {
        return null;
    }
    $saida = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $codigo = proc_close($processo);
    if ($codigo !== 0 || !is_string($saida)) {
        return null;
    }
    // Remove o BOM que alguns consoles acrescentam ao trocar para UTF-8.
    return preg_replace('/^\xEF\xBB\xBF/', '', $saida) ?? $saida;
}

/**
 * Executa o script: exceção inesperada vira mensagem genérica e código 1,
 * com o detalhe técnico só no error_log.
 *
 * @param callable(): int $principal
 */
function cli_executar(callable $principal): never
{
    try {
        $codigo = $principal();
    } catch (Throwable $e) {
        registrar_log_excecao($e);
        $detalhe = $e instanceof PDOException ? ' Confira a conexão com o banco em config/config.php.' : '';
        cli_erro('Erro: não foi possível concluir a operação.' . $detalhe . ' Detalhe técnico no log de erros do PHP.');
        $codigo = CLI_ERRO_INTERNO;
    }
    exit($codigo);
}

const CLI_OK = 0;
const CLI_ERRO_INTERNO = 1;
const CLI_ERRO_USO = 2;
const CLI_ERRO_CONFLITO = 3;
