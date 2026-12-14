<?php

/*
 * Autenticação do único administrador:
 * - login com limite de tentativas por e-mail e por IP;
 * - senha com Argon2id quando o PHP oferece, senão bcrypt explícito;
 * - páginas internas exigem sessão válida: inatividade, duração absoluta e
 *   revogação quando a senha muda (senha_alterada_em).
 * Perfil único: o administrador logado pode usar todas as telas.
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

const LOGIN_OK = 'ok';
const LOGIN_INVALIDO = 'invalido';
const LOGIN_BLOQUEADO = 'bloqueado';

/**
 * Parâmetros explícitos, para não mudarem com a versão do PHP.
 * Argon2id: configuração mínima recomendada pela OWASP (19 MiB, 2 iterações,
 * 1 linha), leve para hospedagem compartilhada; medida em 10/12/2026 no PHP
 * 8.2.12 local: cerca de 19 ms por verificação. Bcrypt: custo 10 (cerca de
 * 47 ms na mesma máquina). Ao mudar parâmetros, gere de novo o hash fictício
 * correspondente; os hashes dos usuários são atualizados no próximo login
 * (password_needs_rehash).
 */
const SENHA_OPCOES_ARGON2ID = ['memory_cost' => 19456, 'time_cost' => 2, 'threads' => 1];
const SENHA_OPCOES_BCRYPT = ['cost' => 10];

/**
 * Hashes de valores aleatórios descartados, com os mesmos parâmetros acima.
 * Usados quando o e-mail não existe, para a verificação custar o mesmo que a
 * de um usuário real e o tempo de resposta não revelar se a conta existe.
 * Não correspondem a senha nenhuma.
 */
const HASH_FICTICIO_ARGON2ID = '$argon2id$v=19$m=19456,t=2,p=1$aVhXcGtoTmNCN0ZPZi5rUA$3I4HN+TUUZmZUVE6f3lnPwBOv8FZj+KPRbbQQPexGk8';
const HASH_FICTICIO_BCRYPT = '$2y$10$gN6M80y1uP/NsSzgje0S/OIsQCzfKiegGaU3TfELp9gyhWjEOhqdm';

function senha_usa_argon2id(): bool
{
    return defined('PASSWORD_ARGON2ID');
}

/**
 * @return array{0: string|int, 1: array<string, int>}
 */
function senha_algoritmo(): array
{
    return senha_usa_argon2id()
        ? [PASSWORD_ARGON2ID, SENHA_OPCOES_ARGON2ID]
: [PASSWORD_BCRYPT, SENHA_OPCOES_BCRYPT];
}

function gerar_hash_senha(string $senha): string
{
    if (strlen($senha) > SENHA_MAX_BYTES) {
        throw new InvalidArgumentException('Senha acima do limite de bytes.');
    }
    [$algoritmo, $opcoes] = senha_algoritmo();
    return password_hash($senha, $algoritmo, $opcoes);
}

function hash_precisa_atualizar(string $hash): bool
{
    [$algoritmo, $opcoes] = senha_algoritmo();
    return password_needs_rehash($hash, $algoritmo, $opcoes);
}

function usuario_logado(): bool
{
    return isset($_SESSION['usuario_id']) && is_int($_SESSION['usuario_id']) && $_SESSION['usuario_id'] > 0;
}

function usuario_id_logado(): int
{
    if (!usuario_logado()) {
        throw new LogicException('Nenhum usuário logado.');
    }
    return $_SESSION['usuario_id'];
}

/**
 * Chamar antes de qualquer saída em toda página interna. Sem sessão válida
 * redireciona para o login. Encerra a sessão quando:
 * - passou de sessao.inatividade_min sem requisição;
 * - passou de sessao.absoluta_h desde o login, mesmo com atividade;
 * - o usuário não existe mais ou a senha foi trocada/redefinida depois do
 *   login, na tela ou pelo CLI: senha_alterada_em diferente.
 */
function exigir_login(): void
{
    if (!usuario_logado()) {
        redirecionar('login.php');
    }

    $agora = time();
    $ultimo = $_SESSION['ultimo_acesso'] ?? null;
    $inicio = $_SESSION['inicio_sessao'] ?? null;
    $inatividade = (int) config('sessao.inatividade_min') * 60;
    $absoluta = (int) config('sessao.absoluta_h') * 3600;

    if (!is_int($ultimo) || ($agora - $ultimo) > $inatividade) {
        encerrar_sessao_com_aviso('Sua sessão expirou por inatividade. Entre novamente.');
    }
    if (!is_int($inicio) || ($agora - $inicio) > $absoluta) {
        encerrar_sessao_com_aviso('Sua sessão atingiu o tempo máximo. Entre novamente.');
    }

    $usuario = usuarios_buscar_por_id(usuario_id_logado());
    $marcaSessao = $_SESSION['senha_alterada_em'] ?? null;
    if ($usuario === null || !array_key_exists('senha_alterada_em', $_SESSION) || $usuario['senha_alterada_em'] !== $marcaSessao) {
        encerrar_sessao_com_aviso('Sua sessão foi encerrada porque a senha foi alterada. Entre novamente.');
    }

    $_SESSION['ultimo_acesso'] = $agora;
    $_SESSION['usuario_nome'] = $usuario['nome'];
}

function encerrar_sessao_com_aviso(string $mensagem): never
{
    reiniciar_sessao_limpa();
    flash_definir('error', $mensagem);
    redirecionar('login.php');
}

/**
 * Tenta autenticar. Mensagem ao usuário sempre genérica: não revela se o
 * e-mail existe. Conta tentativas por e-mail e por IP na janela configurada.
 *
 * O limite precisa valer também com várias requisições simultâneas. Por isso
 * a tentativa é gravada ANTES de verificar a senha e a contagem já a inclui:
 * a N-ésima a gravar enxerga pelo menos N linhas e, no máximo, as primeiras
 * login.max_tentativas chegam ao password_verify. Numa rajada simultânea
 * perto do limite o erro é sempre para o lado seguro (contagem feita depois da gravação).
 *
 * - bloqueada: a linha desta requisição é apagada (só falhas verificadas
 *   contam) e a senha nem é verificada;
 * - senha errada: a linha fica, como falha, e as antigas são expurgadas;
 * - sucesso: apaga as falhas daquele e-mail naquele IP, incluindo esta.
 *
 * @return array{resultado: string, minutos?: int}
 */
function tentar_login(string $emailBruto, string $senha): array
{
    $email = mb_substr(mb_strtolower(trim($emailBruto), 'UTF-8'), 0, USUARIO_EMAIL_MAX, 'UTF-8');
    $ip = ip_cliente();

    $bloqueio = registrar_tentativa_e_checar_limite($email, $ip);
    if ($bloqueio !== null) {
        return ['resultado' => LOGIN_BLOQUEADO, 'minutos' => $bloqueio];
    }

    $usuario = null;
    $emailValido = $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    if ($emailValido && strlen($senha) <= SENHA_MAX_BYTES) {
        $usuario = usuarios_buscar_por_email($email);
    }

    $hash = $usuario['senha_hash'] ?? (senha_usa_argon2id() ? HASH_FICTICIO_ARGON2ID: HASH_FICTICIO_BCRYPT);
    $senhaConfere = password_verify($senha, $hash);

    if ($usuario === null || !$senhaConfere) {
        tentativas_login_expurgar((int) config('login.janela_min'));
        return ['resultado' => LOGIN_INVALIDO];
    }

    if (hash_precisa_atualizar($usuario['senha_hash'])) {
        usuarios_atualizar_hash($usuario['id'], gerar_hash_senha($senha));
    }

    tentativas_login_limpar($email, $ip);

    // Nova identidade de sessão e novo token CSRF após autenticar.
    session_regenerate_id(true);
    $_SESSION = [];
    $_SESSION['usuario_id'] = $usuario['id'];
    $_SESSION['usuario_nome'] = $usuario['nome'];
    $_SESSION['senha_alterada_em'] = $usuario['senha_alterada_em'];
    $_SESSION['inicio_sessao'] = time();
    $_SESSION['ultimo_acesso'] = time();
    csrf_renovar();

    return ['resultado' => LOGIN_OK];
}

/**
 * Grava a tentativa e devolve null se ela pode seguir, ou os minutos da
 * janela se o limite foi excedido (a linha desta tentativa é apagada).
 * Reutilizável na troca de senha (T4): senha atual errada conta como
 * tentativa.
 */
function registrar_tentativa_e_checar_limite(string $email, string $ip): ?int
{
    $max = (int) config('login.max_tentativas');
    $janela = (int) config('login.janela_min');

    $tentativaId = tentativas_login_registrar($email, $ip);
    if (tentativas_login_contar($email, $ip, $janela) > $max) {
        tentativas_login_remover($tentativaId);
        return $janela;
    }
    return null;
}

/**
 * Troca de senha pelo próprio administrador logado.
 *
 * - Primeiro valida a nova senha e a confirmação (erro aqui não consome
 *   tentativa).
 * - Depois registra a tentativa e confere o limite (mesmo contador do login,
 *   por e-mail e por IP): senha atual errada conta como falha de login.
 * - Sucesso: grava o hash e senha_alterada_em (encerra as OUTRAS sessões),
 *   regenera o id desta sessão, guarda a marca nova nela e renova o CSRF.
 *
 * @return array{ok: bool, status: int, erros: array<string, string>}
 */
function trocar_senha(string $senhaAtual, string $nova, string $confirmacao): array
{
    $usuario = usuarios_buscar_por_id(usuario_id_logado());
    if ($usuario === null) {
        throw new LogicException('Usuário da sessão não existe.');
    }

    $erros = [];
    if ($senhaAtual === '') {
        $erros['senha_atual'] = 'Informe a senha atual.';
    }
    $problema = problema_da_senha($nova, $usuario['email']);
    if ($problema !== null) {
        $erros['nova_senha'] = $problema;
    } elseif (!hash_equals($nova, $confirmacao)) {
        $erros['confirmacao'] = 'A confirmação não é igual à nova senha.';
    }
    if ($erros !== []) {
        return ['ok' => false, 'status' => 422, 'erros' => $erros];
    }

    $ip = ip_cliente();
    $bloqueio = registrar_tentativa_e_checar_limite($usuario['email'], $ip);
    if ($bloqueio !== null) {
        return ['ok' => false, 'status' => 429, 'erros' => [
            'senha_atual' => "Muitas tentativas com a senha errada. Aguarde {$bloqueio} minutos e tente novamente.",
        ]];
    }

    $confere = strlen($senhaAtual) <= SENHA_MAX_BYTES && password_verify($senhaAtual, $usuario['senha_hash']);
    if (!$confere) {
        tentativas_login_expurgar((int) config('login.janela_min'));
        return ['ok' => false, 'status' => 422, 'erros' => ['senha_atual' => 'Senha atual incorreta.']];
    }
    tentativas_login_limpar($usuario['email'], $ip);

    if (hash_equals($senhaAtual, $nova)) {
        return ['ok' => false, 'status' => 422, 'erros' => ['nova_senha' => 'A nova senha precisa ser diferente da atual.']];
    }

    usuarios_definir_senha_por_email($usuario['email'], gerar_hash_senha($nova));
    $atualizado = usuarios_buscar_por_id($usuario['id']);

    session_regenerate_id(true);
    $_SESSION['senha_alterada_em'] = $atualizado['senha_alterada_em'] ?? null;
    csrf_renovar();

    return ['ok' => true, 'status' => 200, 'erros' => []];
}

function fazer_logout(): void
{
    reiniciar_sessao_limpa();
    flash_definir('success', 'Você saiu do sistema.');
}
