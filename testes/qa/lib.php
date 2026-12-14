<?php

/*
 * financeiro-demo | QA - biblioteca mínima de testes HTTP + banco (biblioteca de QA do projeto).
 * Sem Composer: só PHP CLI 8.1+ com as extensões curl, pdo_mysql e mbstring.
 *
 * Variáveis de ambiente:
 *   QA_BASE_URL  (padrão http://127.0.0.1:8199)
 *   QA_DB_HOST / QA_DB_PORT / QA_DB_NAME / QA_DB_USER / QA_DB_PASS
 *                (padrão 127.0.0.1 / 3398 / financeiro_demo / root / vazio)
 *
 * Usa SOMENTE dados fictícios. Nunca aponte QA_DB_* para um banco real:
 * os testes inserem dados e limpam a tabela tentativas_login.
 */

declare(strict_types=1);

// Só linha de comando: nunca executar pela web.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

final class Resposta
{
    /** @param array<string, list<string>> $headers */
    public function __construct(
        public readonly int $status,
        public readonly array $headers,
        public readonly string $body,
    ) {
    }

    public function header(string $nome): ?string
    {
        $v = $this->headers[strtolower($nome)] ?? null;
        return $v === null ? null : $v[0];
    }

    /** @return list<string> */
    public function headersTodos(string $nome): array
    {
        return $this->headers[strtolower($nome)] ?? [];
    }
}

final class Cliente
{
    /** @var array<string, string> */
    public array $cookies = [];

    public function __construct(public string $base)
    {
    }

    /** @param array<string, string|array<mixed>>|string|null $campos */
    public function req(string $metodo, string $caminho, array|string|null $campos = null, array $extraHeaders = []): Resposta
    {
        $ch = curl_init($this->base . '/' . ltrim($caminho, '/'));
        $headers = $extraHeaders;
        if ($this->cookies !== []) {
            $pares = [];
            foreach ($this->cookies as $k => $v) {
                $pares[] = $k . '=' . $v;
            }
            $headers[] = 'Cookie: ' . implode('; ', $pares);
        }
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $metodo,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PATH_AS_IS     => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        if ($campos !== null) {
            $corpo = is_array($campos) ? http_build_query($campos) : $campos;
            curl_setopt($ch, CURLOPT_POSTFIELDS, $corpo);
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }
        $bruto = curl_exec($ch);
        if ($bruto === false) {
            $erro = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException('Falha HTTP: ' . $erro);
        }
        $tamHeader = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return $this->montar($status, substr($bruto, 0, $tamHeader), substr($bruto, $tamHeader));
    }

    public function montar(int $status, string $hdr, string $body): Resposta
    {
        $headers = [];
        foreach (preg_split('/\r?\n/', $hdr) as $linha) {
            if (strpos($linha, ':') === false) {
                continue;
            }
            [$k, $v] = explode(':', $linha, 2);
            $headers[strtolower(trim($k))][] = trim($v);
        }
        foreach ($headers['set-cookie'] ?? [] as $sc) {
            $par = explode(';', $sc, 2)[0];
            [$k, $v] = array_pad(explode('=', $par, 2), 2, '');
            $k = trim($k);
            if (preg_match('/expires=([^;]+)/i', $sc, $m) && strtotime($m[1]) !== false && strtotime($m[1]) < time()) {
                unset($this->cookies[$k]);
            } elseif ($v === '' || $v === 'deleted') {
                unset($this->cookies[$k]);
            } else {
                $this->cookies[$k] = $v;
            }
        }
        return new Resposta($status, $headers, $body);
    }

    public function get(string $caminho): Resposta
    {
        return $this->req('GET', $caminho);
    }

    /** @param array<string, mixed>|string $campos */
    public function post(string $caminho, array|string $campos): Resposta
    {
        return $this->req('POST', $caminho, $campos);
    }

    public function sid(): ?string
    {
        return $this->cookies['financeiro_sid'] ?? $this->cookies['__Host-financeiro_sid'] ?? null;
    }

    /** Token CSRF a partir do formulário de uma página. */
    public function csrf(string $pagina): string
    {
        $r = $this->get($pagina);
        $t = extrair_csrf($r->body);
        if ($t === null) {
            throw new RuntimeException("Token CSRF não encontrado em {$pagina} (status {$r->status}).");
        }
        return $t;
    }

    public function login(string $email = 'demo@example.com', string $senha = 'demo123456'): Resposta
    {
        $t = $this->csrf('login.php');
        return $this->post('login.php', ['csrf' => $t, 'email' => $email, 'senha' => $senha]);
    }
}

function extrair_csrf(string $html): ?string
{
    return preg_match('/name="csrf" value="([0-9a-f]{64})"/', $html, $m) ? $m[1] : null;
}

// ---------------------------------------------------------------------------
// Asserções e relatório
// ---------------------------------------------------------------------------

$GLOBALS['QA'] = ['ok' => 0, 'falha' => 0, 'falhas' => [], 'secao' => ''];

function secao(string $titulo): void
{
    $GLOBALS['QA']['secao'] = $titulo;
    echo PHP_EOL, '== ', $titulo, PHP_EOL;
}

function verificar(string $id, string $descricao, bool $condicao, string $detalhe = ''): bool
{
    if ($condicao) {
        $GLOBALS['QA']['ok']++;
        echo "  [PASSOU] {$id} {$descricao}", PHP_EOL;
    } else {
        $GLOBALS['QA']['falha']++;
        $GLOBALS['QA']['falhas'][] = "{$id} {$descricao}" . ($detalhe !== '' ? " -- {$detalhe}" : '');
        echo "  [FALHOU] {$id} {$descricao}", ($detalhe !== '' ? " -- {$detalhe}" : ''), PHP_EOL;
    }
    return $condicao;
}

function resumo_e_sair(): never
{
    $q = $GLOBALS['QA'];
    echo PHP_EOL, '==============================', PHP_EOL;
    echo "Verificações: ", $q['ok'] + $q['falha'], " | passaram: {$q['ok']} | falharam: {$q['falha']}", PHP_EOL;
    foreach ($q['falhas'] as $f) {
        echo "  - FALHOU: {$f}", PHP_EOL;
    }
    exit($q['falha'] === 0 ? 0 : 1);
}

// ---------------------------------------------------------------------------
// Banco (conferência independente)
// ---------------------------------------------------------------------------

function pdo_qa(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            getenv('QA_DB_HOST') ?: '127.0.0.1',
            (int) (getenv('QA_DB_PORT') ?: 3398),
            getenv('QA_DB_NAME') ?: 'financeiro_demo'
        );
        $pdo = new PDO($dsn, getenv('QA_DB_USER') ?: 'root', getenv('QA_DB_PASS') ?: '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        // Trava de segurança: só roda contra a instância de QA (porta != 3306).
        $porta = (int) $pdo->query('SELECT @@port')->fetchColumn();
        if ($porta === 3306) {
            throw new RuntimeException('Recusado: os testes não rodam na porta 3306 (MySQL padrão do XAMPP).');
        }
    }
    return $pdo;
}

function db_valor(string $sql, array $params = []): mixed
{
    $st = pdo_qa()->prepare($sql);
    $st->execute($params);
    return $st->fetchColumn();
}

function db_exec(string $sql, array $params = []): void
{
    pdo_qa()->prepare($sql)->execute($params);
}

function limpar_tentativas(): void
{
    db_exec('DELETE FROM tentativas_login');
}

function contagem(string $tabela): int
{
    if (!in_array($tabela, ['usuarios', 'configuracoes', 'categorias', 'transacoes', 'metas', 'tentativas_login'], true)) {
        throw new InvalidArgumentException($tabela);
    }
    return (int) pdo_qa()->query("SELECT COUNT(*) FROM {$tabela}")->fetchColumn();
}

/** Textos das mensagens de uma página, já decodificados. */
function mensagens(string $html): string
{
    if (!preg_match_all('#<div class="mensagem[^"]*"[^>]*>(.*?)</div>#s', $html, $m)) {
        return '';
    }
    $texto = html_entity_decode(strip_tags(implode(' ', $m[1])), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim((string) preg_replace('/\s+/u', ' ', $texto));
}

/** Sinais de vazamento técnico numa resposta. */
function tem_vazamento(string $body): bool
{
    return (bool) preg_match(
        '/(SQLSTATE|PDOException|Stack trace|Fatal error|Warning:|Notice:|Uncaught|\.php:\d+|C:\\\\|\/src\/|INSERT INTO|SELECT .* FROM|mysql:host)/i',
        $body
    );
}
