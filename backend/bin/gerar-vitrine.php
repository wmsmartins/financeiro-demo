<?php

/*
 * Gera a VITRINE ESTÁTICA somente leitura a partir da própria aplicação, rodando LOCALMENTE.
 *
 * Uso (na instalação LOCAL de geração, com o seed demo importado e
 * vitrine.ativa = true no config.php):
 *
 *   php bin/gerar-vitrine.php [--saida=/caminho/da/pasta]
 *
 * Padrão de --saida: a pasta vitrine/ na raiz do projeto (ao lado de backend/).
 * A senha do usuário demo é pedida SEM ECO (ou lida da entrada redirecionada);
 * nunca por argumento.
 *
 * Travas (o gerador recusa e não grava nada):
 * - só em linha de comando (bootstrap_cli.php);
 * - vitrine.ativa precisa ser true (liga a faixa "Demonstração somente
 *   leitura" nas telas; nunca ligue numa instalação de cliente);
 * - db.host precisa ser local (127.0.0.1, localhost ou ::1) e o banco precisa
 *   ter exatamente um usuário, o demo@example.com do seed demo:
 *   o gerador nunca roda contra banco de cliente;
 * - a pasta de saída precisa ser nova, vazia ou uma vitrine gerada antes
 *   (arquivo .vitrine-gerada); outra pasta com conteúdo não é apagada;
 * - toda página passa pela varredura de vitrine_varrer(); qualquer achado
 *   (token, sessão, caminho, .php, e-mail etc.) aborta a geração.
 *
 * Como funciona: sobe um "php -S" temporário em 127.0.0.1 numa porta livre,
 * entra com o usuário demo, baixa as telas, reescreve (src/vitrine.php),
 * copia CSS/JS/ícone, sai (logout) e derruba o servidor.
 *
 * Códigos de saída: 0 gerada; 1 erro interno; 2 uso/configuração/trava;
 * 3 varredura encontrou problema.
 */

declare(strict_types=1);

require __DIR__. '/../src/bootstrap_cli.php';
require APP_RAIZ. '/src/vitrine.php';

const VITRINE_MARCADOR = '.vitrine-gerada';
const VITRINE_EMAIL_DEMO = 'demo@example.com';
const VITRINE_ASSETS_EXTENSOES = ['css', 'js', 'svg', 'png', 'jpg', 'jpeg', 'webp', 'ico', 'woff2'];

cli_executar(static function () use ($argv): int {
    $opcoes = cli_opcoes(array_slice($argv, 1), ['saida'], ['ajuda']);
    if ($opcoes === null || isset($opcoes['ajuda'])) {
        cli_erro('Uso: php bin/gerar-vitrine.php [--saida=/caminho/da/pasta]');
        cli_erro('A senha do usuário demo é pedida sem eco (ou lida da entrada redirecionada).');
        return isset($opcoes['ajuda']) ? CLI_OK: CLI_ERRO_USO;
    }
    if (!extension_loaded('curl')) {
        cli_erro('O gerador precisa da extensão curl do PHP (só o gerador; a aplicação não precisa).');
        return CLI_ERRO_USO;
    }

    // --- Travas -----------------------------------------------------------------
    if (config('vitrine.ativa') !== true) {
        cli_erro('vitrine.ativa está desligado no config.php. Ligue só na instalação LOCAL usada para gerar a vitrine.');
        return CLI_ERRO_USO;
    }
    if (!in_array(strtolower((string) config('db.host')), ['127.0.0.1', 'localhost', '::1'], true)) {
        cli_erro('Recusado: o banco não é local. A vitrine só é gerada de uma instalação local com o seed demo.');
        return CLI_ERRO_USO;
    }
    if (usuarios_contar() !== 1 || usuarios_buscar_por_email(VITRINE_EMAIL_DEMO) === null) {
        cli_erro('Recusado: o banco não é o do seed demo (precisa ter só o usuário '. VITRINE_EMAIL_DEMO. ').');
        return CLI_ERRO_USO;
    }

    $saida = (string) ($opcoes['saida'] ?? dirname(APP_RAIZ). DIRECTORY_SEPARATOR. 'vitrine');
    $saida = rtrim($saida, '/\\');
    if (is_file($saida) || (is_dir($saida) && !vitrine_pasta_substituivel($saida))) {
        cli_erro('Recusado: a pasta de saída já tem conteúdo que não é uma vitrine gerada (falta '. VITRINE_MARCADOR. ').');
        return CLI_ERRO_USO;
    }

    $lida = cli_ler_senha_existente('Senha do usuário demo: ');
    if ($lida === null) {
        cli_erro('Não foi possível ler a senha (sem eco). Redirecione a entrada de um arquivo, se preciso.');
        return CLI_ERRO_USO;
    }

    // --- Servidor temporário ------------------------------------------------------
    $tmp = sys_get_temp_dir(). DIRECTORY_SEPARATOR. 'vitrine-'. bin2hex(random_bytes(6));
    if (!mkdir($tmp. DIRECTORY_SEPARATOR. 'sessoes', 0700, true)) {
        throw new RuntimeException('Não foi possível criar a pasta temporária.');
    }
    $porta = vitrine_porta_livre();
    $servidor = proc_open(
        [PHP_BINARY, '-d', 'session.save_path='. $tmp. DIRECTORY_SEPARATOR. 'sessoes', '-d', 'display_errors=0',
            '-S', '127.0.0.1:'. $porta, '-t', APP_RAIZ. DIRECTORY_SEPARATOR. 'public'],
        [0 => ['pipe', 'r'], 1 => ['file', $tmp. DIRECTORY_SEPARATOR. 'servidor.log', 'a'], 2 => ['file', $tmp. DIRECTORY_SEPARATOR. 'servidor.log', 'a']],
        $pipes
    );
    if (!is_resource($servidor)) {
        throw new RuntimeException('Não foi possível iniciar o servidor temporário.');
    }

    try {
        $http = new VitrineHttp('http://127.0.0.1:'. $porta);
        $http->esperarNoAr();
        if (!$http->entrar(VITRINE_EMAIL_DEMO, $lida)) {
            cli_erro('Não foi possível entrar com o usuário demo (senha errada ou login bloqueado).');
            return CLI_ERRO_USO;
        }

        $hoje = hoje();
        $deDoze = $hoje->modify('first day of this month')->modify('-11 months')->format('Y-m-d');
        $consultaExemplo = 'transacoes.php?'. http_build_query(
            ['de' => $deDoze, 'ate' => $hoje->format('Y-m-d'), 'tipo' => 'despesa'], '', '&', PHP_QUERY_RFC3986
        );
        $variantes = [$consultaExemplo => 'transacoes-despesas.html'];
        $ultimaId = (int) (transacoes_ultimas(1, $hoje->format('Y-m-d'))[0]['id'] ?? 0);

        $paginas = [
            'painel.html'               => 'painel.php',
            'transacoes.html'           => 'transacoes.php',
            'transacoes-despesas.html'  => $consultaExemplo,
            'transacao.html'            => 'transacao.php',
            'categorias.html'           => 'categorias.php',
            'relatorios.html'           => 'relatorios.php',
            'metas.html'                => 'metas.php',
            'configuracoes.html'        => 'configuracoes.php',
            'ajuda.html'                => 'ajuda.php',
        ];
        if ($ultimaId > 0) {
            $paginas['transacao-editar.html'] = 'transacao.php?id='. $ultimaId;
        }

        $novo = $saida. '.gerando-'. bin2hex(random_bytes(4));
        if (!mkdir($novo, 0755, true)) {
            throw new RuntimeException('Não foi possível criar a pasta de trabalho da vitrine.');
        }
        $achados = [];
        // Padrões proibidos extras, só da configuração local (não versionada).
        $normalizado = vitrine_extras_normalizar(config('vitrine.padroes_proibidos_extras'));
        foreach ($normalizado['avisos'] as $aviso) {
            cli_erro($aviso);
        }
        $extras = $normalizado['extras'];
        foreach ($paginas as $arquivo => $caminho) {
            $html = $http->obterPagina($caminho);
            if (!str_contains($html, 'class="faixa-demo"')) {
                $achados[] = "{$arquivo}: sem a faixa da vitrine";
            }
            $estatico = vitrine_transformar_html($html, $variantes);
            $achados = array_merge($achados, vitrine_varrer($estatico, $arquivo, ['demo@example.com'], false, $extras));
            file_put_contents($novo. DIRECTORY_SEPARATOR. $arquivo, $estatico);
        }
        copy($novo. DIRECTORY_SEPARATOR. 'painel.html', $novo. DIRECTORY_SEPARATOR. 'index.html');

        // CSV de exemplo do mês atual (o link "Exportar CSV" da vitrine).
        $csv = $http->obterArquivo('relatorio-csv.php?de='. $hoje->format('Y-m-01'). '&ate='. $hoje->format('Y-m-d'), 'text/csv');
        $achados = array_merge($achados, vitrine_varrer($csv, 'relatorio.csv', ['demo@example.com'], false, $extras));
        file_put_contents($novo. DIRECTORY_SEPARATOR. 'relatorio.csv', $csv);

        $http->sair();

        vitrine_copiar_assets(APP_RAIZ. DIRECTORY_SEPARATOR. 'public'. DIRECTORY_SEPARATOR. 'assets', $novo. DIRECTORY_SEPARATOR. 'assets');
        // GitHub Pages: sem processamento Jekyll.
        file_put_contents($novo. DIRECTORY_SEPARATOR. '.nojekyll', '');
        file_put_contents($novo. DIRECTORY_SEPARATOR. VITRINE_MARCADOR,
            "Vitrine estática gerada pelo gerador do projeto em ". $hoje->format('Y-m-d'). ". Dados fictícios.\n");

        // Varredura final de TODOS os arquivos: páginas e CSV já
        // passaram acima; aqui entram os assets de texto copiados e o
        // marcador. Binários (imagens, fontes) não são texto e só têm o nome
        // conferido.
        foreach (vitrine_listar($novo) as $relativo) {
            if (preg_match('/\.(php|phtml|phar|inc)$/i', $relativo) === 1) {
                $achados[] = "{$relativo}: arquivo PHP na vitrine";
            }
            if (preg_match('/\.(css|js|svg)$/i', $relativo) === 1 || $relativo === VITRINE_MARCADOR) {
                $achados = array_merge($achados, vitrine_varrer(
                    (string) file_get_contents($novo. DIRECTORY_SEPARATOR. $relativo),
                    $relativo,
                    ['demo@example.com'],
                    true,
                    $extras
                ));
            }
        }

        if ($achados !== []) {
            vitrine_remover($novo);
            cli_erro('Vitrine NÃO gerada. A varredura encontrou:');
            foreach ($achados as $a) {
                cli_erro('  - '. $a);
            }
            return 3;
        }

        if (is_dir($saida)) {
            vitrine_remover($saida);
        }
        if (!rename($novo, $saida)) {
            throw new RuntimeException('Não foi possível mover a vitrine para a pasta de saída.');
        }
        cli_saida('Vitrine gerada: '. (count($paginas) + 1). ' páginas HTML (com index.html), relatorio.csv e assets.');
        cli_saida('Pasta: '. $saida);
        cli_saida('Nada foi publicado. Revise e publique só com o ok do responsável.');
        return CLI_OK;
    } finally {
        proc_terminate($servidor);
        proc_close($servidor);
        if (isset($novo) && is_dir($novo)) {
            vitrine_remover($novo);
        }
        vitrine_remover($tmp);
    }
});

/**
 * Senha existente (não pede confirmação). Terminal: sem eco. Entrada
 * redirecionada: primeira linha.
 */
function cli_ler_senha_existente(string $prompt): ?string
{
    if (!stream_isatty(STDIN)) {
        $linha = fgets(STDIN, 4096);
        return $linha === false ? null: rtrim($linha, "\r\n");
    }
    return cli_ler_sem_eco($prompt);
}

function vitrine_porta_livre(): int
{
    $socket = stream_socket_server('tcp://127.0.0.1:0', $erroNum, $erroTexto);
    if ($socket === false) {
        throw new RuntimeException('Não foi possível reservar uma porta local.');
    }
    $nome = (string) stream_socket_get_name($socket, false);
    fclose($socket);
    return (int) substr($nome, strrpos($nome, ':') + 1);
}

function vitrine_pasta_substituivel(string $pasta): bool
{
    $itens = array_diff((array) scandir($pasta), ['.', '..']);
    return $itens === [] || is_file($pasta. DIRECTORY_SEPARATOR. VITRINE_MARCADOR);
}

/**
 * @return list<string> caminhos relativos de todos os arquivos
 */
function vitrine_listar(string $raiz): array
{
    $lista = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $arquivo) {
        $lista[] = str_replace('\\', '/', substr($arquivo->getPathname(), strlen($raiz) + 1));
    }
    sort($lista);
    return $lista;
}

function vitrine_copiar_assets(string $origem, string $destino): void
{
    foreach (vitrine_listar($origem) as $relativo) {
        $extensao = strtolower(pathinfo($relativo, PATHINFO_EXTENSION));
        if (!in_array($extensao, VITRINE_ASSETS_EXTENSOES, true)) {
            continue;
        }
        $alvo = $destino. DIRECTORY_SEPARATOR. $relativo;
        if (!is_dir(dirname($alvo)) && !mkdir(dirname($alvo), 0755, true)) {
            throw new RuntimeException('Não foi possível criar a pasta de assets da vitrine.');
        }
        if (!copy($origem. DIRECTORY_SEPARATOR. $relativo, $alvo)) {
            throw new RuntimeException('Não foi possível copiar um asset para a vitrine.');
        }
    }
}

/**
 * Remove uma pasta recursivamente (só usada na pasta temporária, na pasta
 * de trabalho e numa vitrine anterior com marcador).
 */
function vitrine_remover(string $pasta): void
{
    if (!is_dir($pasta)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($pasta, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()): unlink($item->getPathname());
    }
    rmdir($pasta);
}

/**
 * Cliente HTTP mínimo (cURL) para o servidor temporário em 127.0.0.1.
 */
final class VitrineHttp
{
    /** @var array<string, string> */
    private array $cookies = [];

    public function __construct(private readonly string $base)
    {
    }

    /**
     * @param array<string, string>|null $campos
     * @return array{status: int, tipo: string, corpo: string}
     */
    private function requisitar(string $caminho, ?array $campos = null): array
    {
        $ch = curl_init($this->base. '/'. ltrim($caminho, '/'));
        $cabecalhos = [];
        if ($this->cookies !== []) {
            $cabecalhos[] = 'Cookie: '. implode('; ', array_map(
                static fn (string $k, string $v): string => $k. '='. $v,
                array_keys($this->cookies),
                $this->cookies
            ));
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HTTPHEADER     => $cabecalhos,
        ]);
        if ($campos !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($campos));
        }
        $bruto = curl_exec($ch);
        if ($bruto === false) {
            curl_close($ch);
            throw new RuntimeException('Falha ao falar com o servidor temporário.');
        }
        $tamanho = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $tipo = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);
        foreach (preg_split('/\r?\n/', substr((string) $bruto, 0, $tamanho)) as $linha) {
            if (preg_match('/^Set-Cookie:\s*([^=;]+)=([^;]*)/i', $linha, $m) === 1) {
                if ($m[2] === '' || $m[2] === 'deleted') {
                    unset($this->cookies[$m[1]]);
                } else {
                    $this->cookies[$m[1]] = $m[2];
                }
            }
        }
        return ['status' => $status, 'tipo' => $tipo, 'corpo' => substr((string) $bruto, $tamanho)];
    }

    public function esperarNoAr(): void
    {
        for ($i = 0; $i < 50; $i++) {
            try {
                if ($this->requisitar('login.php')['status'] === 200) {
                    return;
                }
            } catch (RuntimeException) {
                // ainda subindo
            }
            usleep(100000);
        }
        throw new RuntimeException('O servidor temporário não respondeu.');
    }

    private function token(string $html): string
    {
        return preg_match('/name="csrf" value="([0-9a-f]{64})"/', $html, $m) === 1 ? $m[1]: '';
    }

    public function entrar(string $email, string $senha): bool
    {
        $token = $this->token($this->requisitar('login.php')['corpo']);
        $r = $this->requisitar('login.php', ['csrf' => $token, 'email' => $email, 'senha' => $senha]);
        return $r['status'] === 302;
    }

    public function obterPagina(string $caminho): string
    {
        $r = $this->requisitar($caminho);
        if ($r['status'] !== 200 || !str_starts_with($r['tipo'], 'text/html')) {
            throw new RuntimeException("Página inesperada ao gerar a vitrine ({$caminho}: HTTP {$r['status']}).");
        }
        return $r['corpo'];
    }

    public function obterArquivo(string $caminho, string $tipoEsperado): string
    {
        $r = $this->requisitar($caminho);
        if ($r['status'] !== 200 || !str_starts_with($r['tipo'], $tipoEsperado)) {
            throw new RuntimeException("Arquivo inesperado ao gerar a vitrine ({$caminho}: HTTP {$r['status']}).");
        }
        return $r['corpo'];
    }

    public function sair(): void
    {
        $html = $this->requisitar('ajuda.php')['corpo'];
        $this->requisitar('logout.php', ['csrf' => $this->token($html)]);
    }
}
